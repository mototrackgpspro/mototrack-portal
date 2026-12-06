<?php

namespace Tobuli\Services\AmarTeam;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tobuli\Entities\ApnConfig;
use Tobuli\Entities\Device;
use Tobuli\Entities\DeviceConfig;
use Tobuli\Entities\DeviceIcon;
use Tobuli\Entities\DevicePlan;
use Tobuli\Entities\Region;
use Tobuli\Entities\SubRegion;
use Tobuli\Entities\User;
use Tobuli\Exceptions\ValidationException;
use Tobuli\Helpers\SMS\SMSGatewayManager;
use Tobuli\Services\DeviceActivationLog;
use Tobuli\Services\DeviceConfigService;
use Tobuli\Services\DeviceService;
use Tobuli\Services\DeviceUsersService;
use Tobuli\Services\PermissionService;
use Tobuli\Services\UserClientService;
use Tobuli\Services\UserService;

/**
 * Amar Team "sale.approved": a sale with a device was approved in Amar Team.
 *
 * 1. user (customer): reuse by phone number (or by customer code, for users created before the phone number became
 *    the username), else create. A new user's username is the customer's phone number (01XXXXXXXXX), not the customer code.
 * 2. device: reuse by IMEI (must not belong to another customer), else create; put it under the user
 * 3. SIM: stored on the device; the activation SMS is sent to it (same commands as "Add device"). When the sale has
 *    SOS numbers (device.has_sos + device.sos_numbers, up to 3), "SOS,A,<n1>,<n2>,<n3>#" is sent to the SIM after them
 * 4. zone / sub zone of the customer -> Region / SubRegion of the user: by the portal ids Amar Team sends
 *    (customer.portal_region_id / portal_sub_region_id, its zones are synced from GET .../regions), else by name
 *    (created when missing)
 * 5. device plan chosen on the sale (device.plan_id, from GET api/webhooks/amar-team/device-plans) -> the device's plan
 *
 * Returns the ids shown on the sale in Amar Team.
 *
 * No duplicates: requests for the same customer / phone / IMEI run one at a time (MySQL named lock), the lookups
 * lock their rows inside the transaction, and an IMEI saved by a parallel request is reused instead of
 * failing. User + device are saved in one transaction (all or nothing). The activation SMS is only sent
 * for a device created by this request, so a repeat never sends the commands twice.
 */
class SaleApprovedHandler
{
    private $userService;
    private $deviceService;
    private $deviceUsersService;
    private $configService;

    /** actions of the current request (create_user / create_device / send_activation_command) */
    private $actions = [];

    public function __construct(
        UserService $userService,
        DeviceService $deviceService,
        DeviceUsersService $deviceUsersService,
        DeviceConfigService $configService
    ) {
        $this->userService = $userService;
        $this->deviceService = $deviceService;
        $this->deviceUsersService = $deviceUsersService;
        $this->configService = $configService;
    }

    public function handle(array $payload): array
    {
        $data = $this->validate($payload);
        $this->actions = $data['actions'];

        // Device / user services expect an acting user (normally the logged-in admin).
        $admin = $this->actingAdmin();
        setActingUser($admin);
        $this->deviceService->setActingUser($admin);

        [$user, $userCreated, $device, $deviceCreated, $planStatus] = $this->withLocks($this->lockKeys($data), function () use ($data, $admin) {
            beginTransaction();

            try {
                [$user, $userCreated] = $this->findOrCreateUser($data['customer']);
                $user = $this->applyRegion($user, $data['customer']);
                [$device, $deviceCreated] = $this->findOrCreateDevice($data, $user, $admin);
                $planStatus = $this->applyPlan($device, $user, $data['device']['plan_id']);

                commitTransaction();
            } catch (\Throwable $e) {
                rollbackTransaction();

                throw $e;
            }

            return [$user, $userCreated, $device, $deviceCreated, $planStatus];
        });

        $commandStatus = 'not_requested';

        if ($data['actions']['send_activation_command']) {
            // only a device made now gets the commands: a repeat / second sale must not re-send them
            $commandStatus = $deviceCreated
                ? $this->sendActivation($device, $data, $admin)
                : 'skipped: the device was already in the portal';
        }

        return [
            'user_id'        => (string) $user->id,
            'device_id'      => (string) $device->id,
            'user_created'   => $userCreated,
            'device_created' => $deviceCreated,
            'username'       => $user->username,
            'command_status' => $commandStatus,
            'region_id'      => $user->region_id ? (string) $user->region_id : null,
            'sub_region_id'  => $user->sub_region_id ? (string) $user->sub_region_id : null,
            'plan_status'    => $planStatus,
        ];
    }

