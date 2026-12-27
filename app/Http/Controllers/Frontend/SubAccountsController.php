<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Validator;
use Tobuli\Entities\User;
use Tobuli\Services\PermissionService;
use Tobuli\Services\UserClientService;
use Tobuli\Services\UserService;

/**
 * MotoTrack: Main customer accounts (group_id = 2, not a sub-account) can create and manage
 * sub-accounts from the web portal, and assign / remove / move their own vehicles between
 * sub-accounts. Billing stays strictly with the main account; sub-accounts only see their
 * assigned vehicles, live tracking, playback, and vehicle reports.
 */
class SubAccountsController extends Controller
{
    private function ensureMainAccount(): void
    {
        if (! $this->user || ! $this->user->canManageSubAccounts()) {
            abort(403, 'Sub-account management is only available for main customer accounts.');
        }
    }

    public function index()
    {
        $this->ensureMainAccount();

        $devices = $this->user->devices()
            ->with(['traccar', 'plans', 'icon'])
            ->reorder('devices.name', 'asc')
            ->get(['devices.id', 'devices.name', 'devices.plate_number', 'devices.traccar_device_id', 'devices.icon_id', 'devices.expiration_date', 'devices.active']);

        $subAccounts = $this->user->customerSubAccounts()
            ->with(['client', 'devices' => function ($q) {
                $q->select('devices.id', 'devices.name', 'devices.plate_number');
            }])
            ->orderBy('users.id', 'desc')
            ->get();

        // Map each vehicle -> list of sub-accounts currently assigned to it
        $deviceAssignments = [];
        foreach ($devices as $dev) {
            $deviceAssignments[(int) $dev->id] = [];
        }
        foreach ($subAccounts as $sub) {
            foreach ($sub->devices as $dev) {
                $did = (int) $dev->id;
                if (isset($deviceAssignments[$did])) {
                    $deviceAssignments[$did][] = $sub;
                }
            }
        }

        return view('front::SubAccounts.index', [
            'devices'           => $devices,
            'subAccounts'       => $subAccounts,
            'deviceAssignments' => $deviceAssignments,
        ]);
    }

