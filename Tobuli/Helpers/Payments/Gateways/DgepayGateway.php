<?php

namespace Tobuli\Helpers\Payments\Gateways;

use App\Exceptions\PaymentsConfigurationException;
use App\Exceptions\PaymentsIssueException;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Tobuli\Entities\Order;
use Tobuli\Entities\Subscription;

class DgepayGateway extends PaymentGateway implements PaymentGatewayInterface
{
    private $config;

    public function __construct()
    {
        $this->config = config('dgepay');

        parent::__construct();
    }

    public function pay($user, Order $order)
    {
        return $this->checkout($order);
    }

    public function payCallback(Request $request)
    {
        return $this->handleCallback($request);
    }

    public function subscribe($user, Order $order)
    {
        return $this->checkout($order);
    }

    public function subscribeCallback(Request $request)
    {
        return $this->handleCallback($request);
    }

    public function webhook(Request $request)
    {
        return $this->handleCallback($request);
    }

    public function checkout(Order $order)
    {
        $unique_txn_id = "MOTO-" . $order->id . "-" . uniqid();

        $this->storeSubscription($order->user, $order, $unique_txn_id);

        $payload = [
            "amount"          => (float) $order->getPrice(),
            "customer_token"  => null,
            "note"            => $order->plan->title ?? "Payment",
            "payee_information" => [
                "dial_code"    => "+880",
                "phone_number" => "",
            ],
            "payment_method"  => null,
            "redirect_url"    => route('payments.pay_callback', ['gateway' => 'dgepay']),
            "unique_txn_id"   => $unique_txn_id,
            "meta_data"       => [
                "custom_field_1" => (string) $order->id,
                "custom_field_2" => $order->plan_type,
                "custom_field_3" => (string) $order->entity_id,
            ],
        ];

        $token = $this->authenticate();

        if (!$token) {
            $this->handleException(new Exception('DGePay authentication failed. Check client_id/secret_key in .env'));
        }

        $jsonBody = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $checksumString = $this->buildChecksumString($payload);
        $signature = $this->generateSignature($checksumString);
        $encryptedBody = $this->encryptPayload($jsonBody);

        $url = rtrim($this->config['base_url'], '/') . "/payment_gateway/initiate_payment";
        $headers = [
            "Authorization: Bearer " . $token,
            "Signature: " . $signature,
            "Content-Type: text/plain",
        ];

        $resp = $this->httpPost($url, $headers, $encryptedBody);

        \Log::info('DgepayGateway: initiate_payment response', [
            'status' => $resp['status'],
            'body'   => $resp['body'],
            'curl'   => $resp['curl_err'],
        ]);

        if ($resp['status'] < 200 || $resp['status'] >= 300) {
            $this->handleException(new Exception('DGePay initiate payment failed: ' . $resp['body']));
        }

        $respData = json_decode($resp['body'], true);
        $paymentUrl = $respData['redirect_url']
            ?? $respData['payment_url']
            ?? $respData['data']['webview_url']
            ?? $respData['data']['redirect_url']
            ?? null;

        if (!$paymentUrl) {
            $this->handleException(new Exception('DGePay did not return payment URL. Response: ' . $resp['body']));
        }

        return Redirect::away($paymentUrl);
    }

    public function isConfigCorrect(Request $request)
    {
        $config = $request->only(['client_id', 'api_key', 'secret_key', 'base_url']);
        $token = $this->authenticateWith($config);

        if (!$token) {
            throw new PaymentsConfigurationException('DGePay authentication failed. Check credentials.');
        }

        return true;
    }

    public function isSubscriptionActive($subscription)
    {
        return $subscription->active && $subscription->expiration_date && date('Y-m-d') <= $subscription->expiration_date;
    }

    public function cancelSubscription($subscription)
    {
        return true;
    }

