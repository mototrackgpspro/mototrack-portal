<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Tobuli\Entities\Device;
use Tobuli\Entities\DevicePlan;
use Tobuli\Entities\Order;
use Tobuli\Entities\Subscription;
use Validator;

class IpnController extends Controller
{
    /**
     * Mobile payment confirmation.
     *
     * Accepts one device (`device_id`) or several devices (`device_ids` array) paid with ONE
     * DGePay transaction. The transaction is verified with DGePay first; only if it succeeded
     * is the device plan (`plan_id`) activated on every listed device.
     *
     * MotoTrack: only for the older app versions (before 2.0.2) that started DGePay themselves
     * ("MOTO-APP-..." ids). App 2.0.2+, the web portal and payment links are confirmed by the server
     * itself (DgepayGateway). Safety rules:
     *  - a payment started on the server can never be confirmed here (it would renew twice)
     *  - one request per transaction at a time (double taps / retries cannot renew twice)
     *  - the paid amount must come from DGePay and cover the amount of the request
     *  - a transaction can be used only once, for the devices it was first used for
     */
    public function confirm(Request $request)
    {
        if ($this->user && $this->user->isSubAccount()) {
            return Response::json(['status' => 0, 'message' => 'Billing is managed by the main account.'], 403);
        }

        $input = $this->normalizeDeviceInput($request->all());

        $validator = Validator::make($input, [
            'device_id'      => 'required_without:device_ids|integer',
            'device_ids'     => 'required_without:device_id|array|min:1',
            'device_ids.*'   => 'integer|distinct',
            'plan_id'        => 'required|integer|exists:device_plans,id',
            'amount'         => 'required|numeric|min:0',
            'transaction_id' => 'required|string',
        ]);

        if ($validator->fails()) {
            // MotoTrack: an app payment that is refused here is NOT recorded although the customer has paid -
            // log what the app sent, so it can be fixed and recorded by hand
            \Log::warning('IpnController: request refused (422)', [
                'user_id'  => $this->user->id ?? null,
                'errors'   => $validator->errors()->toArray(),
                'input'    => $request->except(['user_api_hash', 'password']),
                // raw body without the login token (the app sends user_api_hash in the body)
                'content'  => mb_substr(preg_replace('/("?(?:user_api_hash|password)"?\s*[:=]\s*)("[^"]*"|[^&,}\s]*)/i', '$1"***"', (string) $request->getContent()), 0, 2000),
            ]);

            return Response::json(['status' => 0, 'errors' => $validator->errors()], 422);
        }

        $multiple = isset($input['device_ids']);

        $deviceIds = $multiple
            ? array_values(array_unique(array_map('intval', (array) $input['device_ids'])))
            : [(int) $input['device_id']];

        $plan = DevicePlan::find($request->input('plan_id'));

        if (!$plan) {
            return Response::json(['status' => 0, 'message' => 'Plan not found'], 404);
        }

        // devices must exist and belong to the logged-in user
        $devices = $this->user->accessibleDevices()
            ->whereIn('devices.id', $deviceIds)
            ->get()
            ->keyBy('id');

        $missing = array_values(array_diff($deviceIds, $devices->keys()->all()));

        if ($missing) {
            return Response::json([
                'status'  => 0,
                'message' => 'Device not found',
                'errors'  => ['device_ids' => $missing],
            ], 404);
        }

        // MotoTrack: the plan must be one this customer may buy - the SAME rule as the app's plan list
        // (GET /device-plans), the server checkout (AppPaymentsController) and the web "Pay for Devices" page.
        // Before, a plan the app offered was refused here when it was not linked to the vehicle's device type -
        // after the customer had already paid ("Plan is not available for these devices", payment not recorded).
        // Security: the plan must be ACTIVE and offered to this customer - a switched-off plan or another
        // customer's special plan can never be claimed.
        $offeredToUser = DevicePlan::active()->forUser($this->user)->where('device_plans.id', $plan->id)->exists();
        $notAllowed = $offeredToUser ? [] : $devices->keys()->map(function ($id) { return (int) $id; })->values()->all();
        if ($notAllowed) {
            \Log::warning('IpnController: plan not allowed for the devices', [
                'user_id' => $this->user->id, 'plan_id' => $plan->id, 'device_ids' => $notAllowed,
                'transaction_id' => $request->input('transaction_id'),
            ]);
        }

        if ($notAllowed) {
            return Response::json([
                'status'  => 0,
                'message' => 'Plan is not available for these devices',
                'errors'  => ['device_ids' => $notAllowed],
            ], 422);
        }

        // how many plan periods the payment covers:
        // amount / (plan price x number of devices), e.g. 1800 / (300 x 3) = 2 months
        $amount = (float) $request->input('amount');
        $periodPrice = (float) $plan->price * count($deviceIds);

        if ($periodPrice > 0) {
            $periods = (int) floor(round($amount / $periodPrice, 6));

            if ($periods < 1) {
                return Response::json([
                    'status'  => 0,
                    'message' => 'Amount is less than the plan price for the selected devices',
                    'errors'  => ['amount' => ['Minimum amount is ' . $periodPrice . ' (' . $plan->price . ' x ' . count($deviceIds) . ' devices)']],
                ], 422);
            }
        } else {
            $periods = 1;
        }

        $transactionId = trim((string) $request->input('transaction_id'));

        // MotoTrack: persist the authenticated customer's payment intent in shared Redis BEFORE calling DGePay,
        // so if DGePay is temporarily unreachable (503 / timeout / 502), payments:recover-app knows the exact
        // user_id, device_ids and plan_id across both web nodes and records it automatically on the next run.
        if ($transactionId !== '' && stripos($transactionId, 'MOTO-APP-') === 0) {
            try {
                \Cache::put('app_payment_intent:' . $transactionId, [
                    'user_id'    => (int) $this->user->id,
                    'device_ids' => $deviceIds,
                    'plan_id'    => (int) $plan->id,
                    'amount'     => $amount,
                    'time'       => date('Y-m-d H:i:s'),
                ], now()->addDays(14));
            } catch (\Throwable $e) {
                // non-blocking
            }
            \Log::info('IpnController: app confirm intent saved', [
                'transaction_id' => $transactionId,
                'user_id'        => (int) $this->user->id,
                'device_ids'     => $deviceIds,
                'plan_id'        => (int) $plan->id,
                'amount'         => $amount,
            ]);
        }

        if (strpos($transactionId, 'MOTO-APP-') !== 0 || $this->isServerPayment($transactionId)) {
            \Log::warning('IpnController: transaction refused (not an app-started payment)', [
                'transaction_id' => $transactionId,
                'user_id'        => $this->user->id,
            ]);

            return Response::json([
                'status'  => 0,
                'message' => 'This payment is confirmed automatically by the server. Please refresh the app in a minute.',
            ], 409);
        }

        // one request per transaction at a time
        $lock = \Cache::lock('ipn_txn_' . $transactionId, 120);

        if (!$lock->get()) {
            return Response::json([
                'status'  => 0,
                'message' => 'This payment is already being confirmed. Please wait a moment and refresh.',
            ], 409);
        }

        try {
            return $this->confirmTransaction($request, $transactionId, $plan, $devices, $deviceIds, $multiple, $amount, $periodPrice, $periods);
        } finally {
            $lock->release();
        }
    }

