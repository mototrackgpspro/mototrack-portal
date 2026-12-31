<?php

namespace Tobuli\Helpers\Payments\Bkash;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Tobuli\Entities\BkashPayment;
use Tobuli\Helpers\SMS\CustomerSmsRecipients;
use Tobuli\Helpers\SMS\CustomerSmsText;
use Tobuli\Helpers\SMS\SMSGatewayManager;
use Tobuli\Services\FcmService;

/**
 * MotoTrack: the SMS and app notification after a bKash payment. Same recipients and wording as the DGePay ones
 * (DgepayGateway::sendPaymentSms): only customers, never admin / manager accounts. A problem here never affects the
 * payment.
 */
class BkashPaymentNotice
{
    /** @param \Illuminate\Support\Collection $subscriptions the subscriptions of the payment, the first one is the main */
    public function send(BkashPayment $payment, $subscriptions): void
    {
        try {
            $payer = optional($subscriptions->first())->user;
            $device = optional(optional($subscriptions->first())->order)->entity;

            $smsUsers = CustomerSmsRecipients::forDevice($device);
            $pushUsers = CustomerSmsRecipients::customersForDevice($device);

            if ($smsUsers->isEmpty()) {
                $smsUsers = CustomerSmsRecipients::filter([$payer]);
            }
            if ($pushUsers->isEmpty() && CustomerSmsRecipients::isCustomer($payer)) {
                $pushUsers = collect([$payer]);
            }

            $text = $this->text($payment, $subscriptions);

            foreach ($pushUsers as $user) {
                $this->push($user, $payment, $text);
            }
            foreach ($smsUsers as $user) {
                $this->sms($user, $payment, $text);
            }
        } catch (\Throwable $e) {
            Log::error('bKash: payment notice failed', ['transaction_id' => $payment->transaction_id, 'error' => $e->getMessage()]);
        }
    }

    private function push($user, BkashPayment $payment, string $text): void
    {
        try {
            if (Cache::add('payment_push_sent_' . $payment->transaction_id . '_' . $user->id, 1, now()->addDays(7))) {
                app(FcmService::class)->send($user, 'Payment Confirmed', $text, [
                    'type'           => 'bill_payment',
                    'transaction_id' => $payment->transaction_id,
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('bKash: payment push failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
        }
    }

    private function sms($user, BkashPayment $payment, string $text): void
    {
        try {
            $manager = new SMSGatewayManager();
            $system = settings('sms_gateway');

            if ($user->canSendSMS()) {
                $manager->loadSender($user)->send($user->phone_number, $text);
            } elseif (!empty($system) && !empty($system['enabled'])) {
                $manager->loadSender($user, $system)->send($user->phone_number, $text);
            } else {
                Log::warning('bKash: payment SMS not sent - system SMS gateway is not enabled', ['user_id' => $user->id]);
            }
        } catch (\Throwable $e) {
            Log::error('bKash: payment SMS failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
        }
    }

    /** "MotoTrack: Payment of Tk 500 received. Car (DHA 15-4717) is active until 18 Nov 2026. Ref: CK123ABC. Thank you." */
    private function text(BkashPayment $payment, $subscriptions): string
    {
        $devices = $subscriptions->map(function ($subscription) {
            $order = optional($subscription->fresh(['order']))->order;

            return $order && $order->entity_type === 'device' ? $order->entity : null;
        })->filter()->values();

        $amount = rtrim(rtrim(number_format((float) $payment->amount, 2, '.', ''), '0'), '.');
        $text = "MotoTrack: Payment of Tk {$amount} received. ";

        if ($devices->count() === 1) {
            $device = $devices->first();
            $vehicle = trim((string) $device->name);
            $plate = trim((string) $device->plate_number);

            if ($plate !== '' && strcasecmp($plate, $vehicle) !== 0) {
                $vehicle .= " ({$plate})";
            }

            $until = $device->expiration_date && strpos((string) $device->expiration_date, '0000') !== 0
                ? ' until ' . \Carbon\Carbon::parse($device->expiration_date, config('app.timezone'))->setTimezone('Asia/Dhaka')->format('d M Y')
                : '';
            $text .= "{$vehicle} is active{$until}. ";
        } elseif ($devices->count() > 1) {
            $text .= $devices->count() . ' vehicles are active again. ';
        } else {
            $text .= 'Your plan is active. ';
        }

        return CustomerSmsText::clean($text . "Ref: {$payment->trx_id}. Thank you.");
    }
}
