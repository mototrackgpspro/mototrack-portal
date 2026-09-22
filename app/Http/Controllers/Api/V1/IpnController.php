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
    public function confirm(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'device_id'      => 'required|integer|exists:devices,id',
            'plan_id'        => 'required|integer|exists:device_plans,id',
            'amount'         => 'required|numeric|min:0',
            'transaction_id' => 'required|string',
        ]);

        if ($validator->fails()) {
            return Response::json(['status' => 0, 'errors' => $validator->errors()], 422);
        }

        $device = Device::find($request->input('device_id'));
        $plan = DevicePlan::find($request->input('plan_id'));

        if (!$device) {
            return Response::json(['status' => 0, 'message' => 'Device not found'], 404);
        }

        if (!$plan) {
            return Response::json(['status' => 0, 'message' => 'Plan not found'], 404);
        }

        $existingOrder = Order::where('entity_type', 'device')
            ->where('entity_id', $device->id)
            ->whereNotNull('paid_at')
            ->whereHas('subscription', function ($q) use ($request) {
                $q->where('gateway_id', $request->input('transaction_id'));
            })
            ->first();

        if ($existingOrder) {
            return Response::json(['status' => 1, 'message' => 'Payment already recorded']);
        }

        $transactionId = $request->input('transaction_id');

        $statusResult = $this->checkTransactionStatus($transactionId);

        if ($statusResult === null) {
            return Response::json(['status' => 0, 'message' => 'Failed to verify transaction with payment gateway'], 502);
        }

        $txnStatus = strtoupper($statusResult['status'] ?? '');

        if ($txnStatus !== 'TRANSACTION SUCCESS') {
            return Response::json(['status' => 0, 'message' => 'Transaction not completed. Status: ' . ($statusResult['status'] ?? 'unknown')]);
        }

        $order = Order::create([
            'user_id'     => $this->user->id,
            'plan_id'     => $plan->id,
            'plan_type'   => 'device_plan',
            'price'       => $request->input('amount'),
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

        try {
            $subscription->activateEntity();
            $device->update(['active' => true]);
        } catch (\Exception $e) {
            \Log::error('IpnController: activateEntity failed', [
                'error'           => $e->getMessage(),
                'subscription_id' => $subscription->id,
                'order_id'        => $order->id,
                'device_id'       => $device->id,
            ]);
            return Response::json(['status' => 0, 'message' => 'Payment verified but activation failed: ' . $e->getMessage()], 500);
        }

        $subscription->refresh();
        $device->refresh();

        $this->sendPaymentSms($subscription, $transactionId);

        return Response::json([
            'status'  => 1,
            'message' => 'Payment confirmed and plan activated successfully',
            'data'    => [
                'order_id'        => $order->id,
                'device_id'       => $device->id,
                'plan_name'       => $plan->title,
                'amount'          => $order->price,
                'expiration_date' => $subscription->expiration_date,
                'device_expiration' => $device->expiration_date,
            ],
        ]);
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

    private function authenticate($config)
    {
        $base_url = rtrim($config['base_url'], '/') . "/payment_gateway/authenticate";

        $basicAuth = base64_encode($config['client_id'] . ':' . $config['secret_key']);

        $ch = curl_init($base_url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_CONNECTTIMEOUT => 5,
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

        return $data['token']
            ?? $data['access_token']
            ?? $data['data']['access_token']
            ?? $data['data']['token']
            ?? null;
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

    private function sendPaymentSms($subscription, $txnId)
    {
        try {
            $user = $subscription->user;

            if (!$user || empty($user->phone_number)) {
                return;
            }

            if (!$user->canSendSMS()) {
                $smsConfig = settings('sms_gateway');
                if (!$smsConfig || !$smsConfig['enabled'] || !$smsConfig['use_as_system_gateway']) {
                    return;
                }
            }

            $order = $subscription->order;
            $plan = $order->plan;
            $planName = $plan ? $plan->title : 'Plan';
            $amount = $order->price;

            $body = "Payment successful!\n"
                . "Amount: {$amount}\n"
                . "Transaction ID: {$txnId}\n"
                . "Thank you for your payment.";

            sendSMS($user->phone_number, $body, $user);
        } catch (\Exception $e) {
            \Log::error('IpnController: SMS send failed', [
                'error' => $e->getMessage(),
                'subscription_id' => $subscription->id ?? null,
            ]);
        }
    }
}