    public function store(Request $request)
    {
        $this->ensureMainAccount();

        $name     = trim((string) $request->input('name', ''));
        $phone    = self::normalizePhone((string) $request->input('phone_number', ''));
        $username = strtolower(trim((string) $request->input('username', '')));
        $password = (string) $request->input('password', '');

        $validator = Validator::make([
            'name'         => $name,
            'phone_number' => $phone,
            'username'     => $username ?: null,
            'password'     => $password,
        ], [
            'name'         => 'required|string|max:100',
            'phone_number' => 'required|string|min:8|max:20',
            'username'     => 'nullable|string|min:3|max:60|regex:/^[a-z0-9._-]+$/',
            'password'     => 'required|string|min:6|max:100',
        ], [
            'username.regex' => 'Username may only contain letters, numbers, dots, underscores, and dashes.',
        ]);

        if ($validator->fails()) {
            return Redirect::route('sub_accounts.index')
                ->withInput()
                ->with('sub_error', $validator->errors()->first());
        }

        if ($err = $this->checkContactConflict($phone, $username)) {
            return Redirect::route('sub_accounts.index')
                ->withInput()
                ->with('sub_error', $err);
        }

        $ownedIds = $this->ownedDeviceIds();
        $selectedIds = array_values(array_intersect(
            $ownedIds,
            array_map('intval', (array) $request->input('device_ids', []))
        ));

        DB::beginTransaction();
        try {
            $userService = new UserService();
            $sub = $userService->create([
                'active'                  => 1,
                'group_id'                => PermissionService::GROUP_USER,
                'manager_id'              => $this->user->id,
                'email'                   => null,
                'username'                => $username ?: null,
                'phone_number'            => $phone,
                'password'                => $password,
                'user_type'               => $this->user->user_type ?: 'individual',
                'devices_limit'           => null,
                'subscription_expiration' => '0000-00-00 00:00:00',
                'region_id'               => $this->user->region_id,
                'sub_region_id'           => $this->user->sub_region_id,
                'timezone_id'             => $this->user->timezone_id ?: User::bdTimezoneId(),
            ]);

            $sub->markEmailAsVerified();

            $this->saveClientName($sub, $name);
            $userService->setPermissions($sub, self::subAccountPermissions());

            if (!empty($selectedIds)) {
                $sub->devices()->sync($selectedIds);
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            \Log::error('SubAccountsController@store failed: ' . $e->getMessage());

            return Redirect::route('sub_accounts.index')
                ->withInput()
                ->with('sub_error', 'Could not create sub-account. Please try again.');
        }

        return Redirect::route('sub_accounts.index')
            ->with('sub_success', 'Sub-account "' . $name . '" created successfully.');
    }

    public function update(Request $request, $id)
    {
        $this->ensureMainAccount();

        $sub = $this->user->customerSubAccounts()->findOrFail((int) $id);

        $name     = trim((string) $request->input('name', ''));
        $phone    = self::normalizePhone((string) $request->input('phone_number', ''));
        $username = strtolower(trim((string) $request->input('username', '')));
        $password = (string) $request->input('password', '');
        $active   = $request->has('active') ? (int) (bool) $request->input('active') : (int) $sub->active;

        $validator = Validator::make([
            'name'         => $name,
            'phone_number' => $phone,
            'username'     => $username ?: null,
            'password'     => $password ?: null,
        ], [
            'name'         => 'required|string|max:100',
            'phone_number' => 'required|string|min:8|max:20',
            'username'     => 'nullable|string|min:3|max:60|regex:/^[a-z0-9._-]+$/',
            'password'     => 'nullable|string|min:6|max:100',
        ]);

        if ($validator->fails()) {
            return Redirect::route('sub_accounts.index')
                ->with('sub_error', $validator->errors()->first());
        }

        if ($err = $this->checkContactConflict($phone, $username, (int) $sub->id)) {
            return Redirect::route('sub_accounts.index')
                ->with('sub_error', $err);
        }

        DB::beginTransaction();
        try {
            $sub->phone_number = $phone;
            $sub->username     = $username ?: null;
            $sub->active       = $active;
            if ($password !== '') {
                $sub->password = $password;
            }
            $sub->save();

            $this->saveClientName($sub, $name);

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            \Log::error('SubAccountsController@update failed: ' . $e->getMessage());

            return Redirect::route('sub_accounts.index')
                ->with('sub_error', 'Could not update sub-account.');
        }

        return Redirect::route('sub_accounts.index')
            ->with('sub_success', 'Sub-account "' . $name . '" updated.');
    }

    public function destroy($id)
    {
        $this->ensureMainAccount();

        $sub = $this->user->customerSubAccounts()->with('client')->findOrFail((int) $id);
        $label = $sub->getDisplayName();

        DB::beginTransaction();
        try {
            // Detach only this sub-account's pivot rows; main account keeps all its vehicles
            $sub->devices()->detach();
            $sub->delete();
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            \Log::error('SubAccountsController@destroy failed: ' . $e->getMessage());

            return Redirect::route('sub_accounts.index')
                ->with('sub_error', 'Could not delete sub-account.');
        }

        return Redirect::route('sub_accounts.index')
            ->with('sub_success', 'Sub-account "' . $label . '" removed.');
    }

    public function syncDevices(Request $request, $id)
    {
        $this->ensureMainAccount();

        $sub = $this->user->customerSubAccounts()->with('client')->findOrFail((int) $id);
        $ownedIds = $this->ownedDeviceIds();

        $selectedIds = array_values(array_intersect(
            $ownedIds,
            array_map('intval', (array) $request->input('device_ids', []))
        ));

        $moveExclusive = (bool) $request->input('move_exclusive', false);

        DB::beginTransaction();
        try {
            if ($moveExclusive && !empty($selectedIds)) {
                $otherSubIds = $this->user->customerSubAccounts()
                    ->where('users.id', '!=', $sub->id)
                    ->pluck('users.id')
                    ->all();

                if (!empty($otherSubIds)) {
                    DB::table('user_device_pivot')
                        ->whereIn('user_id', $otherSubIds)
                        ->whereIn('device_id', $selectedIds)
                        ->delete();
                }
            }

            $sub->devices()->sync($selectedIds);
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            \Log::error('SubAccountsController@syncDevices failed: ' . $e->getMessage());

            return Redirect::route('sub_accounts.index')
                ->with('sub_error', 'Could not update assigned vehicles.');
        }

        return Redirect::route('sub_accounts.index')
            ->with('sub_success', 'Vehicles updated for "' . $sub->getDisplayName() . '" (' . count($selectedIds) . ' assigned).');
    }

    /**
     * Quick-move or remove a single vehicle from one sub-account (or all sub-accounts) to another sub-account.
     * The main account always keeps its own vehicle attachment and billing ownership.
     */
    public function moveDevice(Request $request)
    {
        $this->ensureMainAccount();

        $deviceId = (int) $request->input('device_id', 0);
        $fromId   = (int) $request->input('from_sub_account_id', 0);
        $toId     = (int) $request->input('to_sub_account_id', 0);

        if (!in_array($deviceId, $this->ownedDeviceIds(), true)) {
            return Redirect::route('sub_accounts.index')
                ->with('sub_error', 'Vehicle not found in your account.');
        }

        $mySubIds = $this->user->customerSubAccounts()->pluck('users.id')->map(function ($v) {
            return (int) $v;
        })->all();

        if ($toId > 0 && !in_array($toId, $mySubIds, true)) {
            return Redirect::route('sub_accounts.index')
                ->with('sub_error', 'Target sub-account not found.');
        }

        DB::beginTransaction();
        try {
            if ($fromId > 0 && in_array($fromId, $mySubIds, true)) {
                DB::table('user_device_pivot')
                    ->where('user_id', $fromId)
                    ->where('device_id', $deviceId)
                    ->delete();
            } elseif (!empty($mySubIds)) {
                // Replace assignment across sub-accounts
                DB::table('user_device_pivot')
                    ->whereIn('user_id', $mySubIds)
                    ->where('device_id', $deviceId)
                    ->delete();
            }

            if ($toId > 0) {
                $targetSub = $this->user->customerSubAccounts()->findOrFail($toId);
                $targetSub->devices()->syncWithoutDetaching([$deviceId]);
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            \Log::error('SubAccountsController@moveDevice failed: ' . $e->getMessage());

            return Redirect::route('sub_accounts.index')
                ->with('sub_error', 'Could not update vehicle assignment.');
        }

        $msg = $toId > 0
            ? 'Vehicle assigned / moved to sub-account.'
            : 'Vehicle removed from sub-account.';

        return Redirect::route('sub_accounts.index')->with('sub_success', $msg);
    }

    /** @return int[] */
    private function ownedDeviceIds(): array
    {
        return $this->user->devices()
            ->pluck('devices.id')
            ->map(function ($id) {
                return (int) $id;
            })
            ->all();
    }

    private function saveClientName(User $user, string $fullName): void
    {
        $first = mb_substr($fullName, 0, 50);
        $last  = mb_strlen($fullName) > 50 ? mb_substr($fullName, 50, 50) : '';

        (new UserClientService($user))->update([
            'first_name' => $first,
            'last_name'  => $last,
        ]);
    }

    private function checkContactConflict(string $phone, string $username, ?int $ignoreId = null): ?string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        $tail   = strlen($digits) >= 10 ? substr($digits, -10) : $digits;

        if ($tail !== '') {
            $q = DB::table('users')
                ->whereNull('deleted_at')
                ->whereNotNull('phone_number')
                ->where('phone_number', '!=', '')
                ->whereRaw("RIGHT(REPLACE(REPLACE(REPLACE(REPLACE(phone_number, '+', ''), '-', ''), ' ', ''), '(', ''), 10) = ?", [$tail]);

            if ($ignoreId) {
                $q->where('id', '!=', $ignoreId);
            }

            if ($q->exists()) {
                return 'This phone number is already used by another account.';
            }
        }

        if ($username !== '') {
            $q = DB::table('users')
                ->whereNull('deleted_at')
                ->whereRaw('LOWER(username) = ?', [$username]);

            if ($ignoreId) {
                $q->where('id', '!=', $ignoreId);
            }

            if ($q->exists()) {
                return 'This username is already taken.';
            }
        }

        return null;
    }

    public static function normalizePhone(string $raw): string
    {
        $phone = preg_replace('/[\s\-().]+/', '', trim($raw));

        if (strpos($phone, '+880') === 0) {
            $phone = '0' . substr($phone, 4);
        } elseif (strpos($phone, '880') === 0 && strlen($phone) === 13) {
            $phone = '0' . substr($phone, 3);
        }

        return $phone;
    }

    /**
     * Read-only tracking & vehicle reports permissions for a customer sub-account.
     * Billing / payment / due / device activation reports and device editing are strictly off.
     */
    public static function subAccountPermissions(): array
    {
        return [
            'devices'               => ['view' => 1, 'edit' => 0, 'remove' => 0],
            'history'               => ['view' => 1, 'edit' => 0, 'remove' => 0],
            'reports'               => ['view' => 1, 'edit' => 0, 'remove' => 0],
            'alerts'                => ['view' => 1, 'edit' => 0, 'remove' => 0],
            'events'                => ['view' => 1, 'edit' => 0, 'remove' => 0],
            'geofences'             => ['view' => 1, 'edit' => 0, 'remove' => 0],
            'routes'                => ['view' => 1, 'edit' => 0, 'remove' => 0],
            'poi'                   => ['view' => 1, 'edit' => 0, 'remove' => 0],
            'rpt_daily'             => ['view' => 1, 'edit' => 0, 'remove' => 0],
            'rpt_monthly'           => ['view' => 1, 'edit' => 0, 'remove' => 0],
            'rpt_hourly'            => ['view' => 1, 'edit' => 0, 'remove' => 0],
            'rpt_location'          => ['view' => 1, 'edit' => 0, 'remove' => 0],
            'rpt_engine'            => ['view' => 1, 'edit' => 0, 'remove' => 0],
            'rpt_speed'             => ['view' => 1, 'edit' => 0, 'remove' => 0],
            'rpt_trip'              => ['view' => 1, 'edit' => 0, 'remove' => 0],
            'rpt_lastlocation'      => ['view' => 1, 'edit' => 0, 'remove' => 0],
            'rpt_activity'          => ['view' => 1, 'edit' => 0, 'remove' => 0],
            'rpt_movement'          => ['view' => 1, 'edit' => 0, 'remove' => 0],
            'rpt_alert'             => ['view' => 1, 'edit' => 0, 'remove' => 0],
            'rpt_payment'           => ['view' => 0, 'edit' => 0, 'remove' => 0],
            'rpt_due'               => ['view' => 0, 'edit' => 0, 'remove' => 0],
            'rpt_device_activation' => ['view' => 0, 'edit' => 0, 'remove' => 0],
            'rpt_fuel_alert'        => ['view' => 0, 'edit' => 0, 'remove' => 0],
            'send_command'          => ['view' => 0, 'edit' => 0, 'remove' => 0],
        ];
    }
}
