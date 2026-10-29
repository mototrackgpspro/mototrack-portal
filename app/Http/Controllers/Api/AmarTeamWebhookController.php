<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tobuli\Entities\DevicePlan;
use Tobuli\Entities\Region;
use Tobuli\Services\AmarTeam\PaymentFeed;
use Tobuli\Services\AmarTeam\SaleApprovedHandler;
use Tobuli\Services\AmarTeam\WebhookException;

/**
 * Webhook from Amar Team (sales / inventory app).
 *
 * POST api/webhooks/amar-team
 *   X-Mototrack-Event:     sale.approved
 *   X-Mototrack-Delivery:  <uuid, same on every retry>
 *   X-Mototrack-Timestamp: <unix seconds>
 *   X-Mototrack-Signature: sha256=HMAC-SHA256(secret, timestamp + "." + raw body)
 *
 * The secret is AMAR_TEAM_WEBHOOK_SECRET in .env (the same value as MOTOTRACK_PORTAL_WEBHOOK_SECRET in Amar Team).
 * Spec: amar-team/docs/integrations/mototrack-portal-webhook.md
 */
class AmarTeamWebhookController extends Controller
{
    const TABLE = 'amar_team_webhook_deliveries';

    /** a delivery still "processing" after this many seconds is treated as crashed and can be retried */
    const PROCESSING_TIMEOUT = 120;

    /**
     * Every error comes back as JSON with the real reason, so Amar Team shows it on the sale
     * (the portal's global handler would turn it into "Whoops, looks like something went wrong.").
     */
    public function handle(Request $request, SaleApprovedHandler $handler)
    {
        try {
            return $this->process($request, $handler);
        } catch (\Throwable $e) {
            Log::error('AmarTeamWebhook crashed: ' . $e->getMessage(), [
                'delivery_id' => $request->header('X-Mototrack-Delivery'),
                'exception'   => $e,
            ]);

            return $this->fail('Portal error (' . class_basename($e) . '): ' . strip_tags($e->getMessage())
                . ' [' . basename($e->getFile()) . ':' . $e->getLine() . ']', 500);
        }
    }

