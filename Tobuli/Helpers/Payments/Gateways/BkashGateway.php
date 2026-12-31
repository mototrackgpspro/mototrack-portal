<?php

namespace Tobuli\Helpers\Payments\Gateways;

use App\Exceptions\PaymentsConfigurationException;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redirect;
use Tobuli\Entities\BkashPayment;
use Tobuli\Entities\Order;
use Tobuli\Entities\Subscription;
use Tobuli\Helpers\Payments\Bkash\BkashClient;
use Tobuli\Helpers\Payments\Bkash\BkashPaymentNotice;
use Tobuli\Helpers\Payments\Bkash\BkashWebhook;
use Tobuli\Helpers\Payments\PaymentOptions;

/**
 * MotoTrack: direct bKash checkout.
 *
 * 1. start(): orders + subscriptions + a bkash_payments row, then "create" at bKash; the customer goes to bKash's page.
 * 2. bKash sends the customer to /payments/bkash/return -> handleReturn(): "execute" takes the money.
 * 3. Vehicles are renewed only when bKash itself says "Completed" for exactly our amount and invoice. What the return
 *    address says is never trusted. `bkash:reconcile` finishes what was interrupted.
 *
 * Orders and subscriptions are the same as for DGePay (gateway "bkash", "<txn>-D1", "<txn>-D2" for more vehicles).
 */
class BkashGateway extends PaymentGateway implements PaymentGatewayInterface
{
    private $client;

    public function __construct(?BkashClient $client = null)
    {
        $this->client = $client ?: BkashClient::fromSettings();

        parent::__construct();
    }

    // ---- start -------------------------------------------------------------------------------------------------

    /**
     * One bKash payment for one or more orders.
     *
     * @param Order[] $orders
     * @return array ['transaction_id' => string, 'payment_url' => string, 'amount' => float]
     */
    public function start(array $orders, $user): array
    {
        $orders = array_values($orders);

        if (!$orders) {
            throw new Exception('No orders to pay');
        }

        if (!PaymentOptions::isBkashOpenFor($user)) {
            throw new Exception('bKash is not available for this account');
        }

        // a test account sees bKash before its keys work: do not use up the few token calls an hour on it
        if (!$this->client->isVerified()) {
            throw new Exception('bKash has not accepted the keys saved on Admin > Billing > Payment gateways');
        }

        $amount = round(array_sum(array_map([$this, 'orderAmount'], $orders)), 2);
        $transactionId = ($this->client->isSandbox() ? 'TEST-' : 'MOTO-') . $orders[0]->id . '-' . uniqid();

        foreach ($orders as $i => $order) {
            $this->storeSubscription($user, $order, $i === 0 ? $transactionId : $transactionId . '-D' . $i);
        }

        $payment = BkashPayment::create([
            'transaction_id' => $transactionId,
            'user_id'        => $user->id,
            'environment'    => $this->client->environment(),
            'amount'         => $amount,
            'status'         => 'created',
        ]);

        $answer = $this->client->createPayment($amount, $transactionId, $this->payerReference($user), route('bkash.return'));

        if (empty($answer['paymentID']) || empty($answer['bkashURL'])) {
            $payment->update(['status' => 'failed', 'message' => $this->messageOf($answer)]);

            throw new Exception('bKash did not start the payment: ' . $this->messageOf($answer));
        }

        $payment->update(['payment_id' => $answer['paymentID']]);

        return ['transaction_id' => $transactionId, 'payment_url' => $answer['bkashURL'], 'amount' => $amount];
    }

    /** The website: the same payment, as a redirect. */
    public function checkout(Order $order)
    {
        return Redirect::away($this->start([$order], $order->user)['payment_url']);
    }

    // ---- result ------------------------------------------------------------------------------------------------

    /**
     * bKash sent the customer back: ?paymentID=...&status=success|failure|cancel.
     * "status" only decides whether to execute; the result is always bKash's own answer.
     */
    public function handleReturn(Request $request): ?BkashPayment
    {
        $paymentId = $request->query('paymentID') ?: ($request->query('paymentId') ?: '-');
        $payment = BkashPayment::where('payment_id', (string) $paymentId)->first();

        if (!$payment) {
            return null;
        }

        $status = (string) $request->query('status');
        $isPaid = $this->finish($payment, $status === 'success');
        $payment = $payment->fresh();

        if (!$isPaid && $payment->status === 'created' && in_array($status, ['cancel', 'failure'], true)) {
            $payment->update(['status' => $status === 'cancel' ? 'cancelled' : 'failed']);
        }

        return $payment;
    }

    /**
     * bKash tells us that a payment was made (POST /payments/bkash/webhook). It only says which payment to look at: whether
     * it is paid is asked at bKash. Not needed for payments to work, bkash:reconcile finds the same ones a few minutes later.
     */
    public function webhook(Request $request)
    {
        $invoice = (new BkashWebhook())->invoiceFrom((string) $request->getContent());
        $payment = $invoice ? $this->paymentOf($invoice) : null;

        if ($payment && $payment->status !== 'renewed') {
            $this->finish($payment, false);
        }

        return response('OK');
    }

