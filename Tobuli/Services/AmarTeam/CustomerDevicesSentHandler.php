<?php

namespace Tobuli\Services\AmarTeam;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tobuli\Entities\Device;
use Tobuli\Entities\DevicePlan;
use Tobuli\Entities\User;
use Tobuli\Services\UserClientService;

/**
 * Amar Team "customer.devices_sent": the office chose a customer and some of his devices in MyTeam and pressed
 * "Send to MotoTrack Portal". One request carries the customer and up to 100 devices.
 *
 * Payload:
 *   { "event": "customer.devices_sent",
 *     "customer": { same keys as sale.approved: customer_code, customer_type, name, company_name, phone, email,
 *                   address, zone, sub_zone, portal_region_id, portal_sub_region_id, ... },
 *     "account":  { "username": "01712345678" },
 *     "options":  { "expiry_date": "2027-01-31", "plan_id": 3 | null, "send_activation_command": false },
 *     "devices":  [ { "imei", "brand", "model", "icon_id", "has_sos", "sos_numbers", "activation_date",
 *                     "vehicle": { "type", "number", "chassis_number" },
 *                     "sim": { "number", "operator", "expiry_date" } | null }, ... ] }
 *
 * 1. Customer: found like a sale finds him (customer code, then the phone number). When he is already in the portal
 *    his name, address, type, empty phone / e-mail are updated from MyTeam (username and password never change).
 *    When he is not, the first device makes him: username = phone number, password mt123456 (as on a sale).
 * 2. Every device goes through SaleApprovedHandler on its own (its own locks + transaction), so the rules of a sale
 *    hold: an IMEI already in the portal is reused and updated (never a second device), an IMEI that belongs to
 *    ANOTHER customer is refused, the region is applied. One failing device never stops the others.
 * 3. Plan: the chosen plan, or the portal's Monthly plan when none was chosen.
 * 4. Expiry: the device expires at the end of options.expiry_date (23:59:59). A future date makes the device
 *    active (the same call a paid order uses); a past date only sets the date.
 * 5. Setup SMS: only when options.send_activation_command is true, and only to devices made by this request.
 *
 * Returns a summary: the customer (created / updated / not_created), the plan used, and one line per device.
 */
class CustomerDevicesSentHandler
{
    const MAX_DEVICES = 100;

    private $saleHandler;

    public function __construct(SaleApprovedHandler $saleHandler)
    {
        $this->saleHandler = $saleHandler;
    }

    public function handle(array $payload): array
    {
        @set_time_limit(0); // many devices: every one is a full save

        $data = $this->validate($payload);
        $plan = $this->resolvePlan($data['plan_id']);
        $expiration = $data['expiry_date'] . ' 23:59:59';

        // 1. the customer already in the portal is brought up to date first
        $existing = $this->findUser($data['customer']);
        $customerStatus = 'not_created';
        $userId = null;

        if ($existing) {
            $this->updateUser($existing, $data['customer']);
            $customerStatus = 'updated';
            $userId = $existing->id;
        }

        // 2. every device on its own
        $lines = [];
        $counts = ['created' => 0, 'updated' => 0, 'failed' => 0];

        foreach ($data['devices'] as $device) {
            $line = $this->sendDevice($payload, $device, $plan, $expiration, $data['send_activation_command']);
            $lines[] = $line;
            $counts[$line['status']]++;

            if ($line['status'] !== 'failed') {
                $userId = $userId ?: $line['user_id'];
                if (! $existing && ! empty($line['user_created'])) {
                    $customerStatus = 'created';
                }
            }
        }

        if (! $existing && $userId && $customerStatus === 'not_created') {
            // made between our lookup and the first device (another request): it exists now
            $customerStatus = 'updated';
        }

        $user = $userId ? User::find($userId) : null;

        return [
            'user_id'         => $userId ? (string) $userId : null,
            'customer'        => [
                'status'   => $customerStatus, // created | updated | not_created
                'user_id'  => $userId ? (string) $userId : null,
                'username' => $user ? $user->username : null,
                // only a NEW account has the default password
                'default_password' => $customerStatus === 'created' ? 'mt123456' : null,
            ],
            'plan'            => $plan ? ['id' => (int) $plan->id, 'title' => (string) $plan->title] : null,
            'plan_status'     => $plan ? 'set: ' . $plan->title : 'skipped: no Monthly plan is active in the portal',
            'expiry_date'     => $data['expiry_date'],
            'counts'          => $counts,
            'devices'         => $lines,
        ];
    }