    /**
     * Amar Team "customer.saved": a customer was added or edited in Amar Team (no device needed).
     * A customer not in the portal gets an account (username = phone, password mt123456); one already here is brought
     * up to date (name, address, type; phone / e-mail only when empty; username and password never change) and put in
     * his region. When the phone number was changed in Amar Team, customer.previous_phone finds the account by the old
     * number and gives it the new one (so no second account is made).
     */
    public function handleCustomer(array $payload): array
    {
        if (! is_array($payload['customer'] ?? null)) {
            throw new WebhookException('The request has no customer.');
        }

        $customer = $this->customerData($payload['customer']);
        $previousPhone = $this->normalizePhone($payload['customer']['previous_phone'] ?? '');
        $this->actions = ['create_user' => true, 'create_device' => false, 'send_activation_command' => false];

        setActingUser($this->actingAdmin());

        $keys = array_values(array_filter([
            $customer['code'] !== '' ? 'amar-team:customer:' . strtolower($customer['code']) : null,
            'amar-team:phone:' . substr($customer['phone'], -10),
            $customer['zone'] !== '' ? 'amar-team:regions' : null,
        ]));

        [$user, $created] = $this->withLocks($keys, function () use ($customer, $previousPhone) {
            beginTransaction();

            try {
                $user = $this->userOfOldPhone($customer, $previousPhone);
                $created = false;

                if (! $user) {
                    [$user, $created] = $this->findOrCreateUser($customer);
                }

                if (! $created) {
                    app(CustomerDevicesSentHandler::class)->updateUser($user, $customer);
                }

                $user = $this->applyRegion($user, $customer);

                commitTransaction();
            } catch (\Throwable $e) {
                rollbackTransaction();

                throw $e;
            }

            return [$user, $created];
        });

        return [
            'user_id'       => (string) $user->id,
            'customer'      => [
                'status'           => $created ? 'created' : 'updated',
                'user_id'          => (string) $user->id,
                'username'         => $user->username,
                // only a NEW account has the default password
                'default_password' => $created ? 'mt123456' : null,
            ],
            'region_id'     => $user->region_id ? (string) $user->region_id : null,
            'sub_region_id' => $user->sub_region_id ? (string) $user->sub_region_id : null,
        ];
    }

    /**
     * Amar Team "device.shared": give ANOTHER customer a view of devices that already belong to someone else, or take
     * that view away again (mode = unshare). The device is only attached to / detached from the customer in
     * user_device_pivot: the first owner keeps it, and plan, expiry and owner are not touched.
     * The customer is found like customer.saved; he is made when he has no portal account (share only).
     * Every device is a line of its own (shared | removed | already | failed), so one bad IMEI never stops the others.
     * shortcut: unshare does not remove alerts the customer set on the device, clean up when it matters.
     */
    public function handleDeviceShare(array $payload): array
    {
        if (! is_array($payload['customer'] ?? null)) {
            throw new WebhookException('The request has no customer.');
        }

        $rows = $payload['devices'] ?? null;

        if (! is_array($rows) || $rows === []) {
            throw new WebhookException('Choose at least one device.');
        }

        if (count($rows) > 100) {
            throw new WebhookException('At most 100 devices can be shared at once.');
        }

        $unshare = ($payload['mode'] ?? 'share') === 'unshare';
        $customer = $this->customerData($payload['customer']);
        $this->actions = ['create_user' => ! $unshare, 'create_device' => false, 'send_activation_command' => false];

        setActingUser($this->actingAdmin());

        return $this->withLocks(['amar-team:phone:' . substr($customer['phone'], -10)], function () use ($customer, $rows, $unshare) {
            beginTransaction();

            try {
                [$user, $created] = $this->findOrCreateUser($customer);

                if ($created) {
                    $user = $this->applyRegion($user, $customer);
                }

                $lines = [];

                foreach ($rows as $row) {
                    $lines[] = $this->shareLine($user, preg_replace('/\s+/', '', (string) ($row['imei'] ?? '')), $unshare);
                }

                commitTransaction();
            } catch (\Throwable $e) {
                rollbackTransaction();

                throw $e;
            }

            return [
                'user_id'  => (string) $user->id,
                'customer' => ['status' => $created ? 'created' : 'found', 'user_id' => (string) $user->id, 'username' => $user->username],
                'devices'  => $lines,
            ];
        });
    }

    /**
     * One device of device.shared.
     *
     * @return array{imei: string, status: string, message: string|null}
     */
    private function shareLine(User $user, string $imei, bool $unshare): array
    {
        $device = Device::where('imei', $imei)->lockForUpdate()->first();

        if (! $device) {
            return ['imei' => $imei, 'status' => 'failed', 'message' => "No portal device with IMEI {$imei}."];
        }

        $has = $device->users()->where('user_id', $user->id)->exists();

        if (! $unshare) {
            if (! $has) {
                $device->users()->attach($user->id);
                $this->deviceUsersService->syncAlerts($device, $user->id);
            }

            return ['imei' => $imei, 'status' => $has ? 'already' : 'shared', 'message' => null];
        }

        if (! $has) {
            return ['imei' => $imei, 'status' => 'already', 'message' => null];
        }

        // never leave a device without a customer: another non-admin owner must stay
        $otherOwner = $device->users()
            ->where('users.group_id', '!=', PermissionService::GROUP_ADMIN)
            ->where('users.id', '!=', $user->id)
            ->exists();

        if (! $otherOwner) {
            return ['imei' => $imei, 'status' => 'failed', 'message' => 'He is the only owner of this device in the portal, so it cannot be removed from him.'];
        }

        $device->users()->detach($user->id);

        return ['imei' => $imei, 'status' => 'removed', 'message' => null];
    }