    /** Ask bKash about a payment again and renew the vehicles if it is paid. Safe to call at any time. */
    public function reconcile(Subscription $subscription): bool
    {
        $payment = $this->paymentOf($subscription->gateway_id);

        return $payment ? $this->finish($payment, false) : false;
    }

    /**
     * @param bool $execute the customer has just approved it at bKash
     * @return bool true when bKash has the money
     */
    public function finish(BkashPayment $payment, bool $execute): bool
    {
        $lock = Cache::lock('bkash_payment_' . $payment->id, 180);

        if (!$lock->get()) {
            return $payment->fresh()->isPaid(); // another request is working on it
        }

        try {
            $payment = $payment->fresh();

            if (!$payment->isPaid() && !$this->checkAtBkash($payment, $execute)) {
                return false;
            }

            if ($payment->status !== 'renewed') {
                $this->renewVehicles($payment);
            }

            return true;
        } finally {
            $lock->release();
        }
    }

    private function checkAtBkash(BkashPayment $payment, bool $execute): bool
    {
        if (!$payment->payment_id || $payment->status === 'mismatch') {
            return false;
        }

        // the keys on the admin page are for the other environment now: they cannot answer for this payment
        if ($payment->environment !== $this->client->environment()) {
            Log::warning('bKash: payment of the other environment not checked', ['transaction_id' => $payment->transaction_id]);

            return false;
        }

        // sandbox money is not real: only a test account may be renewed with it
        if ($payment->environment === 'sandbox' && !PaymentOptions::isBkashTester($payment->user_id)) {
            return false;
        }

        $result = 'unknown';

        if ($execute && !$payment->executed_at) {
            $payment->update(['executed_at' => now()]);
            $answer = $this->client->executePayment($payment->payment_id);
            $result = self::judge($answer, (float) $payment->amount, $payment->transaction_id);

            if ($result === 'not_paid') {
                // a clear "no" (wrong PIN, low balance, not approved yet): it may be executed again
                $payment->update(['executed_at' => null, 'message' => $this->messageOf($answer)]);
            }
        }

        // not executed here, or no clear answer: only ask, a payment is never executed twice blindly
        if (in_array($result, ['unknown', 'not_paid'], true)) {
            $answer = $this->client->queryPayment($payment->payment_id);
            $result = self::judge($answer, (float) $payment->amount, $payment->transaction_id);
        }

        if ($result === 'mismatch') {
            $payment->update(['status' => 'mismatch', 'trx_id' => $answer['trxID'] ?? null, 'message' => 'bKash amount: ' . ($answer['amount'] ?? '?')]);
            Log::error('bKash: PAID BUT DIFFERENT FROM THE ORDER - vehicles NOT renewed, check by hand', [
                'transaction_id' => $payment->transaction_id,
                'trxID'          => $answer['trxID'] ?? null,
                'paid_amount'    => $answer['amount'] ?? null,
                'order_total'    => $payment->amount,
            ]);
        }

        if ($result !== 'paid') {
            return false;
        }

        $payment->update([
            'status'  => 'paid',
            'trx_id'  => $answer['trxID'],
            'payer'   => $this->hideNumber($answer['customerMsisdn'] ?? ''),
            'message' => null,
            'paid_at' => now(),
        ]);

        return true;
    }

    /**
     * What bKash's answer means for a payment of ours.
     *
     * @return string paid | mismatch (paid, but not our amount / invoice / currency) | not_paid | unknown (no answer)
     */
    public static function judge(?array $answer, float $amount, string $invoice): string
    {
        if ($answer === null) {
            return 'unknown';
        }

        if (($answer['transactionStatus'] ?? '') !== 'Completed' || empty($answer['trxID'])) {
            return 'not_paid';
        }

        // paid, but the answer does not say how much: ask again instead of deciding
        if (!is_numeric($answer['amount'] ?? null)) {
            return 'unknown';
        }

        $isOurs = abs((float) $answer['amount'] - $amount) < 0.005
            && ($answer['currency'] ?? 'BDT') === 'BDT'
            && ($answer['merchantInvoiceNumber'] ?? ($answer['merchantInvoice'] ?? $invoice)) === $invoice;

        return $isOurs ? 'paid' : 'mismatch';
    }

    // ---- renewal -----------------------------------------------------------------------------------------------