    /**
     * One device: the sale handler saves the user + device (+ region, plan), then the expiry is set.
     */
    private function sendDevice(array $payload, array $device, ?DevicePlan $plan, string $expiration, bool $sendCommand): array
    {
        $imei = preg_replace('/\s+/', '', (string) ($device['imei'] ?? ''));

        $salePayload = [
            'customer' => $payload['customer'],
            'account'  => $payload['account'] ?? null,
            'device'   => array_merge($device, ['imei' => $imei, 'plan_id' => $plan ? $plan->id : null]),
            'sim'      => is_array($device['sim'] ?? null) ? $device['sim'] : null,
            'actions'  => ['create_user' => true, 'create_device' => true, 'send_activation_command' => $sendCommand],
        ];

        try {
            $result = $this->saleHandler->handle($salePayload);
        } catch (WebhookException $e) {
            return $this->failedLine($imei, $e->getMessage());
        } catch (\Tobuli\Exceptions\ValidationException $e) {
            return $this->failedLine($imei, implode(' ', $e->getErrors()->all()));
        } catch (\App\Exceptions\DeviceLimitException $e) {
            return $this->failedLine($imei, 'Device limit of the server is reached.');
        } catch (\Throwable $e) {
            Log::error('AmarTeam devices_sent: ' . $e->getMessage(), ['imei' => $imei, 'exception' => $e]);

            return $this->failedLine($imei, 'Portal error: ' . $e->getMessage());
        }

        $line = [
            'imei'           => $imei,
            'status'         => $result['device_created'] ? 'created' : 'updated',
            'device_id'      => $result['device_id'],
            'user_id'        => $result['user_id'],
            'user_created'   => (bool) $result['user_created'],
            'plan_status'    => $result['plan_status'],
            'command_status' => $result['command_status'],
            'expiration_date' => null,
            'message'        => null,
        ];

        try {
            $line['expiration_date'] = $this->applyExpiry((int) $result['device_id'], $plan, $expiration);
        } catch (\Throwable $e) {
            // the device is saved; only the date did not work: say so, sending again fixes it
            Log::error('AmarTeam devices_sent expiry: ' . $e->getMessage(), ['imei' => $imei]);
            $line['message'] = 'Saved, but the expiry date could not be set: ' . $e->getMessage();
        }

        return $line;
    }

    /**
     * The chosen expiry. A future date: plan + active + expiry + "subscription activated" (like a paid order).
     */
    private function applyExpiry(int $deviceId, ?DevicePlan $plan, string $expiration): string
    {
        return DB::transaction(function () use ($deviceId, $plan, $expiration) {
            $device = Device::query()->lockForUpdate()->findOrFail($deviceId);

            if (strtotime($expiration) > time()) {
                if ($plan) {
                    $device->activate($plan, $expiration);
                } else {
                    $device->update(['active' => true]);
                    $device->renew($expiration);
                }
            } else {
                $device->setExpirationDate($expiration); // in the past: the usual expiry check stops it
            }

            return $expiration;
        });
    }

    private function failedLine(string $imei, string $message): array
    {
        return [
            'imei'            => $imei,
            'status'          => 'failed',
            'device_id'       => null,
            'user_id'         => null,
            'user_created'    => false,
            'plan_status'     => null,
            'command_status'  => null,
            'expiration_date' => null,
            'message'         => mb_substr(strip_tags($message), 0, 300),
        ];
    }

    /* ------------------------------------------------------------------ customer */

