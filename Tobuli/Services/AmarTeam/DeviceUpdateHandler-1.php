<?php

namespace Tobuli\Services\AmarTeam;

use Illuminate\Support\Facades\Log;
use Tobuli\Entities\Device;
use Tobuli\Entities\DeviceIcon;
use Tobuli\Entities\DevicePlan;
use Tobuli\Entities\User;
use Tobuli\Services\DeviceUsersService;
use Tobuli\Services\PermissionService;
use Tobuli\Services\UserClientService;
use Tobuli\Services\UserService;

/**
 * Amar Team "device.updated" / "device.transferred": a device was changed (plan, icon, vehicle, status) or given to
 * another customer in Amar Team.
 *
 * 1. The device is found by IMEI. MotoTrack: when it is not in the portal yet it is created first, exactly like a
 *    sale (SaleApprovedHandler: customer, device, plan, region, activation SMS), then updated as below.
 * 2. The customer who has it NOW (`customer`) is found by customer code (username), then by phone, then by
 *    `customer_account.username`. When there is none, the user is made from `customer_account`.
 * 3. When the device belongs to other customers, it is moved: detached from them, attached to the new user.
 *    Admin users stay attached. History, position and expiry stay with the device.
 * 4. plan, icon, vehicle number and active / inactive are applied. monthly_fee is not stored (the plan holds the price).
 *
 * Safe to repeat: the same data again changes nothing.
 */
class DeviceUpdateHandler
{
    private $userService;
    private $deviceUsersService;

    public function __construct(UserService $userService, DeviceUsersService $deviceUsersService)
    {
        $this->userService = $userService;
        $this->deviceUsersService = $deviceUsersService;
    }

    public function handle(array $payload): array
    {
        $data = $this->validate($payload);

        $deviceCreated = false;
        $existing = Device::where('imei', $data['imei'])->first(['id', 'sim_number']);

        if (! $existing) {
            // not in the portal: made like a sale (checks customer, IMEI, SIM, brand first; nothing saved on a problem)
            $this->createMissingDevice($payload, $data);   // own transaction, like a sale
            $deviceCreated = true;
        } elseif (trim((string) $existing->sim_number) === '' && $this->payloadSim($payload) !== '') {
            // saved earlier without a SIM: the sale handler stores the SIM and sends the setup SMS now
            try {
                $this->createMissingDevice($payload, $data);
            } catch (WebhookException $e) {
                if ($e->getStatus() !== 409) {   // 409: the device moves to another customer, done below
                    throw $e;
                }
            }
        }

        $admin = $this->actingAdmin();
        setActingUser($admin);

        beginTransaction();

        try {
            $device = Device::where('imei', $data['imei'])->lockForUpdate()->first();

            if (! $device) {
                throw new WebhookException("Device {$data['imei']} is not in the portal.", 404);
            }

            [$user, $userCreated] = $this->findOrCreateUser($data);
            $moved = $this->moveDevice($device, $user, $admin);
            $planStatus = $this->applyFields($device, $user, $data);

            commitTransaction();
        } catch (\Throwable $e) {
            rollbackTransaction();

            throw $e;
        }

        return [
            'user_id'      => (string) $user->id,
            'device_id'    => (string) $device->id,
            'user_created' => $userCreated,
            'device_created' => $deviceCreated,
            'moved'        => $moved,
            'plan_status'  => $planStatus,
        ];
    }

    private function payloadSim(array $payload): string
    {
        $device = is_array($payload['device'] ?? null) ? $payload['device'] : [];
        $sim = is_array($device['sim'] ?? null) ? $device['sim'] : (is_array($payload['sim'] ?? null) ? $payload['sim'] : []);

        return trim((string) ($sim['number'] ?? $sim['sim_number'] ?? $device['sim_number']
            ?? (is_string($device['sim'] ?? null) ? $device['sim'] : '')));
    }

