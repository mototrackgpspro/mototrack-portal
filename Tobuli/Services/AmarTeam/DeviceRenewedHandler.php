<?php

namespace Tobuli\Services\AmarTeam;

use Illuminate\Support\Facades\DB;
use Tobuli\Entities\Device;
use Tobuli\Entities\DevicePlan;

/**
 * Amar Team "device.renewed": a device's bills were paid in Amar Team (office, field staff, bulk payment...).
 *
 * Payload:
 *   { "event": "device.renewed",
 *     "device":  { "imei": "866330054962752", "paid_through": "2027-01-31", "plan_id": 3 | null },
 *     "payment": { "months": 3, "amount": "750.00", "paid_at": "2026-11-07T14:20:00+06:00" } }
 *
 * 1. The device is found by IMEI.
 * 2. Its expiry becomes the END of `paid_through` (23:59:59) — but never earlier than it already is
 *    (an app payment may have moved it further). The date is absolute, so a repeat changes nothing.
 * 3. When the new expiry is in the future the device is made active, so tracking starts again at once.
 * 4. `plan_id` (optional, an active plan) becomes the device's plan, like a portal payment does.
 *
 * No Order / Subscription is made: the money was taken in Amar Team, and the payment feed
 * (GET .../payments) must not send it back to Amar Team as an app payment.
 */
class DeviceRenewedHandler
{
    /**
     * @return array{device_id: int, expiration_date: string, previous_expiration_date: string|null, changed: bool, active: bool, plan_status: string}
     */
    public function handle(array $payload): array
    {
        $data = $this->validate($payload);

        return DB::transaction(function () use ($data) {
            $device = Device::query()->where('imei', $data['imei'])->lockForUpdate()->first();

            if (! $device) {
                throw new WebhookException("Device {$data['imei']} is not in the portal.", 404);
            }

            $previous = $device->expiration_date; // null when the device never expires / never had a date
            $paidThrough = $data['paid_through'] . ' 23:59:59';

            // never move the expiry back
            $expiration = ($previous && strcmp($previous, $paidThrough) > 0) ? $previous : $paidThrough;
            $changed = $expiration !== $previous;
            $makeActive = strtotime($expiration) > time();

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

            return [
                'device_id'                => (int) $device->id,
                'expiration_date'          => $expiration,
                'previous_expiration_date' => $previous,
                'changed'                  => $changed,
                'active'                   => (bool) $device->fresh()->active,
                'plan_status'              => $planStatus,
            ];
        });
    }

    /**
     * @return array{imei: string, paid_through: string, plan_id: int|null}
     */
    private function validate(array $payload): array
    {
        $device = is_array($payload['device'] ?? null) ? $payload['device'] : [];

        $imei = trim((string) ($device['imei'] ?? ''));
        if ($imei === '' || strlen($imei) > 64) {
            throw new WebhookException('device.imei is required.');
        }

        $paidThrough = trim((string) ($device['paid_through'] ?? ''));
        $date = \DateTime::createFromFormat('Y-m-d', $paidThrough);
        if (! $date || $date->format('Y-m-d') !== $paidThrough) {
            throw new WebhookException('device.paid_through must be a date (Y-m-d).');
        }

        $planId = $device['plan_id'] ?? null;

        return [
            'imei'         => $imei,
            'paid_through' => $paidThrough,
            'plan_id'      => is_numeric($planId) && (int) $planId > 0 ? (int) $planId : null,
        ];
    }
}