    private function renewVehicles(BkashPayment $payment): void
    {
        $subscriptions = $this->paymentSubscriptions($payment->transaction_id);
        $renewed = 0;

        foreach ($subscriptions as $subscription) {
            $renewed += $this->activateOrderOnce($subscription) ? 1 : 0;
        }

        $left = $this->paymentSubscriptions($payment->transaction_id)->filter(function ($subscription) {
            return !$subscription->order || !$subscription->order->isPaid();
        })->count();

        Log::info('bKash: payment completed', [
            'transaction_id' => $payment->transaction_id,
            'trxID'          => $payment->trx_id,
            'renewed'        => $renewed,
            'left'           => $left,
        ]);

        if ($left > 0) {
            return; // stays "paid": bkash:reconcile tries the rest again
        }

        $payment->update(['status' => 'renewed']);

        if ($payment->environment === 'live') {
            (new BkashPaymentNotice())->send($payment, $subscriptions);
        }
    }

    /**
     * Renews the vehicle of one order exactly once (the same way as DgepayGateway): the order is claimed with one atomic
     * UPDATE inside a transaction, so requests at the same time cannot renew twice, and a failed renewal is rolled back.
     */
    private function activateOrderOnce(Subscription $subscription): bool
    {
        try {
            return DB::transaction(function () use ($subscription) {
                $claimed = Order::where('id', $subscription->order_id)
                    ->whereNull('paid_at')
                    ->update(['paid_at' => date('Y-m-d H:i:s')]);

                if (!$claimed) {
                    return false;
                }

                $subscription = $subscription->fresh(['order']);

                $this->cancelSiblings($subscription);
                $subscription->activateEntity();
                $this->applyExtraPeriods($subscription->fresh(['order']));

                return true;
            });
        } catch (\Throwable $e) {
            Log::error('bKash: vehicle not renewed (order left unpaid, will be tried again)', [
                'gateway_id' => $subscription->gateway_id,
                'order_id'   => $subscription->order_id,
                'error'      => $e->getMessage(),
            ]);

            return false;
        }
    }

    /** activateEntity() gives one plan period; an order for 2-12 periods gets the rest here. */
    private function applyExtraPeriods(Subscription $subscription): void
    {
        $order = $subscription->order;
        $plan = $order->plan;
        $planPrice = $plan ? (float) $plan->price : 0;
        $periods = $planPrice > 0 ? (float) $order->price / $planPrice : 1;

        // only whole multiples of the plan price
        if ($periods < 1.5 || abs($periods - round($periods)) > 0.001 || empty($subscription->expiration_date)) {
            return;
        }

        $expiration = \Carbon\Carbon::parse($subscription->expiration_date);

        for ($i = 1; $i < min(12, (int) round($periods)); $i++) {
            $expiration = \Carbon\Carbon::parse($plan->calculateExpirationDate($expiration));
        }

        $order->entity->update(['expiration_date' => $expiration->toDateTimeString()]);
        $subscription->update(['expiration_date' => $expiration->toDateTimeString()]);
    }

    // ---- helpers -----------------------------------------------------------------------------------------------

    public function paymentOf(string $transactionId): ?BkashPayment
    {
        return BkashPayment::where('transaction_id', $transactionId)->first();
    }

    /** The first subscription of a payment and those of its other vehicles ("<txn>-D1", ...). */
    public function paymentSubscriptions(string $transactionId)
    {
        $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $transactionId) . '-D%';

        return Subscription::where('gateway', 'bkash')
            ->where(function ($query) use ($transactionId, $like) {
                $query->where('gateway_id', $transactionId)->orWhere('gateway_id', 'like', $like);
            })
            ->with('order')
            ->orderBy('id')
            ->get();
    }

    private function orderAmount(Order $order): float
    {
        $price = (float) $order->price;

        return $price > 0 ? $price : (float) $order->getPrice();
    }

    /** The customer's mobile number (bKash fills it in on its page), or the user id when there is none. */
    private function payerReference($user): string
    {
        $digits = preg_replace('/\D+/', '', (string) $user->phone_number);

        return preg_match('/(1[3-9]\d{8})$/', $digits, $m) ? '0' . $m[1] : (string) $user->id;
    }

    /** 01712345678 -> 017****5678 */
    private function hideNumber(string $number): ?string
    {
        return strlen($number) >= 8 ? substr($number, 0, 3) . '****' . substr($number, -4) : null;
    }

    private function messageOf(?array $answer): string
    {
        $message = $answer['statusMessage'] ?? ($answer['errorMessage'] ?? null);

        return mb_substr($message ?: 'no answer', 0, 190);
    }

    // ---- PaymentGatewayInterface -------------------------------------------------------------------------------

    public function pay($user, Order $order)
    {
        return $this->checkout($order);
    }

    public function subscribe($user, Order $order)
    {
        return $this->checkout($order);
    }

    // the return address is /payments/bkash/return (no login needed), see BkashPaymentController
    public function payCallback(Request $request)
    {
        return Redirect::route('bkash.return', $request->query());
    }

    public function subscribeCallback(Request $request)
    {
        return $this->payCallback($request);
    }

    public function isConfigCorrect(Request $request)
    {
        if (!$this->client->isConfigured()) {
            throw new PaymentsConfigurationException('bKash keys are missing (Admin > Billing > Payment gateways)');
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
}