    /**
     * The part of confirm() that runs while the transaction is locked.
     */
    private function confirmTransaction(Request $request, $transactionId, $plan, $devices, array $deviceIds, $multiple, $amount, $periodPrice, $periods)
    {
        // devices already activated with this transaction (a transaction can be used only once)
        $paidDeviceIds = Order::where('entity_type', 'device')
            ->whereNotNull('paid_at')
            ->whereHas('subscription', function ($q) use ($transactionId) {
                $q->where('gateway_id', $transactionId);
            })
            ->pluck('entity_id')
            ->map(function ($id) { return (int) $id; })
            ->unique()
            ->values()
            ->all();

        if ($paidDeviceIds && array_diff($paidDeviceIds, $deviceIds)) {
            return Response::json([
                'status'  => 0,
                'message' => 'This transaction was already used for other devices',
            ], 409);
        }

        $pendingIds = array_values(array_diff($deviceIds, $paidDeviceIds));

        if (!$pendingIds) {
            return Response::json(['status' => 1, 'message' => 'Payment already recorded']);
        }

        $statusResult = $this->checkTransactionStatus($transactionId);

        if ($statusResult === null) {
            return Response::json(['status' => 0, 'message' => 'Failed to verify transaction with payment gateway'], 502);
        }

        $txnStatus = strtoupper($statusResult['status'] ?? '');

        if ($txnStatus !== 'TRANSACTION SUCCESS') {
            return Response::json(['status' => 0, 'message' => 'Transaction not completed. Status: ' . ($statusResult['status'] ?? 'unknown')]);
        }

        // the paid amount must come from DGePay (the app's amount is never trusted on its own)
        $paidAmount = $this->extractPaidAmount($statusResult['response'] ?? []);

        if ($paidAmount === null) {
            \Log::error('IpnController: DGePay did not report the paid amount - devices NOT renewed', [
                'transaction_id' => $transactionId,
                'request_amount' => $amount,
                'dgepay_keys'    => is_array($statusResult['response'] ?? null) ? array_keys($statusResult['response']) : null,
            ]);

            return Response::json([
                'status'  => 0,
                'message' => 'We could not verify the paid amount. Your payment is safe - please contact MotoTrack support with transaction ID ' . $transactionId . '.',
            ], 422);
        }

        if ($paidAmount + 0.01 < $amount) {
            \Log::warning('IpnController: paid amount lower than requested amount', [
                'transaction_id' => $transactionId,
                'paid_amount'    => $paidAmount,
                'request_amount' => $amount,
            ]);

            return Response::json([
                'status'  => 0,
                'message' => 'Paid amount (' . $paidAmount . ') is lower than the requested amount (' . $amount . ')',
            ], 422);
        }

        // Security: one DGePay payment can never renew more than it paid for. What this transaction already
        // recorded + what this request would record must fit in the amount DGePay received (stops re-using a paid
        // transaction id to renew extra vehicles with a cheaper plan).
        $alreadyRecorded = (float) Order::where('entity_type', 'device')
            ->whereNotNull('paid_at')
            ->whereHas('subscription', function ($q) use ($transactionId) {
                $q->where('gateway_id', $transactionId);
            })
            ->sum('price');
        $wouldRecord = $multiple
            ? round($amount / count($deviceIds), 2) * count($pendingIds)
            : (float) $amount;

        if ($alreadyRecorded + $wouldRecord > $paidAmount + 0.01) {
            \Log::warning('IpnController: payment already used up - refused', [
                'transaction_id'   => $transactionId,
                'user_id'          => $this->user->id,
                'paid_amount'      => $paidAmount,
                'already_recorded' => $alreadyRecorded,
                'would_record'     => $wouldRecord,
                'device_ids'       => $pendingIds,
            ]);

            return Response::json([
                'status'  => 0,
                'message' => 'This payment was already used for other vehicles',
            ], 409);
        }

        $unusedAmount = round($amount - $periodPrice * $periods, 2);

        // amount is split equally between the paid devices
        $pricePerDevice = round($amount / count($deviceIds), 2);

        $results = [];
        $failed = [];
        $firstSubscription = null;

        foreach ($pendingIds as $deviceId) {
            $device = $devices->get($deviceId);
            $order = null;

            try {
                // all or nothing per device: a failed renewal leaves no paid order behind
                \DB::beginTransaction();

                $order = Order::create([
                    'user_id'     => $this->user->id,
                    'plan_id'     => $plan->id,
                    'plan_type'   => 'device_plan',
                    'price'       => $multiple ? $pricePerDevice : $request->input('amount'),
                    'entity_id'   => $device->id,
                    'entity_type' => 'device',
                    'paid_at'     => Carbon::now()->format('Y-m-d H:i:s'),
                ]);

                $subscription = Subscription::create([
                    'user_id'    => $this->user->id,
                    'gateway'    => 'mobile_ipn',
                    'gateway_id' => $transactionId,
                    'order_id'   => $order->id,
                ]);

                $subscription->activateEntity();

                // extra periods paid for: extend from the new expiration date, one period at a time
                for ($i = 1; $i < $periods; $i++) {
                    $subscription->setExpirationDate(
                        $plan->calculateExpirationDate(Carbon::parse($subscription->expiration_date))
                    );
                }

                $device->update(['active' => true]);

                \DB::commit();

                $subscription->refresh();
                $device->refresh();

                $firstSubscription = $firstSubscription ?: $subscription;

                $results[] = [
                    'order_id'          => $order->id,
                    'device_id'         => $device->id,
                    'device_name'       => $device->name,
                    'amount'            => $order->price,
                    'expiration_date'   => $subscription->expiration_date,
                    'device_expiration' => $device->expiration_date,
                ];
            } catch (\Exception $e) {
                \DB::rollBack();

                \Log::error('IpnController: activateEntity failed', [
                    'error'          => $e->getMessage(),
                    'transaction_id' => $transactionId,
                    'order_id'       => $order->id ?? null,
                    'device_id'      => $device->id,
                ]);

                $failed[] = ['device_id' => $device->id, 'message' => $e->getMessage()];
            }
        }

        // MotoTrack: ONE payment SMS for the whole payment - the total amount of every vehicle renewed with this
        // transaction, never one SMS (or one vehicle's share) per vehicle
        if ($firstSubscription) {
            $this->sendPaymentSms($firstSubscription, $transactionId, count($results));
        }

        // single device request: keep the original response format
        if (!$multiple) {
            if ($failed) {
                return Response::json(['status' => 0, 'message' => 'Payment verified but activation failed: ' . $failed[0]['message']], 500);
            }

            $result = $results[0];

            return Response::json([
                'status'  => 1,
                'message' => 'Payment confirmed and plan activated successfully',
                'data'    => [
                    'order_id'          => $result['order_id'],
                    'device_id'         => $result['device_id'],
                    'plan_name'         => $plan->title,
                    'amount'            => $result['amount'],
                    'periods'           => $periods,
                    'expiration_date'   => $result['expiration_date'],
                    'device_expiration' => $result['device_expiration'],
                ],
            ]);
        }

        if (!$results) {
            return Response::json([
                'status'  => 0,
                'message' => 'Payment verified but activation failed',
                'failed'  => $failed,
            ], 500);
        }

        return Response::json([
            'status'  => 1,
            'message' => $failed
                ? 'Payment confirmed, but some devices could not be activated'
                : 'Payment confirmed and plan activated successfully',
            'data'    => [
                'transaction_id'    => $transactionId,
                'plan_name'         => $plan->title,
                'amount'            => $amount,
                'periods'           => $periods,
                'duration'          => $periods . ' x ' . $plan->duration_value . ' ' . $plan->duration_type,
                'unused_amount'     => $unusedAmount,
                'devices'           => $results,
                'already_activated' => $paidDeviceIds,
                'failed'            => $failed,
            ],
        ]);
    }

