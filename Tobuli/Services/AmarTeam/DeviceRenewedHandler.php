<?php

namespace Tobuli\Services\AmarTeam;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tobuli\Entities\Device;
use Tobuli\Entities\DevicePlan;

/**
 * Amar Team "device.renewed": a device's bill was paid in Amar Team (MyTeam): office, field staff, bulk payment...
 *
 * Payload:
 *   { "event": "device.renewed",
 *     "device":   { "imei": "866330054962752", "paid_through": "2027-01-31" | null, "plan_id": 3 | null,
 *                   "mode": "extend" | "correct" },
 *     "payment":  { "months": 3 },
 *     "payments": [ { "id": 501, "bill_no": "...", "bill_month": "2026-11", "amount": "250.00", "discount": "0.00",
 *                     "paid_at": "2026-11-07T14:20:00+06:00", "account": "bKash 44", "account_type": "mobile_wallet",
 *                     "collected_by": "Rahim", "recorded_by": "Asad", "reference": "TRX1", "note": "...",
 *                     "customer_code": "MT902620", "customer_name": "Md Arafat Rahman" } ] }
 *
 * 1. The device is found by IMEI.
 * 2. mode "extend" (default, after a payment): the expiry becomes the END of `paid_through` (23:59:59) — but never
 *    earlier than it already is (an app payment may have moved it further).
 *    mode "correct" (after a payment was reversed in Amar Team): the expiry is SET to the end of `paid_through`, also
 *    when that is earlier (Amar Team already kept what was paid in the MotoTrack app). No "renewed" event is fired.
 *    null = nothing fully paid: the expiry is not touched. The date is absolute, so a repeat changes nothing.
 * 3. When the new expiry is in the future the device is made active, so tracking starts again at once.
 * 4. `plan_id` (optional, an active plan) becomes the device's plan, like a portal payment does.
 * 5. `payments` are saved in amar_team_payments (one row per push), so the Payment report shows where the money
 *    was taken ("MyTeam" + account + collector).
 *
 * No Order / Subscription is made: the money was taken in Amar Team, and the payment feed
 * (GET .../payments) must not send it back to Amar Team as an app payment.
 *
 * NO SMS is sent here: Amar Team already sent the customer its "payment received" SMS, so the customer gets one SMS
 * per payment. (The portal's payment SMS belongs to its own DGePay / admin payments: DgepayGateway::sendPaymentSms,
 * which this handler never calls; the renew / activate events only update the SIM expiry and unblock the SIM.)
 */
class DeviceRenewedHandler
{
    const PAYMENTS_TABLE = 'amar_team_payments';

    /**
     * @return array{device_id: int, expiration_date: string|null, previous_expiration_date: string|null, changed: bool, active: bool, plan_status: string, payments_saved: int, mode?: string}
     */
    public function handle(array $payload, string $deliveryId = ''): array
    {
        $data = $this->validate($payload);

        $result = DB::transaction(function () use ($data, $deliveryId) {
            $device = Device::query()->where('imei', $data['imei'])->lockForUpdate()->first();

            if (! $device) {
                throw new WebhookException("Device {$data['imei']} is not in the portal.", 404);
            }

            $previous = $device->expiration_date; // null when the device never expires / never had a date
            $expiration = $previous;

            $correct = $data['mode'] === 'correct';

            if ($data['paid_through']) {
                $paidThrough = $data['paid_through'] . ' 23:59:59';
                // extend: never move the expiry back; correct: the paid-through date is the truth
                $expiration = (! $correct && $previous && strcmp($previous, $paidThrough) > 0) ? $previous : $paidThrough;
            }

            $changed = $expiration !== $previous;
            $makeActive = $expiration && strtotime($expiration) > time();

            if ($correct) {
                // a reversed payment: only the date is fixed (no plan change, no "renewed" event, no SIM unblock);
                // a date in the past makes the device expire through the portal's usual expiry check
                if ($changed) {
                    $device->expiration_date = $expiration; // set directly: not a renewal
                    $device->save();
                }
                $saved = $this->savePayments($deliveryId, $device, $data['payments'], $expiration);

                return [
                    'device_id'                => (int) $device->id,
                    'expiration_date'          => $expiration,
                    'previous_expiration_date' => $previous,
                    'changed'                  => $changed,
                    'active'                   => (bool) $device->fresh()->active,
                    'plan_status'              => 'not_requested',
                    'payments_saved'           => $saved,
                    'mode'                     => 'correct',
                ];
            }

            $plan = $data['plan_id'] ? DevicePlan::active()->find($data['plan_id']) : null;
            $planStatus = ! $data['plan_id']
                ? 'not_requested'
                : ($plan ? 'set: ' . $plan->title : "skipped: device plan #{$data['plan_id']} is not active in the portal");

            if ($plan && $makeActive) {
                // the same call a paid portal order uses: plan + active + expiry + "subscription activated" event
                $device->activate($plan, $expiration);
            } else {
                if ($plan) {
                    $device->plans()->sync([$plan->id]);
                }
                if ($makeActive && ! $device->active) {
                    $device->update(['active' => true]);
                }
                if ($changed) {
                    $device->renew($expiration); // expiry + "subscription renewed" event
                }
            }

            $saved = $this->savePayments($deliveryId, $device, $data['payments'], $expiration);

            return [
                'device_id'                => (int) $device->id,
                'expiration_date'          => $expiration,
                'previous_expiration_date' => $previous,
                'changed'                  => $changed,
                'active'                   => (bool) $device->fresh()->active,
                'plan_status'              => $planStatus,
                'payments_saved'           => $saved,
            ];
        });

        // MotoTrack: send app push notification on real renewal (Amar Team sends SMS, not mobile app FCM push).
        if (($result['mode'] ?? null) !== 'correct' && ! empty($result['changed'])) {
            $this->sendRenewalPush($result, $data, $deliveryId);
        }

        return $result;
    }

