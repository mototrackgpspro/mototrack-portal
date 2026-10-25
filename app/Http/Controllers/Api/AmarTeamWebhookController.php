<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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

        $body      = $request->getContent();
        $timestamp = (string) $request->header('X-Mototrack-Timestamp');
        $expected  = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, $secret);

        if ($timestamp === ''
            || ! hash_equals($expected, (string) $request->header('X-Mototrack-Signature'))
            || abs(time() - (int) $timestamp) > 300
        ) {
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