    /** device not in the portal yet: made through the sale handler from what this event carries */
    private function createMissingDevice(array $payload, array $data): void
    {
        $device   = is_array($payload['device'] ?? null) ? $payload['device'] : [];
        $customer = is_array($payload['customer'] ?? null) ? $payload['customer'] : [];
        $account  = is_array($payload['customer_account'] ?? null) ? $payload['customer_account'] : [];

        $customer['phone'] = $customer['phone'] ?? ($data['phone'] ?: ($account['phone'] ?? null));
        $customer['name']  = $customer['name'] ?? ($account['name'] ?? null);
        $customer['address'] = $customer['address'] ?? ($account['address'] ?? null);

        $vehicle = is_array($device['vehicle'] ?? null) ? $device['vehicle'] : [];
        $vehicle['number'] = $vehicle['number'] ?? $data['vehicle'];

        $sim = is_array($device['sim'] ?? null) ? $device['sim'] : (is_array($payload['sim'] ?? null) ? $payload['sim'] : null);

        app(SaleApprovedHandler::class)->handle([
            'customer' => $customer,
            'account'  => $account ?: null,
            'device'   => array_merge($device, [
                'imei'    => $data['imei'],
                'plan_id' => $data['plan_id'],
                'icon_id' => $data['icon_id'],
                'vehicle' => $vehicle,
            ]),
            'sim'      => $sim,
            'actions'  => ['create_user' => true, 'create_device' => true, 'send_activation_command' => true],
        ]);
    }

    private function validate(array $payload): array
    {
        $device = is_array($payload['device'] ?? null) ? $payload['device'] : [];
        $customer = is_array($payload['customer'] ?? null) ? $payload['customer'] : [];
        $account = is_array($payload['customer_account'] ?? null) ? $payload['customer_account'] : [];

        $imei = trim((string) ($device['imei'] ?? ''));
        if ($imei === '' || strlen($imei) > 64) {
            throw new WebhookException('device.imei is required.');
        }

        $phone = preg_replace('/\D+/', '', (string) ($customer['phone'] ?? $account['phone'] ?? ''));
        if (strlen($phone) === 13 && strpos($phone, '880') === 0) {
            $phone = '0' . substr($phone, 3);   // 8801XXXXXXXXX -> 01XXXXXXXXX, same as a sale
        }
        $code = strtolower(trim((string) ($customer['customer_code'] ?? '')));

        if ($code === '' && $phone === '') {
            throw new WebhookException('customer.customer_code or customer.phone is required.');
        }

        $planId = $device['plan_id'] ?? null;
        $iconId = $device['icon_id'] ?? null;

        return [
            'imei'     => $imei,
            'code'     => $code,
            'phone'    => $phone,
            'username' => trim((string) ($account['username'] ?? '')),
            'name'     => trim((string) ($account['name'] ?? '')),
            'address'  => mb_substr(trim((string) ($account['address'] ?? '')), 0, 255),
            'plan_id'  => is_numeric($planId) && (int) $planId > 0 ? (int) $planId : null,
            'icon_id'  => is_numeric($iconId) && (int) $iconId > 0 ? (int) $iconId : null,
            'vehicle'  => trim((string) ($device['vehicle_number'] ?? '')),
            'status'   => in_array($device['status'] ?? null, ['active', 'inactive'], true) ? $device['status'] : null,
        ];
    }

