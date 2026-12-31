<?php

namespace App\Http\Controllers\Frontend;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redirect;
use Tobuli\Helpers\Payments\Gateways\BkashGateway;

/**
 * GET /payments/bkash/return - bKash sends the customer here after its page (no login: the app's web view has none).
 * The payment is finished here, then the customer goes on to /p-return: the app catches that address and shows its own
 * result, a browser sees the result page (PaymentLinkController@return).
 */
class BkashPaymentController extends Controller
{
    public function return(Request $request)
    {
        $payment = null;

        try {
            $payment = (new BkashGateway())->handleReturn($request);
        } catch (\Throwable $e) {
            // the customer still gets a page; bkash:reconcile finishes the payment
            Log::error('bKash: return failed', ['paymentID' => $request->query('paymentID'), 'error' => $e->getMessage()]);
        }

        return Redirect::route('payment_link.return', [
            'gateway' => 'bkash',
            'txn'     => $payment ? $payment->transaction_id : '',
        ]);
    }
}