    /**
     * Amar Team "customer.password_reset": a new password for a customer's EXISTING portal account (found the same way
     * as for customer.saved: username = customer code or phone, else phone number). Nothing is created: no account =
     * 404. The password comes in account.password (masked in the webhook log) and is hashed by the User model.
     */
    public function handlePasswordReset(array $payload): array
    {
        if (! is_array($payload['customer'] ?? null)) {
            throw new WebhookException('The request has no customer.');
        }

        $password = (string) ($payload['account']['password'] ?? '');

        if (mb_strlen($password) < 6 || mb_strlen($password) > 100) {
            throw new WebhookException('The new password must be 6 to 100 characters.', 422);
        }

        $customer = $this->customerData($payload['customer']);
        $this->actions = ['create_user' => false, 'create_device' => false, 'send_activation_command' => false];

        setActingUser($this->actingAdmin());

        $user = $this->withLocks(['amar-team:phone:' . substr($customer['phone'], -10)], function () use ($customer, $password) {
            beginTransaction();

            try {
                [$user] = $this->findOrCreateUser($customer);

                $user->password = $password;
                $user->save();

                commitTransaction();
            } catch (\Throwable $e) {
                rollbackTransaction();

                throw $e;
            }

            return $user;
        });

        return [
            'user_id'  => (string) $user->id,
            'customer' => ['status' => 'password_reset', 'user_id' => (string) $user->id, 'username' => $user->username],
        ];
    }

    /**
     * The account of a customer whose phone number was changed in Amar Team: found by the OLD number and given the
     * new one. Null when the number did not change, the new number is already known here, or the old one is not.
     */
    private function userOfOldPhone(array $customer, ?string $previousPhone): ?User
    {
        if ($previousPhone === null || $previousPhone === $customer['phone']) {
            return null;
        }

        if ($this->usernameTaken($customer['phone']) || $this->usersByPhone($customer['phone'])->isNotEmpty()) {
            return null;
        }

        $user = User::where('username', $previousPhone)->lockForUpdate()->first()
            ?: $this->usersByPhone($previousPhone)->first();

        if ($user) {
            $user->phone_number = $customer['phone'];
            $user->save();
        }

        return $user;
    }

    /* ------------------------------------------------------------------ validation */

    private function validate(array $payload): array
    {
        $customer = $payload['customer'] ?? null;
        $device   = $payload['device'] ?? null;
        $sim      = $payload['sim'] ?? null;

        if (! is_array($customer) || ! is_array($device)) {
            throw new WebhookException('The sale has no customer or no device.');
        }

        $customerData = $this->customerData($customer);

        $imei = preg_replace('/\s+/', '', (string) ($device['imei'] ?? ''));

        if (! preg_match('/^\d{15}$/', $imei)) {
            throw new WebhookException("IMEI must be exactly 15 digits: \"{$imei}\".");
        }

        $simNumber = null;

        if (is_array($sim) && trim((string) ($sim['number'] ?? '')) !== '') {
            $simNumber = $this->normalizePhone($sim['number']);

            if ($simNumber === null) {
                throw new WebhookException('SIM number must be like 01XXXXXXXXX: "' . $sim['number'] . '".');
            }
        }

        $actions = $payload['actions'] ?? [];

        // the plan is optional (old Amar Team versions send only monthly_fee)
        $planId = $device['plan_id'] ?? null;
        $planId = is_numeric($planId) && (int) $planId > 0 ? (int) $planId : null;

        return [
            'customer' => $customerData,
            'device' => [
                'plan_id'         => $planId,
                'imei'            => $imei,
                'brand'           => trim((string) ($device['brand'] ?? '')),
                'model'           => trim((string) ($device['model'] ?? '')),
                'activation_date' => $this->date($device['activation_date'] ?? null),
                'warranty_date'   => $this->date($device['warranty_date'] ?? null),
                'vehicle_number'  => trim((string) ($device['vehicle']['number'] ?? '')),
                'chassis_number'  => trim((string) ($device['vehicle']['chassis_number'] ?? '')),
                'sos_numbers'     => $this->sosNumbers($device),
                'icon_id'         => $this->iconId($device['icon_id'] ?? $device['device_icon_id'] ?? null),
            ],
            'sim' => $simNumber ? [
                'number'      => $simNumber,
                'operator'    => trim((string) ($sim['operator'] ?? '')),
                'expiry_date' => $this->date($sim['expiry_date'] ?? null),
            ] : null,
            'actions' => [
                'create_user'             => (bool) ($actions['create_user'] ?? true),
                'create_device'           => (bool) ($actions['create_device'] ?? true),
                'send_activation_command' => (bool) ($actions['send_activation_command'] ?? true),
            ],
        ];
    }