    private function process(Request $request, SaleApprovedHandler $handler)
    {
        $secret = (string) config('services.amar_team.webhook_secret');

        if ($secret === '') {
            return $this->fail('Amar Team webhook is not configured on the portal (AMAR_TEAM_WEBHOOK_SECRET is empty).', 503);
        }

        $body = $request->getContent();

        if (! $this->signatureIsValid($request, $body, $secret)) {
            return $this->fail('Bad signature', 401);
        }

        $payload = json_decode($body, true);

        if (! is_array($payload)) {
            return $this->fail('The body is not valid JSON.', 400);
        }

        $event = (string) ($request->header('X-Mototrack-Event') ?: ($payload['event'] ?? ''));

        if ($event !== 'sale.approved') {
            return $this->fail("Unsupported event \"{$event}\".", 422);
        }

        $deliveryId = trim((string) ($request->header('X-Mototrack-Delivery') ?: ($payload['delivery_id'] ?? '')));

        if ($deliveryId === '' || strlen($deliveryId) > 64) {
            return $this->fail('Missing X-Mototrack-Delivery.', 422);
        }

        // Retries of one push carry the same delivery id: answer them with the stored result.
        // The table comes from database/migrations/2026_10_24_000001_create_amar_team_webhook_deliveries_table.php
        if (! \Schema::hasTable(self::TABLE)) {
            return $this->fail('The portal database is not migrated: table ' . self::TABLE . ' is missing (run php artisan migrate --force).', 500);
        }

        $existing = DB::table(self::TABLE)->where('delivery_id', $deliveryId)->first();

        if ($existing && $existing->status === 'done') {
            return response()->json(json_decode($existing->response, true) ?: ['success' => true], 200);
        }

        if ($existing && $existing->status === 'processing'
            && strtotime($existing->updated_at) > time() - self::PROCESSING_TIMEOUT
        ) {
            return $this->fail('This delivery is already being processed.', 409);
        }

        $row = [
            'event'      => $event,
            'sale_id'    => $payload['sale']['id'] ?? null,
            'invoice_no' => isset($payload['sale']['invoice_no']) ? (string) $payload['sale']['invoice_no'] : null,
            'imei'       => isset($payload['device']['imei']) ? substr((string) $payload['device']['imei'], 0, 64) : null,
            'status'     => 'processing',
            'error'      => null,
            'payload'    => $body,
            'updated_at' => now(),
        ];

        if ($existing) {
            DB::table(self::TABLE)->where('id', $existing->id)->update($row);
        } else {
            try {
                DB::table(self::TABLE)->insert($row + ['delivery_id' => $deliveryId, 'created_at' => now()]);
            } catch (\Illuminate\Database\QueryException $e) {
                // another request with the same delivery id got in first
                return $this->fail('This delivery is already being processed.', 409);
            }
        }

        try {
            $result = $handler->handle($payload);
        } catch (WebhookException $e) {
            $this->markFailed($deliveryId, $e->getMessage());

            return $this->fail($e->getMessage(), $e->getStatus());
        } catch (\Tobuli\Exceptions\ValidationException $e) {
            $message = implode(' ', $e->getErrors()->all());
            $this->markFailed($deliveryId, $message);

            return $this->fail($message, 422);
        } catch (\App\Exceptions\DeviceLimitException $e) {
            $this->markFailed($deliveryId, 'Device limit of the server is reached.');

            return $this->fail('Device limit of the server is reached.', 422);
        } catch (\Throwable $e) {
            Log::error('AmarTeamWebhook: ' . $e->getMessage(), ['delivery_id' => $deliveryId, 'exception' => $e]);
            $this->markFailed($deliveryId, $e->getMessage());

            return $this->fail('Portal error: ' . $e->getMessage(), 500);
        }

        $response = ['success' => true, 'data' => $result];

        DB::table(self::TABLE)->where('delivery_id', $deliveryId)->update([
            'status'         => 'done',
            'user_id'        => $result['user_id'] ?? null,
            'device_id'      => $result['device_id'] ?? null,
            'command_status' => $result['command_status'] ?? null,
            'response'       => json_encode($response, JSON_UNESCAPED_UNICODE),
            'updated_at'     => now(),
        ]);

        return response()->json($response, 200);
    }

    /**
     * GET api/webhooks/amar-team/device-plans
     *
     * The active device plans, for the plan select on the Amar Team sale form. Signed like the webhook,
     * with an empty body: X-Mototrack-Signature = sha256=HMAC-SHA256(secret, timestamp + ".").
     * The sale sends the chosen id back as device.plan_id; Amar Team stores the plan price as the monthly fee.
     */
    public function devicePlans(Request $request)
    {
        try {
            $secret = (string) config('services.amar_team.webhook_secret');

            if ($secret === '') {
                return $this->fail('Amar Team webhook is not configured on the portal (AMAR_TEAM_WEBHOOK_SECRET is empty).', 503);
            }

            if (! $this->signatureIsValid($request, $request->getContent(), $secret)) {
                return $this->fail('Bad signature', 401);
            }

            $plans = DevicePlan::active()
                ->orderBy('price')
                ->orderBy('id')
                ->get()
                ->map(function (DevicePlan $plan) {
                    return [
                        'id'               => $plan->id,
                        'title'            => (string) $plan->title,
                        'price'            => number_format((float) $plan->price, 2, '.', ''),
                        'regular_price'    => $plan->regular_price !== null ? number_format((float) $plan->regular_price, 2, '.', '') : null,
                        'discount_percent' => $plan->discount_percent !== null ? (float) $plan->discount_percent : null,
                        'duration_type'    => $plan->duration_type,
                        'duration_value'   => (int) $plan->duration_value,
                        'duration_text'    => (string) $plan->duration_text,
                        'free_months'      => $plan->free_months,
                        'offer_text'       => $plan->offer_text,
                        'description'      => $plan->description,
                    ];
                })
                ->values();

            return response()->json(['success' => true, 'data' => $plans], 200);
        } catch (\Throwable $e) {
            Log::error('AmarTeam device plans: ' . $e->getMessage(), ['exception' => $e]);

            return $this->fail('Portal error: ' . strip_tags($e->getMessage()), 500);
        }
    }

