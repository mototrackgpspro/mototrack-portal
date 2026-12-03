<?php

namespace Tobuli\Services\AmarTeam;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tobuli\Entities\Device;
use Tobuli\Entities\DeviceIcon;
use Tobuli\Entities\DevicePlan;
use Tobuli\Entities\User;
use Tobuli\Services\DeviceActivationLog;
use Tobuli\Services\DeviceUsersService;
use Tobuli\Services\PermissionService;
use Tobuli\Services\UserClientService;
use Tobuli\Services\UserService;

/**
 * Amar Team "device.updated" / "device.transferred": a device was changed (plan, icon, vehicle, status) or given to
 * another customer in Amar Team.
 *
 * 1. The device is found by IMEI. When it is not in the portal: 404, unless services.amar_team.device_create_missing
 *    (AMAR_TEAM_DEVICE_CREATE_MISSING=true) is on: then the customer and the device are made first through the sale
 *    handler (an existing customer / device is reused, never duplicated; no activation SMS from there, step 6 sends it).
 * 2. The customer who has it NOW (`customer`) is found by customer code (username), then by phone, then by
 *    `customer_account.username`. When there is none, the user is made from `customer_account`.
 * 3. When the device belongs to other customers, it is moved: detached from them, attached to the new user.
 *    Admin users stay attached. History, position and expiry stay with the device.
 * 4. plan, icon, vehicle number, SIM number and active / inactive are applied. monthly_fee is not stored (the plan holds the price).
 * 5. expiry_date: applied ONLY when Amar Team says staff changed it in its Edit device form (device.expiry_changed = true).
 *    Then the portal sets exactly that date (later, earlier or in the past). Every other expiry_date is skipped: Amar Team
 *    also moves it to the customer's bill day (devices:align), and a bill day must never move the portal expiry - only a
 *    payment (device.renewed) or a deliberate change does. An older Amar Team without the flag never changes the expiry.
 *    services.amar_team.device_expiry_mode = off ignores the date completely.
 * 6. region / sub region: a customer who has NO region yet gets the one of his Amar Team zone / sub zone (the portal ids
 *    when the zone is linked, else found or made by name, same as a sale). A customer who already has a region is never moved
 *    (Regional Heads see customers by region); admin users are skipped.
 * 7. After the commit: a setup SMS (APN + server address, same as the sale's activation SMS) is sent ONLY when this
 *    update changed the SIM number or the IMEI (or made the device). Any other update (plan, icon, vehicle, customer,
 *    expiry ...) sends no SMS. For a changed SIM / IMEI it is sent even when the old tracker / SIM had connected before;
 *    a device made by this update gets it only when it never connected, at most once per 24 hours. Switch off with
 *    services.amar_team.device_server_sms = false. The result is returned as `command_status`.
 *
 * 0. IMEI changed in Amar Team: when no portal device has the new IMEI, the existing device is found by
 *    device.portal_device_id (the device_id this webhook returned earlier) or device.previous_imei, and its IMEI is changed
 *    to the new one. The same record keeps its history, customer and expiry; no new device is made.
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

        // IMEI changed in Amar Team: change it on the existing device (step 0) BEFORE anything looks the device up by IMEI
        $imeiChanged = $this->applyImeiChange($data);

        // Device not in the portal yet: make it (and its customer, when missing) like a sale. A device that is already
        // here is never made again. Off by default (see the class comment).
        $deviceCreated = false;
        if (config('services.amar_team.device_create_missing', false) && ! Device::where('imei', $data['imei'])->exists()) {
            $this->createMissingDevice($payload, $data);   // own transaction, like a sale
            $deviceCreated = true;
        }

        $admin = $this->actingAdmin();
        setActingUser($admin);

        beginTransaction();

        try {
            $device = Device::where('imei', $data['imei'])->lockForUpdate()->first();

            if (! $device) {
                throw new WebhookException("Device {$data['imei']} is not in the portal.", 404);
            }

            // SIM before the update: the setup SMS is sent only when the SIM (or the IMEI) changes
            $simBefore = trim((string) $device->sim_number);
            $simChanged = $data['sim'] !== '' && $data['sim'] !== $simBefore;

            [$user, $userCreated] = $this->findOrCreateUser($data);
            // A shared device (more than one non-admin user) keeps ALL its users on a normal update;
            // only a transfer (event device.transferred) moves it to the new customer.
            $isTransfer = ($payload['event'] ?? '') === 'device.transferred';
            $moved = $this->moveDevice($device, $user, $admin, $isTransfer);
            $planStatus = $this->applyFields($device, $user, $data);
            $regionStatus = $this->applyRegion($user, $data);
            $expiryStatus = $this->applyExpiry($device, $data);

            commitTransaction();
        } catch (\Throwable $e) {
            rollbackTransaction();

            throw $e;
        }

        // after the commit: everything above is saved, so a problem with the SMS never undoes it
        // only when the tracker side changed: a new SIM, a new IMEI (another tracker), or a device just made from this update
        $changed = array_values(array_filter([
            $deviceCreated ? 'new device' : null,
            $simChanged ? "SIM {$simBefore} -> {$data['sim']}" : null,
            $imeiChanged ? "IMEI {$imeiChanged}" : null,
        ]));

        $serverSms = $changed
            ? $this->sendServerSetupSms($device, $data, $admin, implode(', ', $changed))
            : 'skipped: SIM and IMEI not changed';

        return [
            'user_id'        => (string) $user->id,
            'device_id'      => (string) $device->id,
            'user_created'   => $userCreated,
            'device_created' => $deviceCreated,
            'imei_changed'   => $imeiChanged,
            'moved'          => $moved,
            'plan_status'    => $planStatus,
            'expiry_status'  => $expiryStatus,
            'region_status'  => $regionStatus,
            'command_status' => mb_substr($serverSms, 0, 250),   // the webhook log column holds 255 characters
        ];
    }

    /**
     * Step 0: the IMEI was changed in Amar Team. When no portal device has the new IMEI yet, find the device by
     * portal_device_id (only when previous_imei is empty or matches it) or by previous_imei, and change its IMEI.
     * The Device model then moves the tracker record (traccar_devices.uniqueId) to the new IMEI as well.
     * Returns "OLD -> NEW", or null when nothing was changed.
     */
    private function applyImeiChange(array $data): ?string
    {
        $new = $data['imei'];
        $previous = $data['previous_imei'];

        if (! $data['portal_device_id'] && ($previous === '' || $previous === $new)) {
            return null;   // no IMEI change in this request
        }

        if (Device::where('imei', $new)->exists()) {
            return null;   // already done, or the new IMEI is already a portal device: handled by IMEI as usual
        }

        beginTransaction();

        try {
            $device = null;

            if ($data['portal_device_id']) {
                $byId = Device::where('id', $data['portal_device_id'])->lockForUpdate()->first();
                if ($byId && ($previous === '' || $byId->imei === $previous)) {
                    $device = $byId;
                }
            }

            if (! $device && $previous !== '' && $previous !== $new) {
                $device = Device::where('imei', $previous)->lockForUpdate()->first();
            }

            if (! $device) {
                rollbackTransaction();
                return null;   // old device not found: continue as a normal update (404 / create missing)
            }

            $old = $device->imei;
            $device->update(['imei' => $new]);

            commitTransaction();
        } catch (\Throwable $e) {
            rollbackTransaction();

            throw new WebhookException('IMEI change failed: ' . $e->getMessage(), 409);
        }

        Log::info("AmarTeamWebhook: device #{$device->id} IMEI changed {$old} -> {$new}");

        return "{$old} -> {$new}";
    }

    /**
     * Make a missing device through the sale handler (customer found by phone or made, device made, plan applied).
     * No activation SMS is requested here: sendServerSetupSms() below sends it (queued, once per 24 hours, only when the
     * tracker has never connected). Throws a WebhookException (bad phone, IMEI not 15 digits ...): the message is shown in
     * Amar Team next to the device.
     */
    private function createMissingDevice(array $payload, array $data): void
    {
        $device   = is_array($payload['device'] ?? null) ? $payload['device'] : [];
        $customer = is_array($payload['customer'] ?? null) ? $payload['customer'] : [];
        $account  = is_array($payload['customer_account'] ?? null) ? $payload['customer_account'] : [];

        $customer['phone']   = $data['phone'] !== '' ? $data['phone'] : ($account['phone'] ?? null);
        $customer['name']    = $customer['name'] ?? ($account['name'] ?? null);
        $customer['address'] = $customer['address'] ?? ($account['address'] ?? null);

        app(SaleApprovedHandler::class)->handle([
            'customer' => $customer,
            'account'  => $account ?: null,
            'device'   => [
                'imei'    => $data['imei'],
                'plan_id' => $data['plan_id'],
                'icon_id' => $data['icon_id'],
                'brand'   => $data['brand'],
                'model'   => $data['model'],
                'vehicle' => ['number' => $data['vehicle']],
            ],
            'sim'      => $data['sim'] !== '' ? ['number' => $data['sim'], 'operator' => $data['operator']] : null,
            'actions'  => ['create_user' => true, 'create_device' => true, 'send_activation_command' => false],
        ]);
    }

    /**
     * Give a customer with no region the region / sub region of his Amar Team zone (the work is done by the sale handler,
     * so a zone is matched / made exactly like a sale). A region that is already set is never changed.
     */
    private function applyRegion(User $user, array $data): string
    {
        if ($user->isAdmin()) {
            return 'skipped: admin user';
        }

        if (! empty($user->region_id)) {
            return 'skipped: the customer already has a region';
        }

        if (! $data['region_id'] && $data['zone'] === '') {
            return 'skipped: the customer has no zone in Amar Team';
        }

        app(SaleApprovedHandler::class)->applyRegion($user, [
            'region_id'     => $data['region_id'],
            'sub_region_id' => $data['sub_region_id'],
            'zone'          => $data['zone'],
            'sub_zone'      => $data['sub_zone'],
        ]);

        return $user->region_id ? 'set: region #' . $user->region_id : 'skipped: no region found';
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

        // brand / model / SIM operator: only used to pick the setup SMS (not part of Amar Team's change hash)
        $activation = is_array($payload['activation'] ?? null) ? $payload['activation'] : [];

        return [
            'imei'     => $imei,
            // IMEI change (step 0): the portal device id returned by this webhook before, and / or the IMEI before the change
            'portal_device_id' => is_numeric($device['portal_device_id'] ?? null) && (int) $device['portal_device_id'] > 0 ? (int) $device['portal_device_id'] : null,
            'previous_imei'    => trim((string) ($device['previous_imei'] ?? ($device['old_imei'] ?? ''))),
            'code'     => $code,
            'phone'    => $phone,
            'username' => trim((string) ($account['username'] ?? '')),
            'name'     => trim((string) ($account['name'] ?? '')),
            'address'  => mb_substr(trim((string) ($account['address'] ?? '')), 0, 255),
            'plan_id'  => is_numeric($planId) && (int) $planId > 0 ? (int) $planId : null,
            'icon_id'  => is_numeric($iconId) && (int) $iconId > 0 ? (int) $iconId : null,
            'vehicle'  => trim((string) ($device['vehicle_number'] ?? '')),
            'status'   => in_array($device['status'] ?? null, ['active', 'inactive'], true) ? $device['status'] : null,
            'sim'      => $this->cleanSim($device['sim_number'] ?? null),
            'expiry'   => $this->cleanDate($device['expiry_date'] ?? null),
            // true only when staff changed the expiry date in Amar Team's Edit device form (see the class comment, 5)
            'expiry_changed' => filter_var($device['expiry_changed'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'brand'    => trim((string) ($activation['brand'] ?? '')),
            'model'    => trim((string) ($activation['model'] ?? ($device['model'] ?? ''))),
            'operator' => trim((string) ($activation['sim_operator'] ?? '')),
            'region_id'     => is_numeric($customer['portal_region_id'] ?? null) && (int) $customer['portal_region_id'] > 0 ? (int) $customer['portal_region_id'] : null,
            'sub_region_id' => is_numeric($customer['portal_sub_region_id'] ?? null) && (int) $customer['portal_sub_region_id'] > 0 ? (int) $customer['portal_sub_region_id'] : null,
            'zone'          => mb_substr(trim((string) ($customer['zone'] ?? '')), 0, 191),
            'sub_zone'      => mb_substr(trim((string) ($customer['sub_zone'] ?? '')), 0, 191),
        ];
    }

    /** SIM number like 01XXXXXXXXX ('' = none or not a Bangladeshi number: the portal's SIM is left alone) */
    private function cleanSim($value): string
    {
        $sim = preg_replace('/\D+/', '', (string) $value);

        if (strlen($sim) === 13 && strpos($sim, '880') === 0) {
            $sim = '0' . substr($sim, 3);
        }

        return preg_match('/^01\d{9}$/', $sim) ? $sim : '';
    }

    /** Y-m-d or null (an empty or bad value is ignored, never an error) */
    private function cleanDate($value)
    {
        $value = trim((string) $value);
        $date = \DateTime::createFromFormat('Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $value : null;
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

    /**
     * Detach the device from every non-admin owner except the new user, then attach the new user.
     * Exception: on a normal update (not a transfer) a device that has more than one non-admin user is shared,
     * so its users are left exactly as they are (nobody is removed, nobody is added).
     */
    private function moveDevice(Device $device, User $user, User $admin, bool $isTransfer = false): bool
    {
        if (! $isTransfer) {
            $ownerCount = $device->users()
                ->where('users.group_id', '!=', PermissionService::GROUP_ADMIN)
                ->count();

            if ($ownerCount > 1) {
                Log::info('AmarTeam device has several users, users not changed', ['imei' => $device->imei, 'users' => $ownerCount]);

                return false;
            }
        }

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
            // MotoTrack: the device KEEPS its own expiry date (it is paid per device). Only the new owner's account date
            // follows his devices. (applyExpirationToDevices() was used here: it copied the account date onto EVERY
            // device of the new owner, changing expiry dates that nobody changed in My Team.)
            User::syncExpirationFromDevice($device->id);
        }

        return (bool) $oldIds;
    }

    private function applyFields(Device $device, User $user, array $data): string
    {
        $fields = [];

        if ($data['vehicle'] !== '') {
            // MyTeam's vehicle number is both the device name and the plate number
            $name = SaleApprovedHandler::syncedDeviceName($device, $data['vehicle']);
            if ($name !== null) {
                $fields['name'] = $name;
            }
            $fields['plate_number'] = $data['vehicle'];
        }

        if ($data['icon_id'] && DeviceIcon::where('id', $data['icon_id'])->exists()) {
            $fields['icon_id'] = $data['icon_id'];
        }

        // the SIM inside the device (an empty value never wipes the portal's SIM)
        if ($data['sim'] !== '' && $data['sim'] !== trim((string) $device->sim_number)) {
            $fields['sim_number'] = $data['sim'];
        }

        if ($data['status'] === 'inactive') {
            $fields['active'] = false;
        } elseif ($data['status'] === 'active' && (! $device->expiration_date || ! $device->isExpiredWithoutExtra())) {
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

    /** The expiry date from Amar Team: see the class comment, point 5. Returns what happened, for the webhook log. */
    private function applyExpiry(Device $device, array $data): string
    {
        if ($data['expiry'] === null) {
            return 'not_requested';
        }

        if (config('services.amar_team.device_expiry_mode') === 'off') {
            return 'skipped: expiry sync is switched off';
        }

        // a date that was not changed by staff (e.g. the bill day of next month) never moves the portal expiry
        if (! $data['expiry_changed']) {
            return "skipped: {$data['expiry']} was not changed in My Team (bill day dates are not applied)";
        }

        $expiration = $data['expiry'] . ' 23:59:59';
        $current = $device->expiration_date;   // null = the device has no expiry date

        if ($current && strcmp($current, $expiration) === 0) {
            return 'same: ' . $expiration;
        }

        // exactly the date staff set in My Team. Not a renewal (no "subscription renewed" event) and the device is not
        // re-enabled here; Device::boot moves the customer's account date with it, like an admin edit in the portal.
        $device->setExpirationDate($expiration);

        return 'set: ' . $expiration;
    }

    /**
     * A device that has never connected gets the setup SMS (APN + server address) so it points at this server.
     * Never throws: returns a short status for the webhook log (queued... / skipped: ... / failed: ...).
     */
    /**
     * $reason: what changed (new SIM / new IMEI / new device). A changed SIM or IMEI means a tracker or SIM that has not
     * been set up yet, so the "connected" and 24-hour checks below are not used for it (they belong to the old SIM / tracker).
     * Repeating the same request sends nothing again: the SIM / IMEI is then already the same.
     */
    private function sendServerSetupSms(Device $device, array $data, User $admin, string $reason = ''): string
    {
        $isChange = $reason !== '' && $reason !== 'new device';

        if (! config('services.amar_team.device_server_sms', true)) {
            return 'not_requested';
        }

        try {
            $device = Device::with('traccar')->find($device->id);   // fresh: the SIM saved above and the tracker times

            if (! $device) {
                return 'skipped: device not found';
            }

            if (trim((string) $device->sim_number) === '') {
                return 'skipped: the device has no SIM number';
            }

            if (! $device->active) {
                return 'skipped: the device is switched off';
            }

            // the same test as the "Not connected" text of the device list: no position and no ack ever received
            $time = max($device->getTime(), $device->getAckTime());

            if (! $isChange && ! empty($time) && substr((string) $time, 0, 4) !== '0000') {
                return 'skipped: the device is connected';
            }

            // one setup SMS per device per day (every push of the same device would otherwise send it again)
            if (! $isChange
                && DeviceActivationLog::ensureTable()
                && DB::table(DeviceActivationLog::TABLE)
                    ->where('imei', $device->imei)
                    ->where('source', 'Amar Team')
                    ->where('created_at', '>=', date('Y-m-d H:i:s', time() - 86400))
                    ->exists()) {
                return 'skipped: a setup SMS was already sent in the last 24 hours';
            }

            // queued (the "send" queue worker of the scheduler sends them one after the other): a web worker is never held
            // for the SMS delays, even when many devices are pushed in a row
            $result = app(SaleApprovedHandler::class)->sendActivation($device, [
                'sim'    => ['number' => $device->sim_number, 'operator' => $data['operator']],
                'device' => ['brand' => $data['brand'], 'model' => $data['model'], 'sos_numbers' => []],
            ], $admin, false);

            return $reason !== '' ? "{$result} ({$reason})" : $result;
        } catch (\Throwable $e) {
            Log::error('AmarTeamWebhook device setup SMS: ' . $e->getMessage(), ['imei' => $data['imei']]);

            return 'failed: ' . $e->getMessage();
        }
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