    private function sendRenewalPush(array $result, array $data, string $deliveryId): void
    {
        try {
            $device = Device::with('users')->find($result['device_id']);
            if (! $device) {
                return;
            }

            $customers = \Tobuli\Helpers\SMS\CustomerSmsRecipients::customersForDevice($device);
            if ($customers->isEmpty()) {
                return;
            }

            $amount = round(array_sum(array_map(function ($p) {
                return (float) ($p['amount'] ?? 0);
            }, $data['payments'] ?? [])), 2);

            $vehicle = trim((string) $device->name);
            $until = $result['expiration_date']
                ? date('d M Y', strtotime($result['expiration_date']))
                : null;

            $body = 'MotoTrack: Payment'
                . ($amount > 0 ? ' of Tk ' . rtrim(rtrim(number_format($amount, 2, '.', ''), '0'), '.') : '')
                . ' received. '
                . ($vehicle !== '' ? "{$vehicle} is active" : 'Your vehicle is active')
                . ($until ? " until {$until}" : '')
                . '. Thank you.';

            $dedupeRef = $deliveryId !== '' ? $deliveryId : ($device->id . '_' . ($result['expiration_date'] ?? ''));

            foreach ($customers as $user) {
                try {
                    $key = 'amarteam_payment_push_' . $dedupeRef . '_' . $user->id;
                    if (\Illuminate\Support\Facades\Cache::add($key, 1, now()->addDays(7))) {
                        app(\Tobuli\Services\FcmService::class)->send($user, 'Payment Confirmed', $body, [
                            'type'      => 'bill_payment',
                            'device_id' => (string) $device->id,
                        ]);
                    }
                } catch (\Throwable $e) {
                    \Log::warning('AmarTeam: payment push failed', [
                        'device_id' => $device->id,
                        'user_id'   => $user->id,
                        'error'     => $e->getMessage(),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            \Log::warning('AmarTeam: renewal push error', ['error' => $e->getMessage()]);
        }
    }

    /**
     * One report row for the push: the money, the bill months and where it was taken. Returns the payment lines saved.
     */
    private function savePayments(string $deliveryId, Device $device, array $payments, ?string $validUntil): int
    {
        if ($deliveryId === '' || $payments === [] || ! Schema::hasTable(self::PAYMENTS_TABLE)) {
            return 0;
        }

        // MotoTrack: never list one MyTeam payment twice. A payment already saved for this device by an EARLIER push
        // (MyTeam re-sends it when the portal's answer was lost and a new payment came in before the retry) is left
        // out. The same push sent again (same delivery id) still just updates its own row.
        $known = [];
        DB::table(self::PAYMENTS_TABLE)
            ->where('device_id', (int) $device->id)
            ->where('delivery_id', '!=', $deliveryId)
            ->whereNotNull('payments')
            ->orderByDesc('id')
            ->limit(500)
            ->pluck('payments')
            ->each(function ($json) use (&$known) {
                foreach ((array) json_decode((string) $json, true) as $p) {
                    if (is_array($p) && isset($p['id']) && $p['id'] !== '') {
                        $known[(string) $p['id']] = true;
                    }
                }
            });
        if ($known) {
            $payments = array_values(array_filter($payments, function ($p) use ($known) {
                return ! isset($p['id']) || ! isset($known[(string) $p['id']]);
            }));
            if ($payments === []) {
                return 0;
            }
        }

        $join = function (string $key) use ($payments): ?string {
            $values = array_values(array_unique(array_filter(array_map(function ($p) use ($key) {
                return trim((string) ($p[$key] ?? ''));
            }, $payments))));

            return $values ? mb_substr(implode(', ', $values), 0, 191) : null;
        };

        $months = array_values(array_filter(array_map(function ($p) {
            return $p['bill_month'] ?? null;
        }, $payments)));
        sort($months);

        $paidAt = array_values(array_filter(array_map(function ($p) {
            return $this->bdTime($p['paid_at'] ?? null);
        }, $payments)));
        sort($paidAt);

        $first = $payments[0];

        DB::table(self::PAYMENTS_TABLE)->updateOrInsert(
            ['delivery_id' => $deliveryId],
            [
                'device_id'     => (int) $device->id,
                'imei'          => $device->imei,
                'customer_code' => isset($first['customer_code']) ? mb_substr((string) $first['customer_code'], 0, 30) : null,
                'customer_name' => isset($first['customer_name']) ? mb_substr((string) $first['customer_name'], 0, 150) : null,
                'amount'        => round(array_sum(array_map(function ($p) { return (float) ($p['amount'] ?? 0); }, $payments)), 2),
                'discount'      => round(array_sum(array_map(function ($p) { return (float) ($p['discount'] ?? 0); }, $payments)), 2),
                'bills'         => count($payments),
                'period'        => $months ? $this->period(reset($months), end($months)) : null,
                'paid_at'       => $paidAt ? end($paidAt) : date('Y-m-d H:i:s'),
                'method'        => $join('account'),
                'received_by'   => $join('collected_by') ?: $join('recorded_by'),
                'recorded_by'   => $join('recorded_by'),
                'reference'     => $join('reference'),
                'note'          => $join('note'),
                'valid_until'   => $validUntil,
                'payments'      => json_encode($payments, JSON_UNESCAPED_UNICODE),
                'updated_at'    => now(),
                'created_at'    => now(),
            ]
        );

        return count($payments);
    }

    /** "2026-11" + "2027-01" -> "Nov 2026 - Jan 2027" */
    private function period(string $from, string $to): string
    {
        $label = function (string $month) {
            $time = strtotime($month . '-01');

            return $time ? date('M Y', $time) : $month;
        };

        return $from === $to ? $label($from) : $label($from) . ' - ' . $label($to);
    }

    /** ISO time from Amar Team -> "Y-m-d H:i:s" in Bangladesh time (the portal stores BD time) */
    private function bdTime($value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return (new \DateTime($value))->setTimezone(new \DateTimeZone('Asia/Dhaka'))->format('Y-m-d H:i:s');
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * @return array{imei: string, paid_through: string|null, plan_id: int|null, mode: string, payments: array}
     */
    private function validate(array $payload): array
    {
        $device = is_array($payload['device'] ?? null) ? $payload['device'] : [];

        $imei = trim((string) ($device['imei'] ?? ''));
        if ($imei === '' || strlen($imei) > 64) {
            throw new WebhookException('device.imei is required.');
        }

        $paidThrough = $device['paid_through'] ?? null;
        if ($paidThrough !== null && $paidThrough !== '') {
            $paidThrough = trim((string) $paidThrough);
            $date = \DateTime::createFromFormat('Y-m-d', $paidThrough);
            if (! $date || $date->format('Y-m-d') !== $paidThrough) {
                throw new WebhookException('device.paid_through must be a date (Y-m-d) or null.');
            }
        } else {
            $paidThrough = null;
        }

        $planId = $device['plan_id'] ?? null;
        $payments = is_array($payload['payments'] ?? null)
            ? array_values(array_filter($payload['payments'], 'is_array'))
            : [];

        return [
            'imei'         => $imei,
            'paid_through' => $paidThrough,
            'plan_id'      => is_numeric($planId) && (int) $planId > 0 ? (int) $planId : null,
            // anything but "correct" is the safe default: never move the expiry back
            'mode'         => ($device['mode'] ?? 'extend') === 'correct' ? 'correct' : 'extend',
            'payments'     => $payments,
        ];
    }
}
