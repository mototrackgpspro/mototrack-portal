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

    /**
     * IPN: DGePay POSTs the result server-side (works even if the customer closes the browser).
     * The payment is always verified with check_transaction_status before activating.
     */
    public function webhook(Request $request)
    {
        try {
            $data = null;

            if ($request->filled('data')) {
                $decrypted = $this->decryptPayload($request->input('data'));
                $data = $decrypted ? json_decode($decrypted, true) : null;
            }

            if (!$data) {
                $data = $request->json()->all() ?: $request->all();
            }

            $txn = $data['unique_txn_id'] ?? null;

            \Log::info('DgepayGateway: IPN received', ['unique_txn_id' => $txn, 'status' => $data['status'] ?? null]);

            if (!$txn) {
                return response()->json(['status' => 0, 'message' => 'missing unique_txn_id'], 422);
            }

            $subscription = Subscription::where('gateway', 'dgepay')->where('gateway_id', $txn)->first();

            if (!$subscription || !$subscription->order) {
                return response()->json(['status' => 0, 'message' => 'not found'], 404);
            }

            $this->reconcile($subscription);

            return response()->json(['status' => 1]);
        } catch (Exception $e) {
            \Log::error('DgepayGateway: IPN failed', ['error' => $e->getMessage()]);

            return response()->json(['status' => 0], 500);
        }
    }

    /**
     * Checks a pending DGePay payment with check_transaction_status and activates it if paid.
     * Used by the IPN and by `php artisan dgepay:reconcile`. Returns true when the order is paid.
     */
    public function reconcile(Subscription $subscription): bool
    {
        $txn = $subscription->gateway_id;

        if ($subscription->order->isPaid()) {
            $this->activateLinkedSubscriptions($txn);
            return true;
        }

        if (!$this->isPaidAtDgepay($subscription)) {
            return false;
        }

        $this->processPaid($subscription, $txn);

        return true;
    }

    /**
     * True only when DGePay itself (check_transaction_status, server to server) says the payment succeeded and,
     * when DGePay reports the paid amount, that amount covers every order of the payment.
     * What the browser redirect or the IPN body says is never trusted on its own.
     *
     * @param bool|null $checked set to false when DGePay could not be asked (try again later)
     */
    private function isPaidAtDgepay(Subscription $subscription, &$checked = null): bool
    {
        $txn = $subscription->gateway_id;
        $remote = $this->checkTransaction($txn);
        $checked = $remote !== null;

        if ($remote === null || !$this->isSuccessStatus($remote['status'])) {
            return false;
        }

        $expected = $this->expectedAmount($txn);

        if ($remote['amount'] !== null && $expected > 0 && $remote['amount'] + 0.01 < $expected) {
            \Log::error('DgepayGateway: paid amount is lower than the order total - devices NOT renewed', [
                'unique_txn_id' => $txn,
                'paid_amount'   => $remote['amount'],
                'order_total'   => $expected,
            ]);

            return false;
        }

        return true;
    }

    /** Total of all orders of one payment (main + linked devices), as created at checkout. */
    private function expectedAmount($txn): float
    {
        $total = 0;

        foreach ($this->paymentSubscriptions($txn) as $s) {
            if ($s->order) {
                $total += $this->orderAmount($s->order);
            }
        }

        return round($total, 2);
    }

    /** Paid amount in DGePay's status answer, or null when it is not there. */
    private function paidAmount(array $info)
    {
        foreach (['amount', 'paid_amount', 'transaction_amount', 'total_amount', 'txn_amount', 'payable_amount'] as $key) {
            if (isset($info[$key]) && is_numeric($info[$key])) {
                return (float) $info[$key];
            }
        }

        return null;
    }

    /**
     * Subscription referenced by a DGePay browser redirect (?data=...), or null if missing / invalid.
     */
    public function subscriptionFromCallback(Request $request)
    {
        $encrypted = $request->input('data');
        $decrypted = $encrypted ? $this->decryptPayload($encrypted) : false;
        $data = $decrypted ? json_decode($decrypted, true) : null;
        $txn = $data['unique_txn_id'] ?? null;

        \Log::info('DgepayGateway: payment link return', ['unique_txn_id' => $txn, 'status' => $data['status'] ?? null]);

        if (!$txn) {
            return null;
        }

        $subscription = Subscription::where('gateway', 'dgepay')->where('gateway_id', $txn)->with('order')->first();

        return ($subscription && $subscription->order) ? $subscription : null;
    }

    /**
     * DGePay status: 1 Pending, 2 Approved, 3 Success, 4 Failed, 5 Rejected, 6 Refunded.
     * Older/other responses may send text ("success", "TRANSACTION SUCCESS", ...).
     */
    private function isSuccessStatus($status): bool
    {
        if (is_numeric($status)) {
            return in_array((int) $status, [2, 3], true);
        }

        $status = strtolower(trim((string) $status));

        return in_array($status, ['success', 'successful', 'completed', 'approved', 'paid', 'transaction success'], true);
    }

    /**
     * Asks DGePay for the real status of a transaction.
     * Returns ['status' => code, 'amount' => paid amount or null], or null if it could not be checked.
     */
    private function checkTransaction($txn)
    {
        try {
            $token = $this->authenticate();

            if (!$token) {
                return null;
            }

            $payload = ['unique_txn_id' => $txn];
            $signature = $this->generateSignature($this->buildChecksumString($payload));
            $body = $this->encryptPayload(json_encode($payload, JSON_UNESCAPED_SLASHES));

            $resp = $this->httpPost(rtrim($this->config['base_url'], '/') . '/payment_gateway/check_transaction_status', [
                'Authorization: Bearer ' . $token,
                'Signature: ' . $signature,
                'Content-Type: text/plain',
            ], $body);

            // MotoTrack: if DGePay invalidated the cached token (HTTP 401), refresh once and retry
            if ($resp['status'] === 401) {
                $token = $this->authenticate(true);
                if ($token) {
                    $resp = $this->httpPost(rtrim($this->config['base_url'], '/') . '/payment_gateway/check_transaction_status', [
                        'Authorization: Bearer ' . $token,
                        'Signature: ' . $signature,
                        'Content-Type: text/plain',
                    ], $body);
                }
            }

            \Log::info('DgepayGateway: check_transaction_status', [
                'unique_txn_id' => $txn,
                'http'          => $resp['status'],
                'body'          => $resp['body'],
            ]);

            if ($resp['status'] < 200 || $resp['status'] >= 300) {
                return null;
            }

            $data = json_decode($resp['body'], true);

            if (!is_array($data)) {
                $decrypted = $this->decryptPayload($resp['body']);
                $data = $decrypted ? json_decode($decrypted, true) : null;
            }

            if (!is_array($data)) {
                return null;
            }

            $info = (isset($data['data']) && is_array($data['data'])) ? $data['data'] : [];
            $status = $info['status_code'] ?? $info['status'] ?? $info['message'] ?? null;

            if ($status === null) {
                return null;
            }

            // metadata = what was sent when the payment started (the app puts the customer / plan / vehicles there)
            return ['status' => $status, 'amount' => $this->paidAmount($info), 'metadata' => (isset($info['metadata']) && is_array($info['metadata'])) ? $info['metadata'] : []];
        } catch (Exception $e) {
            \Log::error('DgepayGateway: status check failed', ['unique_txn_id' => $txn, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Activates the paid device(s), extends extra periods, logs and sends the SMS. Runs once per payment.
     */
    private function processPaid($subscription, $unique_txn_id)
    {
        $lock = \Cache::lock('dgepay_txn_' . $unique_txn_id, 120);

        if (!$lock->get()) {
            return; // another request (callback / IPN / status check / reconcile) is processing it
        }

        try {
            $subscription = $subscription->fresh();

            // each order is renewed at most once (see activateOrderOnce), whatever runs at the same time
            $activated = $this->activateOrderOnce($subscription);
            $activated = $this->activateLinkedSubscriptions($unique_txn_id) || $activated;

            if ($activated) {
                $this->logRenewals($unique_txn_id);
                $this->sendPaymentSms($subscription);
            }
        } finally {
            $lock->release();
        }
    }

    /**
     * Renews the device of one order exactly once.
     * The order is claimed with one atomic UPDATE (paid_at from NULL to now) inside a database transaction, so
     * two requests arriving together (DGePay IPN + app status check + reconcile) can never renew the same device
     * twice. If the renewal fails, everything is rolled back (the order stays unpaid) and the next IPN /
     * reconcile tries again. Returns true when this call renewed the device.
     */
    private function activateOrderOnce($subscription): bool
    {
        if (!$subscription || !$subscription->order_id) {
            return false;
        }

        try {
            return \DB::transaction(function () use ($subscription) {
                $claimed = Order::where('id', $subscription->order_id)
                    ->whereNull('paid_at')
                    ->update(['paid_at' => date('Y-m-d H:i:s')]);

                if (!$claimed) {
                    return false; // already paid: renewed by another request
                }

                $subscription = $subscription->fresh(['order']);

                $this->cancelSiblings($subscription);
                $subscription->activateEntity(); // device: active = 1, new expiry date, plan
                $this->applyExtraPeriods($subscription->fresh());

                return true;
            });
        } catch (\Throwable $e) {
            \Log::error('DgepayGateway: device activation failed (order left unpaid, will be retried)', [
                'gateway_id' => $subscription->gateway_id,
                'order_id'   => $subscription->order_id,
                'error'      => $e->getMessage(),
            ]);

            return false;
        }
    }

    public function checkout(Order $order, $redirectUrl = null)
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
            "redirect_url"    => $redirectUrl ?: route('payments.pay_callback', ['gateway' => 'dgepay']),
            "ipn_redirect_url" => route('payments.webhook', ['gateway' => 'dgepay']),
            "unique_txn_id"   => $unique_txn_id,
            "meta_data"       => [
                "custom_field_1" => $unique_txn_id,
                "custom_field_2" => $order->plan_type,
                "custom_field_3" => (string) $order->entity_id,
            ],
        ];

        return Redirect::away($this->requestPaymentUrl($payload, $order->user, [$order]));
    }

    /**
     * One DGePay payment for several device orders (customer "Pay for Devices" page).
     *
     * The first order's subscription gets the transaction id that is sent to DGePay;
     * the other orders are linked to it as "<txn>-D1", "<txn>-D2", ... and are activated
     * together with it in handleCallback() when DGePay confirms the payment.
     *
     * @param Order[] $orders
     */
    public function checkoutMultiple(array $orders, $user)
    {
        $orders = array_values($orders);

        if (empty($orders)) {
            $this->handleException(new Exception('No orders to pay'));
        }

        $main = $orders[0];
        $unique_txn_id = "MOTO-" . $main->id . "-" . uniqid();   // same format as checkout()

        $amount = 0;

        foreach ($orders as $i => $order) {
            $this->storeSubscription($user, $order, $i === 0 ? $unique_txn_id : $unique_txn_id . '-D' . $i);
            $amount += $this->orderAmount($order);
        }

        $amount = round($amount, 2);

        $payload = [
            "amount"          => $amount,
            "customer_token"  => null,
            "note"            => $main->plan->title ?? "Payment",
            "payee_information" => [
                "dial_code"    => "+880",
                "phone_number" => "",
            ],
            "payment_method"  => null,
            "redirect_url"    => route('payments.pay_callback', ['gateway' => 'dgepay']),
            "ipn_redirect_url" => route('payments.webhook', ['gateway' => 'dgepay']),
            "unique_txn_id"   => $unique_txn_id,
            "meta_data"       => [
                "custom_field_1" => $unique_txn_id,
                "custom_field_2" => $main->plan_type,
                "custom_field_3" => (string) $main->entity_id,
            ],
        ];

        return $this->initiatePayment($payload, $user, $orders);
    }

    /**
     * MotoTrack (mobile app): same as checkoutMultiple(), but returns the DGePay page address instead of a
     * redirect. The orders and subscriptions are created on the server BEFORE the customer pays, so the
     * payment is recorded and the devices renewed by the IPN / reconcile exactly like a web payment,
     * even if the app is closed after paying.
     *
     * @param Order[] $orders
     * @return array ['transaction_id' => string, 'payment_url' => string, 'amount' => float]
     */
    public function startMultiple(array $orders, $user, $redirectUrl = null): array
    {
        $orders = array_values($orders);

        if (empty($orders)) {
            $this->handleException(new Exception('No orders to pay'));
        }

        $main = $orders[0];
        $unique_txn_id = "MOTO-" . $main->id . "-" . uniqid();

        $amount = 0;

        foreach ($orders as $i => $order) {
            $this->storeSubscription($user, $order, $i === 0 ? $unique_txn_id : $unique_txn_id . '-D' . $i);
            $amount += $this->orderAmount($order);
        }

        $amount = round($amount, 2);

        $payload = [
            "amount"          => $amount,
            "customer_token"  => null,
            "note"            => $main->plan->title ?? "Payment",
            "payee_information" => [
                "dial_code"    => "+880",
                "phone_number" => "",
            ],
            "payment_method"  => null,
            "redirect_url"    => $redirectUrl ?: route('payments.pay_callback', ['gateway' => 'dgepay']),
            "ipn_redirect_url" => route('payments.webhook', ['gateway' => 'dgepay']),
            "unique_txn_id"   => $unique_txn_id,
            "meta_data"       => [
                "custom_field_1" => $unique_txn_id,
                "custom_field_2" => $main->plan_type,
                "custom_field_3" => "mobile_app",
            ],
        ];

        return [
            'transaction_id' => $unique_txn_id,
            'payment_url'    => $this->requestPaymentUrl($payload, $user, $orders),
            'amount'         => $amount,
        ];
    }

    /**
     * Sends the payment request to DGePay and redirects the customer to the DGePay page.
     * (Same request as checkout(), used by checkoutMultiple().)
     */
    private function initiatePayment(array $payload, $user = null, array $orders = [])
    {
        return Redirect::away($this->requestPaymentUrl($payload, $user, $orders));
    }

    /**
     * Sends the initiate_payment request to DGePay and returns the payment page address.
     *
     * MotoTrack: every payment carries the CUSTOMER (the vehicle's owner - also when staff / admin take the payment
     * for him), so DGePay's merchant portal (custom fields) and its receipt / email (customer_*) show him:
     *   meta_data.custom_field_1       = MotoTrack transaction id
     *   meta_data.custom_field_2       = "Name (username)"
     *   meta_data.custom_field_3       = customer phone 01XXXXXXXXX
     *   meta_data.customer_full_name   = customer name                                   -> "Name"
     *   meta_data.customer_email       = portal USERNAME (on purpose, instead of email)  -> "Email"
     *   meta_data.customer_phone       = customer phone                                  -> "Phone"
     *   payee_information.phone_number = customer phone (dial_code +880)
     * If DGePay refuses the request with these, it is sent again exactly as before, so a payment never fails
     * because of them.
     *
     * @param Order[] $orders the orders being paid (to find the customer)
     */
    private function requestPaymentUrl(array $payload, $user = null, array $orders = []): string
    {
        $customer = $this->customerFor($orders, $user);
        $c = $customer ? $this->customerMeta($customer) : ['name' => '', 'username' => '', 'phone' => ''];

        if ($c['name'] !== '' || $c['username'] !== '' || $c['phone'] !== '') {
            try {
                $try = $payload;

                $try['payee_information'] = [
                    'dial_code'    => '+880',
                    'phone_number' => $c['phone'] !== '' ? substr($c['phone'], 1) : '',   // 1712345678 after +880
                ];

                // custom_field_2 / 3 = the customer (shown in DGePay's merchant portal); custom_field_1 stays the txn id
                $who = $c['name'] !== '' && $c['username'] !== ''
                    ? $c['name'] . ' (' . $c['username'] . ')'
                    : ($c['name'] !== '' ? $c['name'] : $c['username']);
                $custom = ['custom_field_1' => (string) ($payload['unique_txn_id'] ?? ($payload['meta_data']['custom_field_1'] ?? ''))];
                if ($who !== '') {
                    $custom['custom_field_2'] = mb_substr($who, 0, 150);
                }
                if ($c['phone'] !== '') {
                    $custom['custom_field_3'] = $c['phone'];
                }

                $try['meta_data'] = $custom + ($payload['meta_data'] ?? []) + array_filter([
                    'customer_full_name' => $c['name'],
                    'customer_email'     => $c['username'],
                    'customer_phone'     => $c['phone'],
                ], 'strlen');

                return $this->sendInitiatePayment($try);
            } catch (\Throwable $e) {
                \Log::warning('DgepayGateway: initiate_payment with customer info failed, sending without it', [
                    'txn'   => $payload['unique_txn_id'] ?? null,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $this->sendInitiatePayment($payload);
    }

    /**
     * The customer a payment is for: the payer when he is a customer himself; otherwise (staff / admin paying for
     * a customer) the one customer who owns the vehicles being paid. Null when unknown or when the vehicles belong
     * to several customers - then no customer info is sent rather than a wrong one.
     *
     * @param Order[] $orders
     */
    private function customerFor(array $orders, $payer)
    {
        try {
            $customerGroup = \Tobuli\Services\PermissionService::GROUP_USER;

            if ($payer && (int) $payer->group_id === (int) $customerGroup) {
                return $payer;
            }

            $deviceIds = [];
            foreach ($orders as $order) {
                if ($order && $order->entity_type === 'device' && $order->entity_id) {
                    $deviceIds[] = (int) $order->entity_id;
                }
            }
            if (!$deviceIds) {
                return null;
            }

            $owners = \DB::table('user_device_pivot')
                ->join('users', 'users.id', '=', 'user_device_pivot.user_id')
                ->whereIn('user_device_pivot.device_id', array_unique($deviceIds))
                ->where('users.group_id', $customerGroup)
                ->distinct()
                ->pluck('users.id');

            return $owners->count() === 1 ? \Tobuli\Entities\User::find($owners->first()) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** customer name, username and phone (01XXXXXXXXX) for DGePay; empty parts if not known */
    private function customerMeta($user): array
    {
        try {
            $client = $user->client;
            $name = trim(preg_replace('/\s+/', ' ', ($client->first_name ?? '') . ' ' . ($client->last_name ?? '')));
            $username = trim((string) ($user->username ?? '')) ?: trim((string) ($user->email ?? ''));

            // Bangladesh mobile number as 01XXXXXXXXX (from 01..., 8801..., +880 1...)
            $digits = preg_replace('/\D+/', '', (string) ($user->phone_number ?? ''));
            $phone = '';
            if (preg_match('/(1[3-9]\d{8})$/', $digits, $m)) {
                $phone = '0' . $m[1];
            }

            return [
                'name'     => mb_substr($name, 0, 100),
                'username' => mb_substr($username, 0, 100),
                'phone'    => $phone,
            ];
        } catch (\Throwable $e) {
            return ['name' => '', 'username' => '', 'phone' => ''];
        }
    }

    private function sendInitiatePayment(array $payload): string
    {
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

        // MotoTrack: if DGePay invalidated the cached token (HTTP 401), refresh once and retry
        if ($resp['status'] === 401) {
            $token = $this->authenticate(true);
            if ($token) {
                $headers[0] = "Authorization: Bearer " . $token;
                $resp = $this->httpPost($url, $headers, $encryptedBody);
            }
        }

        \Log::info('DgepayGateway: initiate_payment (multiple) response', [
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

        return $paymentUrl;
    }

    /**
     * MotoTrack: payment recorded by an ADMIN, without going to DGePay.
     * Writes exactly the same data as a DGePay payment (a subscription per order with the "dgepay" gateway and a
     * "MOTO-..." transaction id, orders marked paid, devices activated with the new expiry date), so reports,
     * the success page and the payment history show it like any other payment.
     * Call it inside a database transaction: if any device cannot be activated it throws, and nothing is saved.
     *
     * @param Order[] $orders
     * @return string the transaction id
     */
    public function recordAdminPayment(array $orders, $user): string
    {
        $orders = array_values($orders);

        if (empty($orders)) {
            throw new Exception('No orders to pay');
        }

        $unique_txn_id = "MOTO-" . $orders[0]->id . "-adm" . uniqid();

        $subscriptions = [];

        foreach ($orders as $i => $order) {
            $subscriptions[] = $this->storeSubscription($user, $order, $i === 0 ? $unique_txn_id : $unique_txn_id . '-D' . $i);
        }

        foreach ($subscriptions as $subscription) {
            if (!$this->activateOrderOnce($subscription)) {
                throw new Exception('Device activation failed for order ' . $subscription->order_id);
            }
        }

        return $unique_txn_id;
    }

    /** MotoTrack: after an admin payment is saved - writes the log line and sends the customer SMS (same as DGePay). */
    public function notifyPaid(string $unique_txn_id): void
    {
        $main = Subscription::where('gateway', 'dgepay')->where('gateway_id', $unique_txn_id)->with('order')->first();

        if (!$main) {
            return;
        }

        $this->logRenewals($unique_txn_id);
        $this->sendPaymentSms($main);
    }

    /** MotoTrack (mobile app): the main + linked subscriptions of a payment, for the result screen. */
    public function paymentSubscriptions($unique_txn_id)
    {
        $main = Subscription::where('gateway', 'dgepay')->where('gateway_id', $unique_txn_id)->with('order')->first();

        if (!$main) {
            return collect();
        }

        return collect([$main])->concat($this->linkedSubscriptions($unique_txn_id));
    }

    /**
     * Subscriptions linked to a multi-device payment ("<txn>-D1", "<txn>-D2", ...).
     * Empty for normal single-device payments.
     */
    private function linkedSubscriptions($unique_txn_id)
    {
        $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $unique_txn_id) . '-D%';

        return Subscription::where('gateway', 'dgepay')->where('gateway_id', 'like', $like)->with('order')->get();
    }

    /**
     * Activates the devices linked to a multi-device payment. Safe to call more than once and at the same
     * time from several requests: every order is renewed only once (activateOrderOnce).
     * Returns true when at least one device was renewed by this call.
     */
    private function activateLinkedSubscriptions($unique_txn_id): bool
    {
        $any = false;

        foreach ($this->linkedSubscriptions($unique_txn_id) as $linked) {
            if (!$linked->order || $linked->order->isPaid()) {
                continue;
            }

            if ($this->activateOrderOnce($linked)) {
                $any = true;
                \Log::info('DgepayGateway: linked device activated', ['gateway_id' => $linked->gateway_id]);
            }
        }

        return $any;
    }

    /**
     * Amount of an order: the stored order price (plan price x quantity),
     * falling back to the plan price for older orders without a price.
     */
    private function orderAmount(Order $order)
    {
        $price = (float) $order->price;

        return $price > 0 ? $price : (float) $order->getPrice();
    }

    /**
     * How many plan periods an order pays for (order price / plan price), 1 for normal orders.
     */
    private function orderPeriods(Order $order)
    {
        $plan = $order->plan;
        $planPrice = $plan ? (float) $plan->price : 0;

        if ($planPrice <= 0 || (float) $order->price <= 0) {
            return 1;
        }

        $ratio = (float) $order->price / $planPrice;
        $periods = (int) round($ratio);

        // only whole multiples of the plan price (orders from the "Pay for Devices" quantity box)
        if ($periods < 2 || abs($ratio - $periods) > 0.001) {
            return 1;
        }

        return min(12, $periods);
    }

    /**
     * After the normal activation (1 period), extend the device by the remaining periods.
     * Does nothing for normal single-period payments.
     */
    private function applyExtraPeriods($subscription)
    {
        try {
            if (!$subscription || !$subscription->order) {
                return;
            }


            $order   = $subscription->order;
            $plan    = $order->plan;
            $entity  = $order->entity;
            $periods = $this->orderPeriods($order);

            if ($periods <= 1 || !$plan || !$entity || empty($subscription->expiration_date)) {
                return;
            }

            $expiration = \Carbon\Carbon::parse($subscription->expiration_date);

            for ($i = 1; $i < $periods; $i++) {
                $expiration = \Carbon\Carbon::parse($plan->calculateExpirationDate($expiration));
            }

            $expiration = $expiration->toDateTimeString();

            $entity->update(['expiration_date' => $expiration]);
            $subscription->update(['expiration_date' => $expiration]);
        } catch (Exception $e) {
            \Log::error('DgepayGateway: extra periods failed', [
                'subscription_id' => $subscription->id ?? null,
                'error'           => $e->getMessage(),
            ]);
        }
    }

    public function isConfigCorrect(Request $request)
    {
        $config = $request->only(['client_id', 'api_key', 'secret_key', 'base_url']);
        $token = $this->authenticateWith($config, false);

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

        \Log::info('DgepayGateway: callback received', [
            'unique_txn_id' => $unique_txn_id,
            'status'        => $status,
        ]);

        if (!$unique_txn_id) {
            $this->handleException(new Exception('DGePay callback missing unique_txn_id'));
        }

        $subscription = Subscription::where('gateway', 'dgepay')->where('gateway_id', $unique_txn_id)->first();

        if (!$subscription || !$subscription->order) {
            $this->handleException(new Exception('DGePay subscription not found'));
        }

        if ($subscription->order->isPaid()) {
            // multi-device payment: make sure the linked devices were activated too
            $this->activateLinkedSubscriptions($unique_txn_id);

            return $this->successRedirect($subscription, $unique_txn_id);
        }

        // DGePay is the only source of truth (check_transaction_status, server to server). The status inside the
        // browser redirect is never trusted: it could be replayed or changed. If DGePay cannot be asked right
        // now, the IPN or `dgepay:reconcile` renews the devices a few minutes later.
        if (!$this->isPaidAtDgepay($subscription, $checked)) {
            \Log::warning('DgepayGateway: payment not confirmed by DGePay', [
                'unique_txn_id'   => $unique_txn_id,
                'redirect_status' => $status,
                'dgepay_reached'  => $checked,
            ]);

            $message = $checked
                ? trans('front.payment_canceled')
                : 'We could not confirm your payment right now. If you paid, your device will be renewed automatically within a few minutes.';

            return Redirect::route('payments.cancel')->with('message', $message);
        }

        $this->processPaid($subscription, $unique_txn_id);

        return $this->successRedirect($subscription, $unique_txn_id);
    }

    /**
     * Device plan payments go to the summary page that lists every renewed device;
     * other payments keep the normal success page.
     */
    private function successRedirect($subscription, $unique_txn_id)
    {
        if ($subscription->order && $subscription->order->plan_type === 'device_plan') {
            return Redirect::route('payments.devices.success', ['txn' => $unique_txn_id]);
        }

        return Redirect::route('payments.success');
    }

    /**
     * Writes the result of a payment to the log: every device with its new expiry date.
     */
    private function logRenewals($unique_txn_id)
    {
        try {
            $subscriptions = Subscription::where('gateway', 'dgepay')->where('gateway_id', $unique_txn_id)->with('order')->get()
                ->concat($this->linkedSubscriptions($unique_txn_id));

            $devices = [];

            foreach ($subscriptions as $s) {
                $order  = $s->fresh() ? $s->fresh()->order : null;
                $entity = $order ? $order->entity : null;

                $devices[] = [
                    'device_id'  => $order->entity_id ?? null,
                    'device'     => $entity->name ?? null,
                    'paid'       => $order ? $order->isPaid() : false,
                    'expiration' => $entity->expiration_date ?? null,
                ];
            }

            \Log::info('DgepayGateway: payment completed', [
                'unique_txn_id' => $unique_txn_id,
                'devices'       => $devices,
            ]);
        } catch (Exception $e) {
            \Log::error('DgepayGateway: renewal log failed', ['error' => $e->getMessage()]);
        }
    }

    /** token of this run: one login is enough for every check made by the same gateway object */
    private $cachedToken = null;

    private function authenticate(bool $forceRefresh = false)
    {
        if (!$forceRefresh && $this->cachedToken) {
            return $this->cachedToken;
        }

        if ($forceRefresh) {
            $this->cachedToken = null;
        }

        return $this->cachedToken = $this->authenticateWith($this->config, !$forceRefresh);
    }

    private function authenticateWith($config, bool $useCache = true)
    {
        $base_url   = rtrim($config['base_url'], '/') . "/payment_gateway/authenticate";
        $client_id  = $config['client_id'];
        $secret_key = $config['secret_key'];
        $api_key    = $config['api_key'];
        $cacheKey   = 'dgepay_jwt_token_' . md5($base_url . '|' . $client_id . '|' . gethostname());

        // MotoTrack: cache per-server for 10 min so reconcile does not hammer /authenticate, while keeping
        // tokens separate per server IP and automatically refreshing on HTTP 401.
        if ($useCache) {
            try {
                $cached = \Cache::get($cacheKey);
                if (is_string($cached) && $cached !== '') {
                    return $cached;
                }
            } catch (\Throwable $e) {
                // fall through to live auth
            }
        } else {
            try {
                \Cache::forget($cacheKey);
            } catch (\Throwable $e) {
                // ignore
            }
        }

        $basicAuth = base64_encode($client_id . ':' . $secret_key);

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

    /**
     * MotoTrack: customer SMS after a successful payment - confirms the vehicle is active again.
     *
     * Sent through the customer's own SMS gateway when they have one, otherwise through the
     * system SMS gateway (Setup -> SMS gateway).
     * The old code called the global sendSMS() helper, which silently does nothing for normal
     * customers (they have no "SMS gateway" permission) and never uses the system gateway -
     * so customers never received this SMS after paying.
     * The text never contains the IMEI, protocol or other technical data.
     */
    private function sendPaymentSms($subscription)
    {
        try {
            $subscription = $subscription->fresh(['order', 'user']) ?: $subscription;

            // MotoTrack: notifications go to the device's customers - never to admin / manager accounts,
            // also when the admin paid for the customer. The payer gets it only if they are a customer.
            $device         = optional($subscription->order)->entity;
            $recipients     = \Tobuli\Helpers\SMS\CustomerSmsRecipients::forDevice($device);
            $pushRecipients = \Tobuli\Helpers\SMS\CustomerSmsRecipients::customersForDevice($device);

            if ($recipients->isEmpty()) {
                $recipients = \Tobuli\Helpers\SMS\CustomerSmsRecipients::filter([$subscription->user]);
            }

            if ($pushRecipients->isEmpty() && \Tobuli\Helpers\SMS\CustomerSmsRecipients::isCustomer($subscription->user)) {
                $pushRecipients = collect([$subscription->user]);
            }

            if ($recipients->isEmpty() && $pushRecipients->isEmpty()) {
                \Log::warning('DgepayGateway: payment notification skipped - no customer found', [
                    'gateway_id' => $subscription->gateway_id ?? null,
                ]);
                return;
            }

            $body    = $this->paymentSmsText($subscription);
            $manager = new \Tobuli\Helpers\SMS\SMSGatewayManager();
            $system  = settings('sms_gateway');

            foreach ($pushRecipients as $user) {
                try {
                    $pushKey = 'payment_push_sent_' . ($subscription->gateway_id ?: $subscription->id) . '_' . $user->id;
                    if (\Cache::add($pushKey, 1, now()->addDays(7))) {
                        app(\Tobuli\Services\FcmService::class)->send($user, 'Payment Confirmed', $body, [
                            'type'           => 'bill_payment',
                            'transaction_id' => (string) ($subscription->gateway_id ?? ''),
                        ]);
                    }
                } catch (\Throwable $e) {
                    \Log::warning('DgepayGateway: payment push failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
                }
            }

            foreach ($recipients as $user) {
                try {
                    if ($user->canSendSMS()) {
                        $manager->loadSender($user)->send($user->phone_number, $body);
                    } elseif (!empty($system) && !empty($system['enabled'])) {
                        $manager->loadSender($user, $system)->send($user->phone_number, $body);
                    } else {
                        \Log::warning('DgepayGateway: payment SMS not sent - system SMS gateway is not enabled (Setup -> SMS gateway)', [
                            'gateway_id' => $subscription->gateway_id,
                            'user_id'    => $user->id,
                        ]);
                        continue;
                    }

                    \Log::info('DgepayGateway: payment SMS sent', [
                        'gateway_id' => $subscription->gateway_id,
                        'user_id'    => $user->id,
                    ]);
                } catch (\Throwable $e) {
                    \Log::error('DgepayGateway: SMS send failed', [
                        'error'   => $e->getMessage(),
                        'user_id' => $user->id,
                    ]);
                }
            }
        } catch (\Throwable $e) {
            \Log::error('DgepayGateway: SMS send failed', [
                'error'           => $e->getMessage(),
                'subscription_id' => $subscription->id ?? null,
            ]);
        }
    }

    /**
     * "MotoTrack: Payment of Tk 500 received. Bogura LA 15-4717 is active until 18 Nov 2026.
     *  Ref: MOTO-123-6712ab34cd56f. Thank you."
     */
    private function paymentSmsText($subscription): string
    {
        $txnId  = $subscription->gateway_id;
        $orders = collect([$subscription->order])
            ->concat($this->linkedSubscriptions($txnId)->map(function ($l) { return $l->order; }))
            ->filter();

        $amount = 0;
        $devices = collect();

        foreach ($orders as $order) {
            $amount += $this->orderAmount($order);

            if ($order->entity_type === 'device' && $order->entity_id) {
                $device = \Tobuli\Entities\Device::find($order->entity_id);
                if ($device) $devices->push($device);
            }
        }

        $amountText = rtrim(rtrim(number_format(round($amount, 2), 2, '.', ''), '0'), '.');
        $text = "MotoTrack: Payment of Tk {$amountText} received. ";

        if ($devices->count() === 1) {
            $device  = $devices->first();
            $vehicle = trim((string) $device->name);
            $plate   = trim((string) $device->plate_number);

            if ($plate !== '' && strcasecmp($plate, $vehicle) !== 0) {
                $vehicle .= " ({$plate})";
            }

            $until = $this->smsExpiryDate($device->expiration_date);
            $text .= "{$vehicle} is active" . ($until ? " until {$until}" : '') . '. ';
        } elseif ($devices->count() > 1) {
            $text .= $devices->count() . ' vehicles are active again. ';
        } else {
            $text .= 'Your plan is active. ';
        }

        $text .= "Ref: {$txnId}. Thank you.";

        return \Tobuli\Helpers\SMS\CustomerSmsText::clean($text);
    }

    /** Expiry date for the SMS in Bangladesh time, e.g. "18 Nov 2026" (null when unlimited). */
    private function smsExpiryDate($expiration): ?string
    {
        if (empty($expiration) || strpos((string) $expiration, '0000-00-00') === 0) {
            return null;
        }

        try {
            return \Carbon\Carbon::parse($expiration, config('app.timezone'))
                ->setTimezone('Asia/Dhaka')
                ->format('d M Y');
        } catch (\Throwable $e) {
            return null;
        }
    }
}