<?php

namespace Tobuli\Services\AmarTeam;

use Illuminate\Support\Facades\DB;
use Tobuli\Entities\DevicePlan;

/**
 * Amar Team "device_plan.saved": the office created or changed a device plan (monthly plan) in MyTeam.
 *
 * Payload (POST api/webhooks/amar-team/device-update, signed like every Amar Team event):
 *   { "event": "device_plan.saved",
 *     "plan": { "portal_plan_id": 12 | null,   null = a new plan made in MyTeam: it is created here
 *               "title": "Monthly Plan", "regular_price": "300.00" | null, "discount_percent": 10 | null,
 *               "price": "270.00",              the amount the customer really pays (portal `price`)
 *               "duration_type": "months", "duration_value": 1, "free_months": 0,
 *               "description": "..." | null, "active": true } }
 *
 * A plan is never deleted here (devices and orders point to it): "active": false turns it off.
 * Returns { plan_id, created } so MyTeam can remember the portal id.
 */
class DevicePlanHandler
{
    public function handle(array $payload): array
    {
        $data = $this->validate($payload['plan'] ?? null);

        return DB::transaction(function () use ($data) {
            $plan = null;

            if ($data['portal_plan_id']) {
                $plan = DevicePlan::find($data['portal_plan_id']);

                if (! $plan) {
                    throw new WebhookException("Plan #{$data['portal_plan_id']} is not in the portal.", 404);
                }
            }

            $created = $plan === null;
            $plan = $plan ?: new DevicePlan();

            $plan->fill([
                'title'            => $data['title'],
                'price'            => $data['price'],
                'regular_price'    => $data['regular_price'],
                'discount_percent' => $data['discount_percent'],
                'duration_type'    => $data['duration_type'],
                'duration_value'   => $data['duration_value'],
                'bonus_value'      => $data['free_months'],   // the portal calls the free months "bonus_value"
                'description'      => $data['description'],
                'active'           => $data['active'] ? 1 : 0,
            ]);
            $plan->save();

            return ['plan_id' => $plan->id, 'created' => $created];
        });
    }

    /**
     * @param  mixed  $plan
     */
    private function validate($plan): array
    {
        if (! is_array($plan)) {
            throw new WebhookException('The plan is missing.', 422);
        }

        $title = trim((string) ($plan['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > 255) {
            throw new WebhookException('The plan title is required (max 255 characters).', 422);
        }

        if (! isset($plan['price']) || ! is_numeric($plan['price']) || (float) $plan['price'] < 0) {
            throw new WebhookException('The plan price must be a number, 0 or more.', 422);
        }

        $regular = $plan['regular_price'] ?? null;
        if ($regular !== null && (! is_numeric($regular) || (float) $regular < 0)) {
            throw new WebhookException('The regular price must be a number, 0 or more.', 422);
        }

        $discount = $plan['discount_percent'] ?? null;
        if ($discount !== null && (! is_numeric($discount) || (float) $discount < 0 || (float) $discount > 100)) {
            throw new WebhookException('The discount must be between 0 and 100.', 422);
        }

        $type = (string) ($plan['duration_type'] ?? '');
        if (! in_array($type, ['days', 'months', 'years'], true)) {
            throw new WebhookException('The duration type must be days, months or years.', 422);
        }

        $value = $plan['duration_value'] ?? null;
        if (! is_numeric($value) || (int) $value < 1 || (int) $value > 3650) {
            throw new WebhookException('The duration must be a whole number from 1 to 3650.', 422);
        }

        $free = $plan['free_months'] ?? 0;
        if (! is_numeric($free) || (int) $free < 0 || (int) $free > 60) {
            throw new WebhookException('The free months must be a whole number from 0 to 60.', 422);
        }

        $id = $plan['portal_plan_id'] ?? null;
        if ($id !== null && (! is_numeric($id) || (int) $id < 1)) {
            throw new WebhookException('The portal plan id is not valid.', 422);
        }

        return [
            'portal_plan_id'   => $id !== null ? (int) $id : null,
            'title'            => $title,
            'price'            => round((float) $plan['price'], 2),
            'regular_price'    => $regular !== null ? round((float) $regular, 2) : null,
            'discount_percent' => $discount !== null ? round((float) $discount, 2) : null,
            'duration_type'    => $type,
            'duration_value'   => (int) $value,
            'free_months'      => (int) $free,
            'description'      => isset($plan['description']) && trim((string) $plan['description']) !== '' ? (string) $plan['description'] : null,
            'active'           => (bool) ($plan['active'] ?? true),
        ];
    }
}
