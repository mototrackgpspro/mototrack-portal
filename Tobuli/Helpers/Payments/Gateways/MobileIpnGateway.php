<?php

namespace Tobuli\Helpers\Payments\Gateways;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Tobuli\Entities\Order;

/**
 * MotoTrack: gateway for subscriptions saved by the mobile app payment IPN
 * (App\Http\Controllers\Api\V1\IpnController, subscriptions.gateway = 'mobile_ipn').
 *
 * Those are one-time payments: the app pays, the device is extended right away, and nothing renews by itself.
 * This class exists so code that loads a gateway by the subscription's name (subscriptions:check every hour,
 * Subscription::cancel()) finds one instead of failing with "Payment gateway class ... not found".
 * It never charges anyone and is not offered on any checkout page.
 */
class MobileIpnGateway extends PaymentGateway implements PaymentGatewayInterface
{
    public function pay($user, Order $order)
    {
        return Redirect::route('payments.cancel');
    }

    public function payCallback(Request $request)
    {
        return Redirect::route('payments.cancel');
    }

    public function subscribe($user, Order $order)
    {
        return Redirect::route('payments.cancel');
    }

    public function subscribeCallback(Request $request)
    {
        return Redirect::route('payments.cancel');
    }

    public function checkout(Order $order)
    {
        return Redirect::route('payments.cancel');
    }

    public function isConfigCorrect(Request $request)
    {
        return true;
    }

    /** paid once through the app; the device expiration date decides how long it runs */
    public function isSubscriptionActive($subscription)
    {
        return false;
    }

    /** one-time payment: never renewed automatically, so subscriptions:check leaves it alone */
    public function isSubscriptionRenewed($subscription)
    {
        return false;
    }

    public function getSubscriptionEnd($subscription)
    {
        return $subscription->expiration_date;
    }

    /** nothing to cancel at a payment provider; Subscription::cancel() then marks it inactive */
    public function cancelSubscription($subscription)
    {
        return true;
    }
}