    /**
     * GET api/webhooks/amar-team/regions
     *
     * Every region with its sub regions, for Amar Team: its zones / sub zones are kept in sync with this list
     * (linked by these ids), and a sale sends the chosen ids back as customer.portal_region_id / portal_sub_region_id.
     * Signed like device-plans (empty body). Read only.
     */
    public function regions(Request $request)
    {
        try {
            $secret = (string) config('services.amar_team.webhook_secret');

            if ($secret === '') {
                return $this->fail('Amar Team webhook is not configured on the portal (AMAR_TEAM_WEBHOOK_SECRET is empty).', 503);
            }

            if (! $this->signatureIsValid($request, $request->getContent(), $secret)) {
                return $this->fail('Bad signature', 401);
            }

            $regions = Region::query()
                ->with(['subRegions' => function ($query) {
                    $query->orderBy('title')->orderBy('id');
                }])
                ->orderBy('title')
                ->orderBy('id')
                ->get()
                ->map(function (Region $region) {
                    return [
                        'id'          => $region->id,
                        'title'       => trim((string) $region->title),
                        'sub_regions' => $region->subRegions->map(function ($subRegion) {
                            return ['id' => $subRegion->id, 'title' => trim((string) $subRegion->title)];
                        })->values(),
                    ];
                })
                ->values();

            return response()->json(['success' => true, 'data' => $regions], 200);
        } catch (\Throwable $e) {
            Log::error('AmarTeam regions: ' . $e->getMessage(), ['exception' => $e]);

            return $this->fail('Portal error: ' . strip_tags($e->getMessage()), 500);
        }
    }

    /**
     * GET api/webhooks/amar-team/payments?since=Y-m-d H:i:s&after_id=0&limit=200
     *
     * Paid device renewals (app / web DGePay payments and admin payments), oldest first, for the Amar Team
     * payment sync. Signed like device-plans (empty body). Read only.
     */
    public function payments(Request $request, PaymentFeed $feed)
    {
        try {
            $secret = (string) config('services.amar_team.webhook_secret');

            if ($secret === '') {
                return $this->fail('Amar Team webhook is not configured on the portal (AMAR_TEAM_WEBHOOK_SECRET is empty).', 503);
            }

            if (! $this->signatureIsValid($request, $request->getContent(), $secret)) {
                return $this->fail('Bad signature', 401);
            }

            $page = $feed->page(
                $request->query('since'),
                (int) $request->query('after_id', 0),
                (int) $request->query('limit', 200)
            );

            return response()->json(['success' => true, 'data' => $page['items'], 'next' => $page['next'], 'timezone' => $page['timezone']], 200);
        } catch (\Throwable $e) {
            Log::error('AmarTeam payments feed: ' . $e->getMessage(), ['exception' => $e]);

            return $this->fail('Portal error: ' . strip_tags($e->getMessage()), 500);
        }
    }

    /** HMAC-SHA256(secret, timestamp + "." + body), and the timestamp is at most 5 minutes old */
    private function signatureIsValid(Request $request, string $body, string $secret): bool
    {
        $timestamp = (string) $request->header('X-Mototrack-Timestamp');
        $expected  = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, $secret);

        return $timestamp !== ''
            && hash_equals($expected, (string) $request->header('X-Mototrack-Signature'))
            && abs(time() - (int) $timestamp) <= 300;
    }

    private function markFailed(string $deliveryId, string $message): void
    {
        DB::table(self::TABLE)->where('delivery_id', $deliveryId)->update([
            'status'     => 'failed',
            'error'      => mb_substr($message, 0, 1000),
            'updated_at' => now(),
        ]);
    }

    private function fail(string $message, int $status)
    {
        return response()->json(['success' => false, 'message' => $message], $status);
    }
}