    private function findOrCreateUser(array $data): array
    {
        $candidates = array_values(array_unique(array_filter([$data['code'], $data['phone'], strtolower($data['username'])])));

        foreach ($candidates as $username) {
            if ($user = User::where('username', $username)->lockForUpdate()->first()) {
                return [$user, false];
            }
        }

        if ($data['phone'] !== '') {
            $clean = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone_number, ' ', ''), '-', ''), '+', ''), '(', ''), ')', ''), '.', '')";
            $byPhone = User::whereNotNull('phone_number')
                ->where('phone_number', '!=', '')
                ->whereRaw("RIGHT($clean, 10) = ?", [substr($data['phone'], -10)])
                ->limit(2)
                ->lockForUpdate()
                ->get();

            if ($byPhone->count() > 1) {
                throw new WebhookException("More than one portal user has the phone number {$data['phone']}.", 409);
            }

            if ($user = $byPhone->first()) {
                return [$user, false];
            }
        }

        // a new customer (typical after a transfer): made from customer_account.
        // MotoTrack: the username is ALWAYS the customer's main number (never customer_account.username / an alternative number)
        $username = $data['phone'];

        if (! preg_match('/^01\d{9}$/', $username)) {
            throw new WebhookException('The new customer needs a main phone number like 01XXXXXXXXX to make a portal account.');
        }

        if (User::withTrashed()->where('username', $username)->exists()) {
            throw new WebhookException("The username {$username} is already used by another portal account.", 422);
        }

        $deleted = User::onlyTrashed()->whereNotNull('phone_number')->where('phone_number', '!=', '')
            ->whereRaw("RIGHT($clean, 10) = ?", [substr($username, -10)])->first();
        if ($deleted) {
            throw new WebhookException("The phone number {$username} belongs to a deleted portal account (#{$deleted->id}). Restore that account instead of making a new one.", 409);
        }

        $input = [
            'active'        => 1,
            'group_id'      => PermissionService::GROUP_USER,
            'manager_id'    => null,
            'username'      => $username,
            'phone_number'  => $data['phone'],
            'email'         => null,
            'user_type'     => 'individual',
            'password'      => 'mt123456', // default password of a NEW customer; he can change it or use "Forgot password"
            'devices_limit' => settings('main_settings.devices_limit'),
        ];

        $days = settings('main_settings.subscription_expiration_after_days');
        if (! is_null($days) && $days !== '') {
            $input['subscription_expiration'] = date('Y-m-d H:i:s', strtotime('+' . (int) $days . ' days'));
        }

        $user = $this->userService->create($input);
        $user->markEmailAsVerified();
        $this->userService->setPermissions($user, (new PermissionService())->getUserDefaults());

        $parts = preg_split('/\s+/', $data['name'], -1, PREG_SPLIT_NO_EMPTY);
        $last = count($parts) > 1 ? array_pop($parts) : '';

        (new UserClientService($user))->update(array_filter([
            'first_name' => mb_substr(implode(' ', $parts), 0, 50),
            'last_name'  => mb_substr($last, 0, 50),
            'address'    => $data['address'],
        ], function ($v) { return $v !== ''; }));

        return [$user->fresh(), true];
    }

    /** Detach the device from every non-admin owner except the new user, then attach the new user. */
    private function moveDevice(Device $device, User $user, User $admin): bool
    {
        $oldIds = $device->users()
            ->where('users.group_id', '!=', PermissionService::GROUP_ADMIN)
            ->where('users.id', '!=', $user->id)
            ->pluck('users.id')
            ->all();

        if ($oldIds) {
            $device->users()->detach($oldIds);
            Log::info('AmarTeam device moved', ['imei' => $device->imei, 'from' => $oldIds, 'to' => $user->id]);
        }

        foreach ([$user->id, $admin->id] as $userId) {
            if (! $device->users()->where('user_id', $userId)->exists()) {
                $device->users()->attach($userId);
                $this->deviceUsersService->syncAlerts($device, $userId);
            }
        }

        if ($oldIds) {
            // the device now expires with its new owner's account (same rule as the add / edit user form)
            $user->fresh()->applyExpirationToDevices();
        }

        return (bool) $oldIds;
    }

    private function applyFields(Device $device, User $user, array $data): string
    {
        $fields = [];

        if ($data['vehicle'] !== '') {
            $fields['plate_number'] = $data['vehicle'];
        }

        if ($data['icon_id'] && DeviceIcon::where('id', $data['icon_id'])->exists()) {
            $fields['icon_id'] = $data['icon_id'];
        }

        if ($data['status'] === 'inactive') {
            $fields['active'] = false;
        } elseif ($data['status'] === 'active' && (! $device->expiration_date || strtotime($device->expiration_date) > time())) {
            // never re-enable an expired device: the renewal flow does that
            $fields['active'] = true;
        }

        if ($fields) {
            $device->update($fields);
        }

        if (! $data['plan_id']) {
            return 'not_requested';
        }

        $plan = DevicePlan::active()->find($data['plan_id']);

        if (! $plan) {
            return "skipped: device plan #{$data['plan_id']} is not active in the portal";
        }

        $device->plans()->sync([$plan->id]);
        $user->devicePlans()->syncWithoutDetaching([$plan->id]);

        return 'set: ' . $plan->title;
    }

    private function actingAdmin(): User
    {
        $id = config('services.amar_team.acting_user_id');

        $admin = $id
            ? User::where('id', $id)->where('group_id', PermissionService::GROUP_ADMIN)->first()
            : User::where('group_id', PermissionService::GROUP_ADMIN)->where('active', 1)->orderBy('id')->first();

        if (! $admin) {
            throw new WebhookException('No admin user found to act as (AMAR_TEAM_ACTING_USER_ID).', 500);
        }

        return $admin;
    }
}
