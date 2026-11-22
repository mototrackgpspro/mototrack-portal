<?php

namespace Tobuli\Helpers\Payments\Gateways;

use Validator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Tobuli\Entities\Order;

/**
 * MotoTrack: admin / manual payments. These are recorded by an admin in the portal (or by a console command),
 * with no external payment gateway. This gateway does no online processing — it exists so that
 * Payments::setGateway('admin') resolves and admin-created subscriptions behave like any other local payment,
 * instead of throwing "Payment gateway class ... AdminGateway not found".
 */
class AdminGateway extends PaymentGateway implements PaymentGatewayInterface
{
    public function pay($user, Order $order)
    {
        // the admin records the payment directly; store + activate the subscription locally (no gateway redirect)
        do {
            $unique = md5(uniqid('admin_', true));

            $validator = Validator::make(
                ['data' => $unique],
                ['data' => 'required|unique:subscriptions,gateway_id']
            );
        } while ($validator->fails());

        $this->storeSubscription($user, $order, $unique);
        $this->activateSubscription($unique);

        return Redirect::route('payments.success');
    }

    public function payCallback(Request $request)
    {
        return Redirect::route('payments.success');
    }

    public function subscribe($user, Order $order)
    {
        return Redirect::route('payments.subscribe_callback', [
            'gateway'         => $this->gatewayName(),
            'subscription_id' => null,
        ]);
    }

    public function subscribeCallback(Request $request)
    {
        return Redirect::route('payments.success');
    }

    public function checkout(Order $order)
    {
        return Redirect::route('payments.success');
    }

    public function isConfigCorrect(Request $request)
    {
        return true;
    }

    public function isSubscriptionActive($subscription)
    {
        return true;
    }

    public function isSubscriptionRenewed($subscription)
    {
        return true;
    }

    public function getSubscriptionEnd($subscription)
    {
        return $subscription->expiration_date;
    }

    public function cancelSubscription($subscription)
    {
        return true;
    }
}