    /**
     * Mobile apps often send several devices through form-data as a single text value,
     * e.g. device_id = "[2, 3]" or "2,3". Convert such values into a `device_ids` array
     * so they pass validation; a plain single id ("5") is left as `device_id`.
     */
    private function normalizeDeviceInput(array $input)
    {
        foreach (['device_ids', 'device_id'] as $key) {
            if (!array_key_exists($key, $input)) {
                continue;
            }

            $list = $this->parseIdList($input[$key]);

            if ($list === null) {
                continue;
            }

            if ($key === 'device_id') {
                unset($input['device_id']);

                if (!isset($input['device_ids'])) {
                    $input['device_ids'] = $list;
                }
            } else {
                $input['device_ids'] = $list;
            }
        }

        return $input;
    }

    /**
     * Returns an array of ids for array / JSON array / comma-separated values, null otherwise.
     */
    private function parseIdList($value)
    {
        if (is_array($value)) {
            return $this->cleanIds($value);
        }

        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);

        if ($value !== '' && ($value[0] === '[' || strpos($value, ',') !== false)) {
            return $this->cleanIds([$value]);
        }

        return null;
    }

    /**
     * Flattens the ids into one list: splits "2,3" / "[2, 3]" strings, strips spaces, quotes
     * and brackets, and drops empty items (e.g. an empty form-data row). Anything still not
     * numeric is kept, so validation reports it.
     */
    private function cleanIds(array $values)
    {
        $ids = [];

        array_walk_recursive($values, function ($item) use (&$ids) {
            if ($item === null || is_bool($item)) {
                return;
            }

            foreach (explode(',', (string) $item) as $part) {
                $part = trim($part, " \t\n\r\0\x0B[]\"'");

                if ($part !== '') {
                    $ids[] = $part;
                }
            }
        });

        return $ids;
    }

    /**
     * True when the transaction belongs to a payment started on the server (web portal, payment link,
     * app 2.0.2+). Those are renewed by DgepayGateway and must never be confirmed here as well.
     */
    private function isServerPayment($transactionId)
    {
        $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $transactionId) . '-D%';

        return Subscription::where('gateway', 'dgepay')
            ->where(function ($q) use ($transactionId, $like) {
                $q->where('gateway_id', $transactionId)->orWhere('gateway_id', 'like', $like);
            })
            ->exists();
    }

    /**
     * Paid amount from the DGePay status response, or null if the response doesn't contain it.
     */
    private function extractPaidAmount($data)
    {
        if (!is_array($data))
            return null;

        foreach (['amount', 'paid_amount', 'transaction_amount', 'total_amount', 'txn_amount', 'payable_amount'] as $key) {
            if (isset($data[$key]) && is_numeric($data[$key]))
                return (float) $data[$key];
        }

        return null;
    }

    private function checkTransactionStatus($unique_txn_id)
    {
        $config = config('dgepay');

        if (empty($config['client_id']) || empty($config['secret_key']) || empty($config['api_key'])) {
            \Log::error('IpnController: DGePay config incomplete');
            return null;
        }

        $token = $this->authenticate($config);

        if (!$token) {
            \Log::error('IpnController: DGePay authentication failed');
            return null;
        }

        $payload = ["unique_txn_id" => $unique_txn_id];

        $jsonStatus = json_encode($payload, JSON_UNESCAPED_SLASHES);

        $checksumString = $this->buildChecksumString($payload);
        $signature = $this->generateSignature($config['api_key'], $checksumString);
        $encryptedBody = $this->encryptPayload($config['secret_key'], $jsonStatus);

        $base_url = rtrim($config['base_url'], '/');
        $url = $base_url . "/payment_gateway/check_transaction_status";

        $headers = [
            "Authorization: Bearer " . $token,
            "Signature: " . $signature,
            "Content-Type: text/plain",
        ];

        $result = $this->httpPost($url, $headers, $encryptedBody);

        // MotoTrack: if DGePay invalidated the cached token (HTTP 401), refresh once and retry
        if ($result['status'] === 401) {
            $token = $this->authenticate($config, true);
            if ($token) {
                $headers[0] = "Authorization: Bearer " . $token;
                $result = $this->httpPost($url, $headers, $encryptedBody);
            }
        }

        \Log::info('IpnController: DGePay status check response', [
            'http_code' => $result['status'],
            'response'  => $result['body'],
            'curl_err'  => $result['curl_err'],
        ]);

        if ($result['status'] < 200 || $result['status'] >= 300) {
            \Log::error('IpnController: DGePay status check failed', [
                'http_code' => $result['status'],
                'response'  => $result['body'],
            ]);
            return null;
        }

        $response = json_decode($result['body'], true);

        if (!$response) {
            \Log::error('IpnController: DGePay status check invalid JSON', [
                'response' => $result['body'],
            ]);
            return null;
        }

        $data = $response['data'] ?? $response;

        $status = $data['message'] ?? $data['status'] ?? $data['transaction_status'] ?? null;

        \Log::info('IpnController: Status extraction', [
            'extracted_status' => $status,
            'response_keys'    => array_keys($response),
            'data_keys'        => is_array($data) ? array_keys($data) : 'not_array',
            'raw_data'         => $data,
        ]);

        return [
            'status'   => $status,
            'response' => $data,
        ];
    }

    private function authenticate($config, bool $forceRefresh = false)
    {
        $base_url = rtrim($config['base_url'], '/') . "/payment_gateway/authenticate";
        $cacheKey = 'dgepay_jwt_token_' . md5($base_url . '|' . ($config['client_id'] ?? '') . '|' . gethostname());

        if (!$forceRefresh) {
            try {
                $cached = \Cache::get($cacheKey);
                if (is_string($cached) && $cached !== '') {
                    return $cached;
                }
            } catch (\Throwable $e) {
                // fall through
            }
        } else {
            try {
                \Cache::forget($cacheKey);
            } catch (\Throwable $e) {
                // ignore
            }
        }

        $basicAuth = base64_encode($config['client_id'] . ':' . $config['secret_key']);

        $ch = curl_init($base_url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_USERAGENT      => 'MotoTrackPortal/1.0',
            CURLOPT_HTTPHEADER     => [
                'Authorization: Basic ' . $basicAuth,
                'Content-Type: application/json',
                'Accept: application/json',
            ],
        ]);

        $auth_res = curl_exec($ch);

        if ($auth_res === false) {
            \Log::error('IpnController: DGePay auth curl failed', ['error' => curl_error($ch)]);
            curl_close($ch);
            return null;
        }

        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($http_code < 200 || $http_code >= 300) {
            return null;
        }

        $data = json_decode($auth_res, true);

        $token = $data['token']
            ?? $data['access_token']
            ?? $data['data']['access_token']
            ?? $data['data']['token']
            ?? null;

        if (is_string($token) && $token !== '') {
            try {
                \Cache::put($cacheKey, $token, now()->addMinutes(10));
            } catch (\Throwable $e) {
                // non-blocking
            }
        }

        return $token;
    }

    private function buildChecksumString($payload)
    {
        $parts = [];

        $build = function ($obj) use (&$parts, &$build) {
            if (!is_array($obj)) {
                return;
            }

            $keys = array_keys($obj);
            sort($keys, SORT_STRING);

            foreach ($keys as $key) {
                $value = $obj[$key];
                $parts[] = $key;

                if (is_null($value)) {
                    $parts[] = "null";
                } elseif (is_array($value) && array_keys($value) !== range(0, count($value) - 1)) {
                    $build($value);
                } else {
                    if ($key === 'amount') {
                        $stringValue = is_numeric($value) && intval($value) == $value
                            ? $value . ".0"
                            : (string) $value;
                    } else {
                        $stringValue = (string) $value;
                    }

                    $stringValue = preg_replace('/\s+/', '', $stringValue);
                    $stringValue = str_replace(':', '', $stringValue);

                    $parts[] = $stringValue;
                }
            }
        };

        $build($payload);

        return implode('', $parts);
    }

    private function generateSignature($api_key, $checksumString)
    {
        $raw = hash_hmac('sha256', $checksumString, $api_key, true);
        return base64_encode($raw);
    }

    private function encryptPayload($secret_key, $jsonBody)
    {
        $key16 = substr($secret_key, 0, 16);
        $encrypted = openssl_encrypt($jsonBody, 'AES-128-ECB', $key16, OPENSSL_RAW_DATA);
        return base64_encode($encrypted);
    }

    private function httpPost($url, $headers = [], $body = null)
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);

        if (!empty($headers)) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }

        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

        $responseBody = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        return [
            'status'   => $httpCode,
            'body'     => $responseBody,
            'curl_err' => $curlError,
        ];
    }

    private function sendPaymentSms($subscription, $txnId, int $renewedNow = 1)
    {
        // only one payment SMS per transaction, also when the request is repeated (retry / payments:record-app)
        if (!\Cache::add('payment_sms_sent_' . $txnId, 1, now()->addDays(7))) {
            return;
        }

        try {
            // MotoTrack: notifications only to the device's customers - never to admin / manager accounts
            $entity         = optional($subscription->order)->entity;
            $recipients     = \Tobuli\Helpers\SMS\CustomerSmsRecipients::forDevice($entity);
            $pushRecipients = \Tobuli\Helpers\SMS\CustomerSmsRecipients::customersForDevice($entity);

            if ($recipients->isEmpty()) {
                $recipients = \Tobuli\Helpers\SMS\CustomerSmsRecipients::filter([$subscription->user]);
            }

            if ($pushRecipients->isEmpty() && \Tobuli\Helpers\SMS\CustomerSmsRecipients::isCustomer($subscription->user)) {
                $pushRecipients = collect([$subscription->user]);
            }

            if ($recipients->isEmpty() && $pushRecipients->isEmpty()) {
                return;
            }

            // total of the whole payment: every paid order of this transaction (all vehicles), not one vehicle's share
            $paidOrders = Order::where('entity_type', 'device')
                ->whereNotNull('paid_at')
                ->whereHas('subscription', function ($q) use ($txnId) {
                    $q->where('gateway_id', $txnId);
                })
                ->get(['id', 'price', 'entity_id']);

            $amount   = round((float) $paidOrders->sum('price'), 2);
            $vehicles = max($renewedNow, $paidOrders->pluck('entity_id')->unique()->count());

            if ($amount <= 0) {
                $amount = (float) optional($subscription->order)->price;
            }

            $amountText = rtrim(rtrim(number_format($amount, 2, '.', ''), '0'), '.');

            $body = "Payment successful!\n"
                . "Amount: {$amountText}\n"
                . ($vehicles > 1 ? "Vehicles renewed: {$vehicles}\n" : '')
                . "Transaction ID: {$txnId}\n"
                . "Thank you for your payment.";

            foreach ($pushRecipients as $user) {
                try {
                    if (\Cache::add('payment_push_sent_' . $txnId . '_' . $user->id, 1, now()->addDays(7))) {
                        app(\Tobuli\Services\FcmService::class)->send($user, 'Payment Confirmed', $body, [
                            'type'           => 'bill_payment',
                            'transaction_id' => (string) $txnId,
                        ]);
                    }
                } catch (\Throwable $e) {
                    \Log::warning('IpnController: payment push failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
                }
            }

            foreach ($recipients as $user) {
                if (!$user->canSendSMS()) {
                    $smsConfig = settings('sms_gateway');
                    if (!$smsConfig || !$smsConfig['enabled'] || !$smsConfig['use_as_system_gateway']) {
                        continue;
                    }
                }

                sendSMS($user->phone_number, $body, $user);
            }
        } catch (\Exception $e) {
            \Log::error('IpnController: SMS send failed', [
                'error' => $e->getMessage(),
                'subscription_id' => $subscription->id ?? null,
            ]);
        }
    }
}