    /** the same order as a sale: customer code as username, the phone as username, then the phone number */
    private function findUser(array $customer): ?User
    {
        foreach (array_filter([strtolower($customer['code']), $customer['phone']]) as $username) {
            if ($user = User::where('username', $username)->first()) {
                return $user;
            }
        }

        $clean = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone_number, ' ', ''), '-', ''), '+', ''), '(', ''), ')', ''), '.', '')";
        $byPhone = User::whereNotNull('phone_number')
            ->where('phone_number', '!=', '')
            ->whereRaw("RIGHT($clean, 10) = ?", [substr($customer['phone'], -10)])
            ->limit(2)
            ->get();

        if ($byPhone->count() > 1) {
            throw new WebhookException("More than one portal user has the phone number {$customer['phone']}.", 409);
        }

        return $byPhone->first();
    }

    /**
     * Bring an existing customer up to date from MyTeam: name, address and type; phone number and e-mail only when
     * the portal has none (an e-mail another account uses is skipped). Username, password, plans and region set by a
     * portal admin are not touched here (the region follows the sale rules).
     */
    private function updateUser(User $user, array $customer): void
    {
        DB::transaction(function () use ($user, $customer) {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            $changes = [];

            if ($customer['customer_type'] && $user->user_type !== $customer['customer_type']) {
                $changes['user_type'] = $customer['customer_type'];
            }
            if (empty($user->phone_number)) {
                $changes['phone_number'] = $customer['phone'];
            }
            if (empty($user->email) && $customer['email'] !== '' && filter_var($customer['email'], FILTER_VALIDATE_EMAIL)
                && ! User::withTrashed()->whereRaw('LOWER(TRIM(email)) = ?', [$customer['email']])->exists()
                && ! DB::table('user_secondary_credentials')->where('email', $customer['email'])->exists()) {
                $changes['email'] = $customer['email'];
            }

            if ($changes) {
                $user->forceFill($changes)->save();
            }

            $parts = preg_split('/\s+/', $customer['name'], -1, PREG_SPLIT_NO_EMPTY);
            $last = count($parts) > 1 ? array_pop($parts) : '';

            (new UserClientService($user))->update(array_filter([
                'first_name' => mb_substr(implode(' ', $parts), 0, 50),
                'last_name'  => mb_substr($last, 0, 50),
                'address'    => mb_substr($customer['address'], 0, 255),
            ], function ($v) { return $v !== ''; }));
        });
    }

    /* ------------------------------------------------------------------ plan */

    /**
     * The chosen active plan, or the Monthly plan: an active plan of 1 month (cheapest first), else one called
     * "Monthly". A chosen plan that is not active fails the whole request (nothing is saved).
     */
    private function resolvePlan(?int $planId): ?DevicePlan
    {
        if ($planId) {
            $plan = DevicePlan::active()->find($planId);

            if (! $plan) {
                throw new WebhookException("Device plan #{$planId} is not active in the portal. Choose another plan.");
            }

            return $plan;
        }

        return DevicePlan::active()
            ->where('duration_type', 'months')
            ->where('duration_value', 1)
            ->orderBy('price')
            ->orderBy('id')
            ->first()
            ?: DevicePlan::active()->where('title', 'like', '%month%')->orderBy('price')->orderBy('id')->first();
    }

    /* ------------------------------------------------------------------ validation */

    private function validate(array $payload): array
    {
        $customer = $payload['customer'] ?? null;
        $devices  = $payload['devices'] ?? null;
        $options  = is_array($payload['options'] ?? null) ? $payload['options'] : [];

        if (! is_array($customer)) {
            throw new WebhookException('The request has no customer.');
        }

        if (! is_array($devices) || $devices === []) {
            throw new WebhookException('Choose at least one device.');
        }

        if (count($devices) > self::MAX_DEVICES) {
            throw new WebhookException('At most ' . self::MAX_DEVICES . ' devices can be sent at once.');
        }

        $digits = preg_replace('/\D+/', '', (string) ($customer['phone'] ?? ''));
        if (strlen($digits) === 13 && strpos($digits, '880') === 0) {
            $digits = '0' . substr($digits, 3);
        }
        if (! preg_match('/^01\d{9}$/', $digits)) {
            throw new WebhookException('Customer phone number is missing or invalid: "' . ($customer['phone'] ?? '') . '".');
        }

        $expiry = trim((string) ($options['expiry_date'] ?? ''));
        $date = \DateTime::createFromFormat('Y-m-d', $expiry);
        if (! $date || $date->format('Y-m-d') !== $expiry) {
            throw new WebhookException('options.expiry_date must be a date (Y-m-d).');
        }

        $planId = $options['plan_id'] ?? null;
        $type = strtolower(trim((string) ($customer['customer_type'] ?? '')));

        $imeis = [];
        foreach ($devices as $device) {
            if (! is_array($device)) {
                throw new WebhookException('Every device must be an object.');
            }
            $imeis[] = preg_replace('/\s+/', '', (string) ($device['imei'] ?? ''));
        }
        if (count($imeis) !== count(array_unique($imeis))) {
            throw new WebhookException('The same IMEI is in the list twice.');
        }

        return [
            'customer' => [
                'code'          => trim((string) ($customer['customer_code'] ?? '')),
                'name'          => trim((string) ($customer['name'] ?? '')),
                'phone'         => $digits,
                'email'         => strtolower(trim((string) ($customer['email'] ?? ''))),
                'address'       => trim((string) ($customer['address'] ?? '')),
                'customer_type' => in_array($type, ['individual', 'corporate'], true) ? $type : null,
            ],
            'devices'                 => array_values($devices),
            'expiry_date'             => $expiry,
            'plan_id'                 => is_numeric($planId) && (int) $planId > 0 ? (int) $planId : null,
            'send_activation_command' => ! empty($options['send_activation_command']),
        ];
    }
}
