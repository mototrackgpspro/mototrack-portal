<?php

namespace App\ErpApi\Http;

use App\ErpApi\Models\ErpClient;
use App\ErpApi\Support\ErpApiException;
use App\ErpApi\Support\ErpSafe;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tobuli\Entities\Event;
use Tobuli\Entities\User;

/**
 * POST /erp-api/v1/vms/provision
 *
 * Called by the VMS (Super Admin) when a company is created or re-synced, so the
 * ERP API client is made here automatically instead of by hand on "API Clients".
 *
 * Security: the body must be signed with the shared secret VMS_PROVISION_SECRET
 * (same value as MOTOTRACK_WEBHOOK_SECRET in the VMS .env):
 *   X-VMS-Timestamp: <unix time>
 *   X-VMS-Signature: sha256=HMAC_SHA256("<timestamp>.<raw body>", secret)
 *
 * Events:
 *   company.registered     -> find the customer account, create (or update) its API client,
 *                             return client_id + a new client_secret
 *   client.status_changed  -> enable / disable the API client
 *
 * The customer account is found by (first match): tenant.mototrack_account (id, email or phone),
 * then tenant.contact_email, then tenant.contact_phone. Admin accounts are never used.
 */
class VmsProvisionController
{
    const MAX_CLOCK_SKEW = 300; // seconds

    public function handle(Request $request)
    {
        $this->verifySignature($request);

        $event = (string)$request->input('event', $request->header('X-VMS-Event', ''));

        switch ($event) {
            case 'company.registered':
                return $this->registered($request);
            case 'client.status_changed':
                return $this->statusChanged($request);
        }

        throw new ErpApiException('INVALID_PARAMETER', 'Unknown event: ' . Str::limit(preg_replace('/[^a-z._]/', '', $event), 60), 422);
    }

    private function registered(Request $request)
    {
        $tenant = (array)$request->input('tenant', []);
        $api    = (array)$request->input('api_client', []);
        $slug   = Str::slug((string)($tenant['slug'] ?? ''));

        if ($slug === '') {
            throw new ErpApiException('INVALID_PARAMETER', 'tenant.slug is required.', 422);
        }

        $user = $this->findAccount($tenant);

        if (!$user) {
            throw new ErpApiException(
                'ACCOUNT_NOT_FOUND',
                'No MotoTrack customer account matches this company (tried '
                . implode(', ', array_filter([
                    $tenant['mototrack_account'] ?? null,
                    $tenant['contact_email'] ?? null,
                    $tenant['contact_phone'] ?? null,
                ])) . '). Create the customer in MotoTrack first, or enter its MotoTrack account (email, phone or id) on the company page in VMS.',
                422
            );
        }

        $name = Str::limit(trim((string)($tenant['name'] ?? $slug)), 80, '') . ' [vms:' . $slug . ']';

        $client = null;
        if (!empty($api['client_id'])) {
            $client = ErpClient::where('client_id', (string)$api['client_id'])->first();
        }
        if (!$client) {
            $client = ErpClient::where('name', 'like', '%[vms:' . $slug . ']')->first();
        }

        $secret = Str::random(40);
        $rate   = max(10, min(2000, (int)($api['calls_per_minute'] ?? 120)));

        // alerts go straight to the company's VMS, signed with the secret VMS gave us
        $webhook = trim((string)($api['alert_webhook_url'] ?? ''));
        $webhookNote = null;
        if ($webhook !== '' && ($problem = ErpSafe::webhookProblem($webhook))) {
            $webhookNote = 'Alert webhook not set: ' . $problem;
            $webhook = '';
        }
        $webhookSecret = $webhook !== '' ? (string)($api['alert_webhook_secret'] ?? '') : '';
        if ($webhook !== '' && strlen($webhookSecret) < 16) {
            $webhookSecret = Str::random(40);
        }

        $isNew = !$client;
        $client = $client ?: new ErpClient(['client_id' => 'erp_' . Str::lower(Str::random(16))]);

        if (!$isNew && (int)$client->user_id !== (int)$user->id) {
            $client->tokens()->update(['revoked_at' => date('Y-m-d H:i:s')]);
        }

        $client->fill([
            'name'               => $name,
            'user_id'            => $user->id,
            'client_secret_hash' => Hash::make($secret),
            'webhook_url'        => $webhook !== '' ? $webhook : null,
            'webhook_secret'     => $webhook !== '' ? $webhookSecret : null,
            'rate_limit_per_min' => $rate,
            'active'             => ($tenant['status'] ?? 'active') !== 'suspended',
        ]);

        if ($isNew || $client->isDirty('webhook_url')) {
            $client->last_event_id = (int)Event::max('id'); // only new alerts are sent
        }

        $client->save();

        if (!$isNew) {
            // the old secret stopped working: so do the tokens made with it
            $client->tokens()->update(['revoked_at' => date('Y-m-d H:i:s')]);
        }

        Log::info('ERP client provisioned by VMS', ['client_id' => $client->client_id, 'user_id' => $user->id, 'slug' => $slug, 'new' => $isNew]);

        $accountName = $user->client ? trim(($user->client->first_name ?? '') . ' ' . ($user->client->last_name ?? '')) : '';

        return response()->json(['data' => [
            'client_id'         => $client->client_id,
            'client_secret'     => $secret,
            'status'            => $client->active ? 'active' : 'disabled',
            'calls_per_minute'  => (int)$client->rate_limit_per_min,
            'allowed_endpoints' => null,
            'account'           => [
                'id'           => $user->id,
                'name'         => $accountName !== '' ? $accountName : ($user->email ?: $user->phone_number),
                'device_limit' => null,
                'devices'      => $user->devices()->count(),
            ],
            'webhook'           => $client->webhook_url ? 'set' : 'not set',
            'note'              => $webhookNote,
        ]], $isNew ? 201 : 200);
    }