    /** the customer part of a sale / customer.saved request, checked and cleaned */
    private function customerData(array $customer): array
    {
        $phone = $this->normalizePhone($customer['phone'] ?? '');

        if ($phone === null) {
            throw new WebhookException('Customer phone number is missing or invalid: "' . ($customer['phone'] ?? '') . '".');
        }

        $customerType = strtolower(trim((string) ($customer['customer_type'] ?? '')));

        return [
            'code'          => trim((string) ($customer['customer_code'] ?? '')),
            'name'          => trim((string) ($customer['name'] ?? '')),
            'company_name'  => trim((string) ($customer['company_name'] ?? '')),
            'phone'         => $phone,
            'email'         => strtolower(trim((string) ($customer['email'] ?? ''))),
            'address'       => trim((string) ($customer['address'] ?? '')),
            'customer_type' => in_array($customerType, ['individual', 'corporate'], true) ? $customerType : null,
            // portal ids when the Amar Team zone is linked to a portal region (GET .../regions), else the names
            'region_id'     => $this->positiveId($customer['portal_region_id'] ?? null),
            'sub_region_id' => $this->positiveId($customer['portal_sub_region_id'] ?? null),
            'zone'          => $this->title($customer['zone'] ?? ''),
            'sub_zone'      => $this->title($customer['sub_zone'] ?? ''),
        ];
    }

    /**
     * SOS numbers of the sale (01XXXXXXXXX, max 3, no repeats). Empty when the device has no SOS button.
     * A wrong number fails the webhook so it is fixed in Amar Team instead of sending a bad command to the device.
     */
    private function sosNumbers(array $device): array
    {
        $raw = $device['sos_numbers'] ?? [];

        if (empty($device['has_sos']) || ! is_array($raw)) {
            return [];
        }

        $numbers = [];

        foreach ($raw as $value) {
            if (trim((string) $value) === '') {
                continue;
            }

            $number = $this->normalizePhone($value);

            if ($number === null) {
                throw new WebhookException('SOS number must be like 01XXXXXXXXX: "' . $value . '".');
            }

            $numbers[] = $number;
        }

        $numbers = array_values(array_unique($numbers));

        if (count($numbers) > 3) {
            throw new WebhookException('A device can have at most 3 SOS numbers.');
        }

        return $numbers;
    }

