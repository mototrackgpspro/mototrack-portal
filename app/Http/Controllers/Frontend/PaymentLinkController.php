<?php

namespace App\Http\Controllers\Frontend;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Tobuli\Entities\Order;
use Tobuli\Entities\BkashPayment;
use Tobuli\Helpers\Payments\Gateways\BkashGateway;
use Tobuli\Helpers\Payments\Gateways\DgepayGateway;
use Tobuli\Helpers\Payments\PaymentOptions;
use Tobuli\Services\PaymentLinkService;

/**
 * Public pay-by-link pages (no login needed):
 *   GET  /p/{code}        summary: vehicle, plan, amount, one button for each payment method
 *   POST /p/{code}        creates the order and opens bKash or DGePay
 *   GET  /p-return        bKash and DGePay return here; shows the result
 *
 * Opening the link does not create an order (SMS apps preview links); only the button does.
 */
class PaymentLinkController extends Controller
{
    private $links;

    public function __construct(PaymentLinkService $links)
    {
        $this->links = $links;
    }

    public function show($code)
    {
        $data = $this->resolve($code);

        if (!$data) {
            return response()->view('front::PaymentLink.result', ['ok' => false, 'message' => 'This payment link is not valid.'], 404);
        }

        return view('front::PaymentLink.show', $data + ['code' => $code, 'methods' => $this->methods($data['payer'])]);
    }

    public function pay(Request $request, $code)
    {
        $data = $this->resolve($code);

        if (!$data) {
            return response()->view('front::PaymentLink.result', ['ok' => false, 'message' => 'This payment link is not valid.'], 404);
        }

        // the chosen button; an old page that is still open sends none
        $methods = $this->methods($data['payer']);
        $method  = isset($methods[$request->input('gateway')]) ? $request->input('gateway') : array_key_first($methods);

        $order = Order::create([
            'user_id'     => $data['payer']->id,
            'plan_id'     => $data['plan']->id,
            'plan_type'   => 'device_plan',
            'price'       => $data['plan']->price,
            'entity_id'   => $data['device']->id,
            'entity_type' => 'device',
        ]);

        try {
            return $method === 'bkash'
                ? (new BkashGateway())->checkout($order)
                : (new DgepayGateway())->checkout($order, route('payment_link.return'));
        } catch (\Exception $e) {
            \Log::error('PaymentLink checkout error: ' . $e->getMessage(), ['device_id' => $data['device']->id]);

            return view('front::PaymentLink.result', ['ok' => false, 'message' => 'The payment could not be started. Please try again in a few minutes.']);
        }
    }

    public function return(Request $request)
    {
        // bKash: already finished by BkashPaymentController, here only the result (no vehicle name: the address is public)
        if ($request->query('gateway') === 'bkash') {
            $payment = BkashPayment::where('transaction_id', (string) $request->query('txn'))->first();
            $ok = $payment && $payment->isPaid();

            return view('front::PaymentLink.result', [
                'ok'      => $ok,
                'message' => $ok ? 'Payment successful. Your vehicle has been renewed.' : 'Payment was not completed.',
            ]);
        }

        $gateway = new DgepayGateway();
        $subscription = $gateway->subscriptionFromCallback($request);

        if (!$subscription) {
            return view('front::PaymentLink.result', ['ok' => false, 'message' => 'Payment was cancelled or could not be verified.']);
        }

        $paid   = $gateway->reconcile($subscription);
        $device = optional($subscription->fresh()->order)->entity;

        return view('front::PaymentLink.result', [
            'ok'      => $paid,
            'message' => $paid ? 'Payment successful. Your vehicle has been renewed.' : 'Payment was not completed.',
            'device'  => $device,
        ]);
    }

    /** @return array the methods this customer can pay with, ['bkash' => 'bKash', 'dgepay' => 'DGePay'], the default first */
    private function methods($payer): array
    {
        $methods = [];
        foreach (PaymentOptions::enabled($payer) as $gateway) {
            if (isset(PaymentOptions::APP_METHODS[$gateway])) {
                $methods[$gateway] = PaymentOptions::APP_METHODS[$gateway];
            }
        }

        return $methods ?: ['dgepay' => PaymentOptions::APP_METHODS['dgepay']]; // as before the switches existed
    }

    private function resolve($code): ?array
    {
        $device = $this->links->resolve((string) $code);
        $plan   = $device ? $this->links->planFor($device) : null;
        $payer  = $device ? $this->links->payer($device) : null;

        if (!$device || !$plan || !$payer) {
            return null;
        }

        return [
            'device'   => $device,
            'plan'     => $plan,
            'payer'    => $payer,
            'currency' => 'Tk', // same as the SMS
        ];
    }
}