    private function handleCallback(Request $request)
    {
        $encryptedData = $request->input('data');

        if (empty($encryptedData)) {
            return Redirect::route('payments.cancel')->with('message', trans('front.payment_canceled'));
        }

        $decrypted = $this->decryptPayload($encryptedData);

        if (!$decrypted) {
            $this->handleException(new Exception('DGePay callback decryption failed'));
        }

        $callbackData = json_decode($decrypted, true);

        if (!$callbackData) {
            $this->handleException(new Exception('DGePay callback data is not valid JSON'));
        }

        $unique_txn_id = $callbackData['unique_txn_id'] ?? null;
        $status = $callbackData['status'] ?? null;

        if (!$unique_txn_id) {
            $this->handleException(new Exception('DGePay callback missing unique_txn_id'));
        }

        $subscription = Subscription::where('gateway_id', $unique_txn_id)->first();

        if (!$subscription || !$subscription->order) {
            $this->handleException(new Exception('DGePay subscription not found'));
        }

        if ($subscription->order->isPaid()) {
            return Redirect::route('payments.success');
        }

        if (strtolower($status) !== 'success' && strtolower($status) !== 'completed') {
            return Redirect::route('payments.cancel')->with('message', trans('front.payment_canceled'));
        }

        $this->activateSubscription($unique_txn_id);

        $this->sendPaymentSms($subscription);

        return Redirect::route('payments.success');
    }

    private function authenticate()
    {
        return $this->authenticateWith($this->config);
    }

    private function authenticateWith($config)
    {
        $base_url = rtrim($config['base_url'], '/') . "/payment_gateway/authenticate";

        $client_id  = $config['client_id'];
        $secret_key = $config['secret_key'];
        $api_key    = $config['api_key'];

        $basicAuth = base64_encode($client_id . ':' . $secret_key);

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
            \Log::error('DgepayGateway: auth curl failed', [
                'error' => curl_error($ch),
                'errno' => curl_errno($ch),
            ]);
            curl_close($ch);
            return null;
        }

        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        curl_close($ch);

        \Log::info('DgepayGateway: authenticate response', [
            'http_code' => $http_code,
            'response'  => $auth_res,
        ]);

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

    private function generateSignature($checksumString)
    {
        $raw = hash_hmac('sha256', $checksumString, $this->config['api_key'], true);

        return base64_encode($raw);
    }

    private function encryptPayload($jsonBody)
    {
        $key16 = substr($this->config['secret_key'], 0, 16);
        $encrypted = openssl_encrypt($jsonBody, 'AES-128-ECB', $key16, OPENSSL_RAW_DATA);

        return base64_encode($encrypted);
    }

    private function decryptPayload($encryptedBase64)
    {
        if (empty($this->config['secret_key']) || empty($encryptedBase64)) {
            return false;
        }

        $key16 = substr($this->config['secret_key'], 0, 16);
        $encryptedData = trim($encryptedBase64);
        $encryptedData = str_replace(' ', '+', $encryptedData);
        $encryptedData = preg_replace('/\s+/', '', $encryptedData);

        $padding = strlen($encryptedData) % 4;
        if ($padding > 0) {
            $encryptedData .= str_repeat('=', 4 - $padding);
        }

        $encrypted = base64_decode($encryptedData, true);

        if ($encrypted === false) {
            return false;
        }

        return openssl_decrypt($encrypted, 'AES-128-ECB', $key16, OPENSSL_RAW_DATA);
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

    private function sendPaymentSms($subscription)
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
            $amount = $order->getPrice();
            $txnId = $subscription->gateway_id;

            $body = "Payment successful!\n"
                . "Plan: {$planName}\n"
                . "Amount: {$amount}\n"
                . "Transaction ID: {$txnId}\n"
                . "Thank you for your payment.";

            sendSMS($user->phone_number, $body, $user);
        } catch (Exception $e) {
            \Log::error('DgepayGateway: SMS send failed', [
                'error' => $e->getMessage(),
                'subscription_id' => $subscription->id ?? null,
            ]);
        }
    }
}