    /** 01XXXXXXXXX / 8801XXXXXXXXX / +880 1XXX-XXXXXX -> 01XXXXXXXXX, else null */
    private function normalizePhone($value): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $value);

        if (strlen($digits) === 13 && strpos($digits, '880') === 0) {
            $digits = '0' . substr($digits, 3);
        }

        return preg_match('/^01\d{9}$/', $digits) ? $digits : null;
    }

    private function date($value): ?string
    {
        $value = trim((string) $value);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }

    /** A positive integer id, or null. */
    /**
     * The device icon of the sale (an id from GET api/webhooks/amar-team/device-icons). An unknown id is logged and
     * ignored, so a wrong icon never blocks the sale; the device then keeps its current / default icon.
     */
    private function iconId($value): ?int
    {
        $id = $this->positiveId($value);

        if ($id && ! DeviceIcon::where('id', $id)->exists()) {
            Log::warning("AmarTeam sale: unknown device icon id {$id}, ignored");
            return null;
        }

        return $id;
    }

    private function positiveId($value): ?int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    /** "  Dhaka   North " -> "Dhaka North" (max 191 chars, "" when empty) */
    private function title($value): string
    {
        $value = is_scalar($value) ? (string) $value : '';

        return mb_substr(trim(preg_replace('/\s+/u', ' ', $value)), 0, 191);
    }

    /* ------------------------------------------------------------------ user */

    private function findOrCreateUser(array $customer): array
    {
        $username = $customer['code'] !== '' ? strtolower($customer['code']) : null;

        if ($username && $user = User::where('username', $username)->lockForUpdate()->first()) {
            return [$user, false];
        }

        // the account whose username is the customer's main number is this customer (even if its phone field differs)
        if ($user = User::where('username', $customer['phone'])->lockForUpdate()->first()) {
            return [$user, false];
        }

        $byPhone = $this->usersByPhone($customer['phone']);

        if ($byPhone->count() > 1) {
            throw new WebhookException("More than one portal user has the phone number {$customer['phone']}.", 409);
        }

        if ($user = $byPhone->first()) {
            // existing customer without a username yet: give them the phone number
            if (empty($user->username) && ! $this->usernameTaken($customer['phone'])) {
                $user->username = $customer['phone'];
                $user->save();
            }

            return [$user, false];
        }

        if (! $this->actions['create_user']) {
            throw new WebhookException("No portal user for customer {$customer['code']} / {$customer['phone']}.", 404);
        }

        // a phone number and a username are never shared: refuse instead of making a second account (or a "-2" name)
        if ($deleted = $this->usersByPhone($customer['phone'], true)->first()) {
            throw new WebhookException("The phone number {$customer['phone']} belongs to a deleted portal account (#{$deleted->id}). Restore that account instead of making a new one.", 409);
        }

        if ($this->usernameTaken($customer['phone'])) {
            throw new WebhookException("The username {$customer['phone']} is already used by another portal account.", 409);
        }

        $input = [
            'active'         => 1,
            'group_id'       => PermissionService::GROUP_USER,
            'manager_id'     => null,
            'username'       => $customer['phone'], // phone number, not the customer code (checked unique above)
            'phone_number'   => $customer['phone'],
            'email'          => $this->freeEmail($customer['email']),
            'user_type'      => $customer['customer_type'] ?: ($customer['company_name'] !== '' ? 'corporate' : 'individual'),
            'password'       => 'mt123456', // default password of a NEW customer account (existing users are never changed); the customer can change it or use "Forgot password"
            'devices_limit'  => settings('main_settings.devices_limit'),
        ];

        $expirationDays = settings('main_settings.subscription_expiration_after_days');

        if (! is_null($expirationDays) && $expirationDays !== '') {
            $input['subscription_expiration'] = date('Y-m-d H:i:s', strtotime('+' . (int) $expirationDays . ' days'));
        }

        $user = $this->userService->create($input);
        $user->markEmailAsVerified();

        $this->userService->setPermissions($user, (new PermissionService())->getUserDefaults());

        [$first, $last] = $this->splitName($customer['name']);

        (new UserClientService($user))->update(array_filter([
            'first_name' => $first,
            'last_name'  => $last,
            'address'    => mb_substr($customer['address'], 0, 255),
        ], function ($v) { return $v !== ''; }));

        return [$user->fresh(), true];
    }

    private function usersByPhone(string $phone, bool $onlyDeleted = false)
    {
        $clean = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone_number, ' ', ''), '-', ''), '+', ''), '(', ''), ')', ''), '.', '')";

        $query = $onlyDeleted ? User::onlyTrashed() : User::query();

        return $query
            ->whereNotNull('phone_number')
            ->where('phone_number', '!=', '')
            ->whereRaw("RIGHT($clean, 10) = ?", [substr($phone, -10)])
            ->limit(2)
            ->lockForUpdate()
            ->get();
    }

    private function usernameTaken(string $username): bool
    {
        return User::withTrashed()->where('username', $username)->exists();
    }

    private function freeUsername(?string $username, string $phone): string
    {
        foreach (array_filter([$username, $phone]) as $candidate) {
            if (! $this->usernameTaken($candidate)) {
                return $candidate;
            }
        }

        $base = $username ?: $phone;
        $i = 2;

        while ($this->usernameTaken("{$base}-{$i}")) {
            $i++;
        }

        return "{$base}-{$i}";
    }

    private function freeEmail(string $email): ?string
    {
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        $taken = User::withTrashed()->whereRaw('LOWER(TRIM(email)) = ?', [$email])->exists()
            || \DB::table('user_secondary_credentials')->where('email', $email)->exists();

        return $taken ? null : $email;
    }

    private function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name), -1, PREG_SPLIT_NO_EMPTY);

        if (count($parts) < 2) {
            return [mb_substr($parts[0] ?? '', 0, 50), ''];
        }

        $last = array_pop($parts);

        return [mb_substr(implode(' ', $parts), 0, 50), mb_substr($last, 0, 50)];
    }

    /* ------------------------------------------------------------------ zone / sub zone */

    /**
     * Customer zone / sub zone -> user region_id / sub_region_id.
     *
     * With the portal ids (the zone chosen in Amar Team is a synced portal region) the user gets exactly that
     * region and sub region, also when he had another one (the zone was changed in Amar Team).
     * Without them (an Amar Team zone not linked yet) the old rule stays: found by name or created, and only
     * filled when the user has no region yet.
     * The region and sub region are found by name (any case) and created when missing.
     *
     * Only empty values are filled: a region the portal admin already gave the user is never changed
     * (Regional Heads see customers by region, so a silent change would move the customer).
     */
    public function applyRegion(User $user, array $customer): User
    {
        $region = $customer['region_id'] ? Region::find($customer['region_id']) : null;

        if ($region) {
            $subRegion = $customer['sub_region_id']
                ? SubRegion::where('region_id', $region->id)->find($customer['sub_region_id'])
                : null;

            if ((int) $user->region_id !== (int) $region->id || (int) $user->sub_region_id !== (int) optional($subRegion)->id) {
                $user->region_id = $region->id;
                $user->sub_region_id = $subRegion ? $subRegion->id : null;
                $user->save();
            }

            return $user;
        }

        if ($customer['zone'] === '') {
            return $user;
        }

        $region = $this->findOrCreateRegion($customer['zone']);
        $changed = false;

        if (empty($user->region_id)) {
            $user->region_id = $region->id;
            $changed = true;
        }

        // the sub zone only goes with its own zone
        if ($customer['sub_zone'] !== '' && empty($user->sub_region_id) && (int) $user->region_id === (int) $region->id) {
            $user->sub_region_id = $this->findOrCreateSubRegion($region, $customer['sub_zone'])->id;
            $changed = true;
        }

        if ($changed) {
            $user->save();
        }

        return $user;
    }

    private function findOrCreateRegion(string $title): Region
    {
        $region = Region::query()
            ->whereRaw('LOWER(TRIM(title)) = ?', [mb_strtolower($title)])
            ->orderBy('id')
            ->first();

        return $region ?: Region::create(['title' => $title]);
    }

    private function findOrCreateSubRegion(Region $region, string $title): SubRegion
    {
        $subRegion = SubRegion::query()
            ->where('region_id', $region->id)
            ->whereRaw('LOWER(TRIM(title)) = ?', [mb_strtolower($title)])
            ->orderBy('id')
            ->first();

        return $subRegion ?: SubRegion::create(['region_id' => $region->id, 'title' => $title]);
    }

    /* ------------------------------------------------------------------ device plan */

    /**
     * The plan chosen on the sale becomes the device's plan (device_device_plan), and the customer may buy it
     * again (device_plan_user, the plans the app lists for renewal). The expiration date is not touched.
     * Never fails the webhook: the status tells Amar Team what happened.
     */
    private function applyPlan(Device $device, User $user, ?int $planId): string
    {
        if (! $planId) {
            return 'not_requested';
        }

        $plan = DevicePlan::active()->find($planId);

        if (! $plan) {
            return "skipped: device plan #{$planId} is not active in the portal";
        }

        $device->plans()->sync([$plan->id]);

        if (! $user->isAdmin()) {
            $user->devicePlans()->syncWithoutDetaching([$plan->id]);
        }

        return 'set: ' . $plan->title;
    }

    /* ------------------------------------------------------------------ device */

    /**
     * MotoTrack: the device name that a MyTeam sync should set, or null to keep the current name.
     * The vehicle number from MyTeam is both the device name and the plate number in the portal, so whenever MyTeam
     * sends a vehicle number the name follows it. An empty vehicle number never changes the name.
     */
    public static function syncedDeviceName(Device $device, ?string $vehicle): ?string
    {
        $vehicle = trim((string) $vehicle);

        if ($vehicle === '' || trim((string) $device->name) === $vehicle) {
            return null;
        }

        return $vehicle;
    }

    private function findOrCreateDevice(array $data, User $user, User $admin): array
    {
        $info = $data['device'];
        $sim  = $data['sim'];

        $fields = array_filter([
            'sim_number'          => $sim['number'] ?? null,
            'sim_expiration_date' => $sim['expiry_date'] ?? null,
            'plate_number'        => $info['vehicle_number'] ?: null,
            'vin'                 => $info['chassis_number'] ?: null,
            'device_model'        => trim($info['brand'] . ' ' . $info['model']) ?: null,
            'installation_date'   => $info['activation_date'],
            'icon_id'             => $info['icon_id'],   // the "Device icon" chosen in the Amar Team sale form
        ], function ($v) { return ! is_null($v) && $v !== ''; });

        $device = Device::where('imei', $info['imei'])->lockForUpdate()->first();
        $created = false;

        if ($device) {
            $owners = $device->users()
                ->where('users.group_id', '!=', PermissionService::GROUP_ADMIN)
                ->where('users.id', '!=', $user->id)
                ->get(['users.id', 'users.phone_number', 'users.email']);

            if ($owners->isNotEmpty()) {
                $other = $owners->first();
                throw new WebhookException(
                    "IMEI {$info['imei']} belongs to another user (" . ($other->phone_number ?: $other->email ?: "#{$other->id}") . ').',
                    409
                );
            }

            $name = self::syncedDeviceName($device, $info['vehicle_number']);
            if ($name !== null) {
                $fields['name'] = $name;
            }

            $device->update($fields);
        } else {
            if (! $data['actions']['create_device']) {
                throw new WebhookException("No portal device with IMEI {$info['imei']}.", 404);
            }

            try {
                $device = $this->deviceService->create($fields + [
                    'imei' => $info['imei'],
                    'name' => $info['vehicle_number'] ?: $info['imei'],
                    // same status colours as the Add device form
                    'icon_colors' => ['moving' => 'green', 'stopped' => 'red', 'offline' => 'black', 'engine' => 'yellow', 'power_cut' => 'orange'],
                ]);
                $created = true;
            } catch (QueryException $e) {
                // 23000 = duplicate key: the same IMEI was saved a moment ago by another request -> reuse it
                $device = $e->getCode() === '23000' ? Device::where('imei', $info['imei'])->first() : null;

                if (! $device) {
                    throw $e;
                }
            }
        }

        // MotoTrack: a device sold through Amar Team gets a 1-year warranty from its activation date (today when the
        // sale has none). It is set only when the device has no warranty yet, or when the sale sends its own warranty_date.
        $warrantyDate = $info['warranty_date']
            ?: date('Y-m-d', strtotime(($info['activation_date'] ?: date('Y-m-d')) . ' +1 year'));
        $currentWarranty = (string) $device->warranty_date;
        if ($currentWarranty === '' || substr($currentWarranty, 0, 4) === '0000' || $info['warranty_date']) {
            $device->warranty_date = $warrantyDate;
            $device->save();
        }

        // the customer, and the admin (like a device added from the admin panel)
        foreach ([$user->id, $admin->id] as $userId) {
            if (! $device->users()->where('user_id', $userId)->exists()) {
                $device->users()->attach($userId);
                $this->deviceUsersService->syncAlerts($device, $userId);
            }
        }

        // the device expires with the customer's account (same rule as the add / edit user form)
        $user->fresh()->applyExpirationToDevices();

        return [$device->fresh(), $created];
    }

    /* ------------------------------------------------------------------ activation SMS */

    /**
     * Same as "Send activation SMS" on the Add device form, plus the SOS command when the sale has SOS numbers
     * (sent last, in the same queue, so the device gets it after its server / APN setup). Never fails the webhook:
     * the user and device are already saved, the status tells Amar Team what happened.
     */
    public function sendActivation(Device $device, array $data, User $admin, bool $sendNow = true): string
    {
        if (empty($data['sim'])) {
            return $this->logNotSent($device, $admin, null, 'skipped: the sale has no SIM');
        }

        $sosCommand = $this->sosCommand($data['device']['sos_numbers']);
        $config = $this->namedDeviceConfig($data['device']['brand'], $data['device']['model'],
            $this->findDeviceConfig($data['device']['brand'], $data['device']['model']));
        $commands = [];
        $apnData = [];
        $note = '';

        if ($config) {
            $commands = $config->commands;
            $needsApn = collect($commands)->contains(function ($c) { return strpos($c, '%APN') !== false; });

            if ($needsApn) {
                $apn = $this->findApn($data['sim']['operator']);

                if ($apn) {
                    $apnData = [
                        'apn_name'     => (string) $apn->apn_name,
                        'apn_username' => (string) $apn->apn_username,
                        'apn_password' => (string) $apn->apn_password,
                    ];
                } else {
                    $commands = [];
                    $note = "no APN configuration for operator \"{$data['sim']['operator']}\" (Setup -> APN configuration)";
                }
            }
        } else {
            $note = "no device configuration for \"{$data['device']['brand']} {$data['device']['model']}\" (Setup -> Device configuration)";
        }

        // the SOS numbers are still sent when the activation commands cannot be
        if ($sosCommand) {
            $commands[] = $sosCommand;
        }

        if (empty($commands)) {
            return $this->logNotSent($device, $admin, $config, 'skipped: ' . $note);
        }

        try {
            $sender = $this->smsSender($admin);

            $this->configService
                ->setSmsManager($sender)
                ->configureDevice($device->sim_number, $apnData, array_values($commands), [
                    'device'   => $device,
                    'config'   => $config,
                    'user'     => $admin,
                    'source'   => 'Amar Team',
                    'send_now' => $sendNow,
                ]);
        } catch (ValidationException $e) {
            return $this->logNotSent($device, $admin, $config, 'failed: ' . implode(' ', $e->getErrors()->all()), $commands);
        } catch (\Throwable $e) {
            Log::error('AmarTeamWebhook activation: ' . $e->getMessage(), ['device_id' => $device->id]);

            return $this->logNotSent($device, $admin, $config, 'failed: ' . $e->getMessage(), $commands);
        }

        if ($note !== '') {
            return 'queued: SOS command only (' . $note . ')';
        }

        return $sosCommand ? 'queued (with SOS numbers)' : 'queued';
    }

    /** activation that could not be sent: still shown in the Device activation report, with the reason */
    private function logNotSent(Device $device, User $admin, ?DeviceConfig $config, string $status, array $commands = []): string
    {
        $logId = DeviceActivationLog::start((string) $device->sim_number, $commands, [
            'device' => $device,
            'config' => $config,
            'user'   => $admin,
            'source' => 'Amar Team',
        ]);

        DeviceActivationLog::update($logId, ['status' => 'failed', 'error' => Str::limit($status, 490)]);

        return $status;
    }

    /** "SOS,A,01897666345,01710815483#" — null when there are no SOS numbers */
    private function sosCommand(array $numbers): ?string
    {
        return $numbers ? 'SOS,A,' . implode(',', $numbers) . '#' : null;
    }

    /**
     * Amar Team brand / model with no configuration of that exact name yet: create it in Setup -> Device configuration
     * with the commands of the configuration that was matched, so the next sale finds it by name and it can be edited there.
     */
    private function namedDeviceConfig(string $brand, string $model, ?DeviceConfig $match): ?DeviceConfig
    {
        $brand = trim($brand);
        $model = trim($model);

        if (! $match || $brand === '' || $model === '') {
            return $match;
        }

        if (strtolower(trim($match->brand)) === strtolower($brand) && strtolower(trim($match->model)) === strtolower($model)) {
            return $match;
        }

        try {
            $named = DeviceConfig::where('brand', $brand)->where('model', $model)->first();   // may exist but be inactive

            if ($named && ! $named->active) {
                return $match;   // switched off on purpose in Setup: keep it off
            }

            if (! $named) {
                $named = DeviceConfig::create([
                    'brand'    => $brand,
                    'model'    => $model,
                    'commands' => $match->commands,
                    'edited'   => 1,   // ours: never replaced by vendor updates
                    'active'   => 1,
                ]);
            }

            return $named;
        } catch (\Throwable $e) {
            Log::warning('AmarTeamWebhook device config create: ' . $e->getMessage());

            return $match;
        }
    }

    private function findDeviceConfig(string $brand, string $model): ?DeviceConfig
    {
        $configs = DeviceConfig::active()->get();
        $brand = strtolower($brand);
        $model = strtolower($model);

        $match = $configs->first(function ($c) use ($brand, $model) {
            return strtolower(trim($c->brand)) === $brand && strtolower(trim($c->model)) === $model;
        }) ?: $configs->first(function ($c) use ($model) {
            return $model !== '' && strtolower(trim($c->model)) === $model;
        });

        if (! $match && $brand !== '') {
            $sameBrand = $configs->filter(function ($c) use ($brand) {
                return strtolower(trim($c->brand)) === $brand;
            });

            if ($sameBrand->count() === 1) {
                $match = $sameBrand->first();
            }
        }

        // brand written differently in Amar Team, e.g. "jimi-concox" for the "Concox" configuration
        if (! $match && $brand !== '') {
            $match = $configs->first(function ($c) use ($brand) {
                $cb = strtolower(trim($c->brand));
                return $cb !== '' && (strpos($brand, $cb) !== false || strpos($cb, $brand) !== false);
            });
        }

        if (! $match && $id = config('services.amar_team.device_config_id')) {
            $match = DeviceConfig::active()->find($id);
        }

        // no match (e.g. "Other" brand): all MotoTrack trackers use the GT06 port, so use the default
        // configuration: "... MotoTrack server" first, then the Add device form default (Concox / GT06), then the only one
        if (! $match) {
            $byName = function ($word) use ($configs) {
                return $configs->first(function ($c) use ($word) {
                    return stripos($c->fullName, $word) !== false;
                });
            };
            $match = $byName('mototrack') ?: $byName('concox') ?: $byName('gt06')
                ?: ($configs->count() === 1 ? $configs->first() : null);
        }

        return $match;
    }

    private function findApn(string $operator): ?ApnConfig
    {
        $operator = strtolower(trim($operator));

        if ($operator === '') {
            return null;
        }

        return ApnConfig::active()->get()->first(function ($apn) use ($operator) {
            return strpos(strtolower((string) $apn->name), $operator) !== false
                || strtolower((string) $apn->apn_name) === $operator;
        });
    }

    /** same choice as the Add device form */
    private function smsSender(User $admin)
    {
        if (settings('sms_gateway.use_as_system_gateway')) {
            $args = ['request_method' => 'system'];
        } elseif ($admin->sms_gateway) {
            $args = null;
        } else {
            $args = ['request_method' => 'server'];
        }

        try {
            return (new SMSGatewayManager())->loadSender($admin, $args);
        } catch (ValidationException $e) {
            throw new ValidationException(['sms' => 'No SMS gateway is set up (Setup -> SMS gateway).']);
        }
    }

    /* ------------------------------------------------------------------ duplicate guard */

    /** one lock per customer code, phone number and IMEI of the sale (+ one for regions, so a zone is not created twice) */
    private function lockKeys(array $data): array
    {
        return array_values(array_filter([
            $data['customer']['code'] !== '' ? 'amar-team:customer:' . strtolower($data['customer']['code']) : null,
            'amar-team:phone:' . substr($data['customer']['phone'], -10),
            'amar-team:imei:' . $data['device']['imei'],
            $data['customer']['zone'] !== '' ? 'amar-team:regions' : null,
        ]));
    }

    /**
     * Run $callback while holding every lock (each waits up to 15 s).
     *
     * Uses MySQL named locks (GET_LOCK), so it needs nothing extra — no Redis, no cache driver.
     * The locks belong to this DB connection and are always released in "finally".
     */
    private function withLocks(array $keys, callable $callback)
    {
        $held = [];

        try {
            foreach ($keys as $key) {
                $name = substr('at:' . sha1($key), 0, 64); // MySQL lock names are max 64 chars
                $got = \DB::selectOne('SELECT GET_LOCK(?, 15) AS got', [$name])->got ?? null;

                if ((int) $got !== 1) {
                    throw new WebhookException('This customer or device is being saved by another request. Send again in a moment.', 409);
                }

                $held[] = $name;
            }

            return $callback();
        } finally {
            foreach (array_reverse($held) as $name) {
                try {
                    \DB::selectOne('SELECT RELEASE_LOCK(?) AS released', [$name]);
                } catch (\Throwable $e) {
                    Log::warning('AmarTeamWebhook: could not release lock', ['error' => $e->getMessage()]);
                }
            }
        }
    }

    /* ------------------------------------------------------------------ helpers */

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
