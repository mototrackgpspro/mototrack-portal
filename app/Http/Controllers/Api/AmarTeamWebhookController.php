<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Tobuli\Entities\Device;
use Tobuli\Entities\DeviceIcon;
use Tobuli\Entities\DevicePlan;
use Tobuli\Entities\Region;
use Tobuli\Services\AmarTeam\CustomerDevicesSentHandler;
use Tobuli\Services\AmarTeam\DeviceRenewedHandler;
use Tobuli\Services\AmarTeam\DeviceUpdateHandler;
use Tobuli\Services\AmarTeam\PaymentFeed;
use Tobuli\Services\AmarTeam\SaleApprovedHandler;
use Tobuli\Services\AmarTeam\WebhookException;

/**
 * Webhook from Amar Team (sales / inventory app).
 *
 * POST api/webhooks/amar-team
 *   X-Mototrack-Event:     sale.approved   (a sale was approved: make the user + device)
 *                          device_plan.saved  (a device plan was created / changed in Amar Team: DevicePlanHandler)
 *                          device.renewed  (a device's bills were paid in Amar Team: new expiry + plan, activate)
 *                          device.updated / device.transferred  (POST api/webhooks/amar-team/device-update: plan, icon,
 *                                          vehicle, status; transferred = the device moves to another customer)
 *                          customer.saved  (a customer was added / edited in Amar Team: the portal user is made or updated,
 *                                          no device needed; SaleApprovedHandler::handleCustomer)
 *                          device.shared (devices that belong to one customer are also attached to another, or taken
 *                                          away again with mode = unshare; SaleApprovedHandler::handleDeviceShare)
 *                          customer.password_reset (a new password for a customer's existing portal account, in
 *                                          account.password; nothing is created; SaleApprovedHandler::handlePasswordReset)
 *                          customer.devices_sent (MyTeam "Send to MotoTrack Portal": one customer + up to 100 of
 *                                          his devices, with an expiry date and a plan; CustomerDevicesSentHandler)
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
    public function handle(Request $request, SaleApprovedHandler $handler, DeviceRenewedHandler $renewedHandler, DeviceUpdateHandler $updateHandler, CustomerDevicesSentHandler $devicesSentHandler)
    {
        try {
            return $this->process($request, $handler, $renewedHandler, $updateHandler, $devicesSentHandler);
        } catch (\Throwable $e) {
            Log::error('AmarTeamWebhook crashed: ' . $e->getMessage(), [
                'delivery_id' => $request->header('X-Mototrack-Delivery'),
                'exception'   => $e,
            ]);

            return $this->fail('Portal error (' . class_basename($e) . '): ' . strip_tags($e->getMessage())
                . ' [' . basename($e->getFile()) . ':' . $e->getLine() . ']', 500);
        }
    }

    private function process(Request $request, SaleApprovedHandler $handler, DeviceRenewedHandler $renewedHandler, DeviceUpdateHandler $updateHandler, CustomerDevicesSentHandler $devicesSentHandler)
    {
        if ($blocked = $this->guard($request)) {
                return $blocked;
            }

            $secret = (string) config('services.amar_team.webhook_secret');

        if ($secret === '') {
            return $this->fail('Amar Team webhook is not configured on the portal (AMAR_TEAM_WEBHOOK_SECRET is empty).', 503);
        }

        $body = $request->getContent();

        if (! $this->signatureIsValid($request, $body, $secret)) {
            $this->noteBadSignature($request);

                return $this->fail('Bad signature', 401);
        }

        Log::info('AmarTeamWebhook accepted', ['ip' => $this->clientIp($request), 'delivery_id' => $request->header('X-Mototrack-Delivery')]);

        $this->logChangesAsMyTeam();

        $payload = json_decode($body, true);

        if (! is_array($payload)) {
            return $this->fail('The body is not valid JSON.', 400);
        }

        $event = (string) ($request->header('X-Mototrack-Event') ?: ($payload['event'] ?? ''));

        if (! in_array($event, ['sale.approved', 'device.renewed', 'device.updated', 'device.transferred', 'customer.devices_sent', 'customer.saved', 'customer.password_reset', 'device.shared', 'device_plan.saved'], true)) {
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
            'payload'    => $this->maskedBody($payload, $body),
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
            if ($event === 'device_plan.saved') {
                $result = app(\Tobuli\Services\AmarTeam\DevicePlanHandler::class)->handle($payload);
            } elseif ($event === 'customer.devices_sent') {
                $result = $devicesSentHandler->handle($payload);
            } elseif ($event === 'customer.saved') {
                $result = $handler->handleCustomer($payload);
            } elseif ($event === 'customer.password_reset') {
                $result = $handler->handlePasswordReset($payload);
            } elseif ($event === 'device.shared') {
                $result = $handler->handleDeviceShare($payload);
            } elseif ($event === 'device.renewed') {
                $result = $renewedHandler->handle($payload, $deliveryId);
            } elseif ($event === 'device.updated' || $event === 'device.transferred') {
                $result = $updateHandler->handle($payload);
            } else {
                $result = $handler->handle($payload);
            }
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
            if ($blocked = $this->guard($request)) {
                return $blocked;
            }

            $secret = (string) config('services.amar_team.webhook_secret');

            if ($secret === '') {
                return $this->fail('Amar Team webhook is not configured on the portal (AMAR_TEAM_WEBHOOK_SECRET is empty).', 503);
            }

            if (! $this->signatureIsValid($request, $request->getContent(), $secret)) {
                $this->noteBadSignature($request);

                return $this->fail('Bad signature', 401);
            }

            // ?all=1 (Amar Team plan sync) also lists the plans that are turned off
            $query = $request->boolean('all') ? DevicePlan::query() : DevicePlan::active();

            $plans = $query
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
                        'active'           => (bool) $plan->active,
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
     * GET api/webhooks/amar-team/device-icons
     *
     * Every device icon, for the "Device icon" choice of the Amar Team device form and sale form.
     * `image_url` is the picture coloured green (api/device-icon), the same look as the mobile app map.
     * Signed like device-plans (empty body). Read only.
     */
    public function deviceIcons(Request $request)
    {
        try {
            if ($blocked = $this->guard($request)) {
                return $blocked;
            }

            $secret = (string) config('services.amar_team.webhook_secret');

            if ($secret === '') {
                return $this->fail('Amar Team webhook is not configured on the portal (AMAR_TEAM_WEBHOOK_SECRET is empty).', 503);
            }

            if (! $this->signatureIsValid($request, $request->getContent(), $secret)) {
                $this->noteBadSignature($request);

                return $this->fail('Bad signature', 401);
            }

            $icons = DeviceIcon::query()
                ->orderBy('type')
                ->orderBy('id')
                ->get()
                ->map(function (DeviceIcon $icon) {
                    $path = ltrim((string) ($icon->getAttributes()['path'] ?? ''), '/');

                    return [
                        'id'        => (int) $icon->id,
                        'title'     => ucfirst((string) ($icon->type ?: 'icon')) . ' #' . $icon->id,
                        'type'      => $icon->type,
                        'path'      => $path,
                        'image_url' => $path === '' ? null : url('api/device-icon') . '?' . http_build_query(['path' => $path, 'color' => '#16a34a']),
                    ];
                })
                ->values();

            return response()->json(['success' => true, 'data' => $icons], 200);
        } catch (\Throwable $e) {
            Log::error('AmarTeam device icons: ' . $e->getMessage(), ['exception' => $e]);

            return $this->fail('Portal error: ' . strip_tags($e->getMessage()), 500);
        }
    }

    /**
     * POST api/webhooks/amar-team/device-expiry   body: {"imeis": ["862292057181166", ...]}  (1 to 100)
     *
     * The portal's expiry date of each device, for the dealer app's "My devices" list (MyTeam asks for one page).
     * Signed like the webhook (timestamp + "." + raw body). Read only.
     *   found: false       the IMEI is not in the portal
     *   expires_at         when the subscription really ends (12:00 PM BD on the expiry date), ISO 8601; null = no expiry
     *   is_expired         past the expiry (with the portal's extra time), the same rule the map / app use
     *   active             false = the device is disabled in the portal
     */
    public function deviceExpiry(Request $request)
    {
        try {
            if ($blocked = $this->guard($request)) {
                return $blocked;
            }

            $secret = (string) config('services.amar_team.webhook_secret');

            if ($secret === '') {
                return $this->fail('Amar Team webhook is not configured on the portal (AMAR_TEAM_WEBHOOK_SECRET is empty).', 503);
            }

            if (! $this->signatureIsValid($request, $request->getContent(), $secret)) {
                $this->noteBadSignature($request);

                return $this->fail('Bad signature', 401);
            }

            $imeis = json_decode($request->getContent(), true)['imeis'] ?? null;
            if (! is_array($imeis) || count($imeis) === 0 || count($imeis) > 100) {
                return $this->fail('Send "imeis": a list of 1 to 100 IMEIs.', 422);
            }

            $imeis = array_values(array_unique(array_filter(array_map(function ($imei) {
                return is_scalar($imei) ? trim((string) $imei) : '';
            }, $imeis))));

            $devices = Device::query()->whereIn('imei', $imeis)->get()->keyBy('imei');

            $rows = array_map(function (string $imei) use ($devices) {
                /** @var Device|null $device */
                $device = $devices->get($imei);

                if (! $device) {
                    return ['imei' => $imei, 'found' => false, 'active' => null, 'expires_at' => null, 'is_expired' => null];
                }

                $expiresAt = $device->expiresAt();

                return [
                    'imei'       => $imei,
                    'found'      => true,
                    'active'     => (bool) $device->active,
                    'expires_at' => $expiresAt ? $expiresAt->toIso8601String() : null,
                    'is_expired' => $device->isExpired(),
                ];
            }, $imeis);

            return response()->json(['success' => true, 'data' => $rows], 200);
        } catch (\Throwable $e) {
            Log::error('AmarTeam device expiry: ' . $e->getMessage(), ['exception' => $e]);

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
            if ($blocked = $this->guard($request)) {
                return $blocked;
            }

            $secret = (string) config('services.amar_team.webhook_secret');

            if ($secret === '') {
                return $this->fail('Amar Team webhook is not configured on the portal (AMAR_TEAM_WEBHOOK_SECRET is empty).', 503);
            }

            if (! $this->signatureIsValid($request, $request->getContent(), $secret)) {
                $this->noteBadSignature($request);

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
            if ($blocked = $this->guard($request)) {
                return $blocked;
            }

            $secret = (string) config('services.amar_team.webhook_secret');

            if ($secret === '') {
                return $this->fail('Amar Team webhook is not configured on the portal (AMAR_TEAM_WEBHOOK_SECRET is empty).', 503);
            }

            if (! $this->signatureIsValid($request, $request->getContent(), $secret)) {
                $this->noteBadSignature($request);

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
    /**
     * Users / devices created or changed by this request go to Model change logs (Setup -> Logs) like a change made
     * in the portal: by the acting admin (AMAR_TEAM_ACTING_USER_ID, else the first admin), marked "My Team".
     */
    private function logChangesAsMyTeam(): void
    {
        try {
            $id = config('services.amar_team.acting_user_id');

            $admin = $id
                ? \Tobuli\Entities\User::find($id)
                : \Tobuli\Entities\User::where('group_id', \Tobuli\Services\PermissionService::GROUP_ADMIN)->where('active', 1)->orderBy('id')->first();

            if ($admin) {
                app()->instance('mototrack.change_log_causer', $admin);
                app()->instance('mototrack.change_log_source', 'My Team');
            }
        } catch (\Throwable $e) {
            Log::warning('AmarTeamWebhook change log: ' . $e->getMessage());   // never stops the webhook
        }
    }

    private function signatureIsValid(Request $request, string $body, string $secret): bool
    {
        $timestamp = (string) $request->header('X-Mototrack-Timestamp');
        $expected  = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, $secret);

        return $timestamp !== ''
            && hash_equals($expected, (string) $request->header('X-Mototrack-Signature'))
            && abs(time() - (int) $timestamp) <= 300;
    }

    // ------------------------------------------------------------------ MotoTrack hardening

    /**
     * Optional allow-list: AMAR_TEAM_ALLOWED_IPS in .env, comma separated IPs or CIDR ranges
     * (e.g. "203.0.113.10,198.51.100.0/24"). Empty = no IP restriction (the signature is still required).
     * Also stops an address that keeps sending bad signatures (10 per minute).
     */
    private function guard(Request $request)
    {
        $ip = $this->clientIp($request);

        $list = array_filter(array_map('trim', explode(',', (string) config('services.amar_team.allowed_ips', env('AMAR_TEAM_ALLOWED_IPS', '')))));

        if ($list && ! $this->ipInList($ip, $list)) {
            Log::warning('AmarTeamWebhook blocked (IP not allowed)', ['ip' => $ip, 'path' => $request->path()]);

            return $this->fail('Forbidden', 403);
        }

        if (RateLimiter::tooManyAttempts('amar-team-bad:' . $ip, 10)) {
            Log::warning('AmarTeamWebhook blocked (too many bad signatures)', ['ip' => $ip, 'path' => $request->path()]);

            return $this->fail('Too many requests', 429);
        }

        return null;
    }

    private function noteBadSignature(Request $request): void
    {
        $ip = $this->clientIp($request);

        RateLimiter::hit('amar-team-bad:' . $ip, 60);
        Log::warning('AmarTeamWebhook bad signature', ['ip' => $ip, 'path' => $request->path(), 'user_agent' => substr((string) $request->userAgent(), 0, 120)]);
    }

    /** the real caller: behind Cloudflare the address is in CF-Connecting-IP (trusted only when the request came from Cloudflare) */
    private function clientIp(Request $request): string
    {
        $remote = (string) $request->server('REMOTE_ADDR');
        $cf     = (string) $request->header('CF-Connecting-IP');

        if ($cf !== '' && filter_var($cf, FILTER_VALIDATE_IP) && $this->ipInList($remote, self::CLOUDFLARE_RANGES)) {
            return $cf;
        }

        return $remote;
    }

    /** published Cloudflare ranges (https://www.cloudflare.com/ips/) */
    const CLOUDFLARE_RANGES = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
        '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
        '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
        '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    private function ipInList(string $ip, array $list): bool
    {
        foreach ($list as $entry) {
            if (strpos($entry, '/') === false) {
                if ($ip === $entry) {
                    return true;
                }

                continue;
            }

            list($subnet, $bits) = explode('/', $entry, 2);

            $ipBin = @inet_pton($ip);
            $netBin = @inet_pton($subnet);

            if ($ipBin === false || $netBin === false || strlen($ipBin) !== strlen($netBin)) {
                continue;
            }

            $bits  = (int) $bits;
            $bytes = intdiv($bits, 8);
            $rest  = $bits % 8;

            if ($bytes && substr($ipBin, 0, $bytes) !== substr($netBin, 0, $bytes)) {
                continue;
            }

            if ($rest) {
                $mask = (0xFF << (8 - $rest)) & 0xFF;

                if ((ord($ipBin[$bytes]) & $mask) !== (ord($netBin[$bytes]) & $mask)) {
                    continue;
                }
            }

            return true;
        }

        return false;
    }

    /** the stored copy of the push never keeps the customer's password in plain text */
    private function maskedBody(array $payload, string $body): string
    {
        if (isset($payload['account']['password']) && $payload['account']['password'] !== null) {
            $payload['account']['password'] = '***';

            return json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return $body;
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