    private function statusChanged(Request $request)
    {
        $clientId = (string)data_get($request->all(), 'api_client.client_id', '');
        $status   = (string)data_get($request->all(), 'api_client.status', '');

        $client = $clientId !== '' ? ErpClient::where('client_id', $clientId)->first() : null;

        if (!$client) {
            throw new ErpApiException('NOT_FOUND', 'API client not found.', 404);
        }

        $client->active = $status === 'active';
        $client->save();

        if (!$client->active) {
            $client->tokens()->update(['revoked_at' => date('Y-m-d H:i:s')]);
        }

        return response()->json(['data' => ['client_id' => $client->client_id, 'status' => $client->active ? 'active' : 'disabled']]);
    }

    private function findAccount(array $tenant): ?User
    {
        $base = function () {
            return User::query()->where('group_id', '!=', 1); // never an admin account
        };

        $hint = trim((string)($tenant['mototrack_account'] ?? ''));
        if ($hint !== '') {
            if (str_contains($hint, '@')) {
                if ($u = $base()->where('email', $hint)->first()) return $u;
            } else {
                if ($u = $base()->where('phone_number', $hint)->first()) return $u;
                if (ctype_digit($hint) && ($u = $base()->where('id', (int)$hint)->first())) return $u;
            }
        }

        $email = trim((string)($tenant['contact_email'] ?? ''));
        if ($email !== '' && ($u = $base()->where('email', $email)->first())) {
            return $u;
        }

        $phone = preg_replace('/[^0-9+]/', '', (string)($tenant['contact_phone'] ?? ''));
        if ($phone !== '') {
            $variants = array_unique(array_filter([
                $phone,
                ltrim($phone, '+'),
                preg_replace('/^\+?880/', '0', $phone),           // +8801... -> 01...
                preg_replace('/^0/', '880', $phone),               // 01... -> 8801...
                preg_replace('/^0/', '+880', $phone),              // 01... -> +8801...
            ]));
            if ($u = $base()->whereIn('phone_number', $variants)->first()) {
                return $u;
            }
        }

        return null;
    }

    private function verifySignature(Request $request): void
    {
        // read from .env (this server never caches config)
        $secret = (string)env('VMS_PROVISION_SECRET', '');

        if (strlen($secret) < 16) {
            throw new ErpApiException('NOT_CONFIGURED', 'VMS provisioning is not set up on this server (VMS_PROVISION_SECRET).', 503);
        }

        $timestamp = (string)$request->header('X-VMS-Timestamp', '');
        $signature = (string)$request->header('X-VMS-Signature', '');

        if (!ctype_digit($timestamp) || abs(time() - (int)$timestamp) > self::MAX_CLOCK_SKEW) {
            throw new ErpApiException('INVALID_SIGNATURE', 'Missing or expired X-VMS-Timestamp.', 401);
        }

        $expected = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $request->getContent(), $secret);

        if ($signature === '' || !hash_equals($expected, $signature)) {
            throw new ErpApiException('INVALID_SIGNATURE', 'Bad X-VMS-Signature.', 401);
        }
    }
}
