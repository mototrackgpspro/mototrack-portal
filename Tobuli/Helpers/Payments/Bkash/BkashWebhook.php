<?php

namespace Tobuli\Helpers\Payments\Bkash;

use Illuminate\Support\Facades\Log;

/**
 * MotoTrack: reads the notifications bKash sends to POST /payments/bkash/webhook after a payment (bKash support switches
 * them on for an address). They come through Amazon SNS and are signed with an Amazon certificate.
 *
 * Any Amazon customer can sign such a message, so a notification only tells WHICH payment to look at. Whether it is paid
 * is always asked at bKash (see BkashGateway::webhook).
 */
class BkashWebhook
{
    const AMAZON_HOST = '/^sns\.[a-z0-9\-]{3,}\.amazonaws\.com$/';

    /**
     * @param string $body the raw request body
     * @return string|null our invoice number of the payment, null when the message is not a valid payment notification
     */
    public function invoiceFrom(string $body): ?string
    {
        $message = json_decode($body, true);

        if (!is_array($message) || !$this->isSigned($message)) {
            Log::warning('bKash webhook: not signed by Amazon, ignored');

            return null;
        }

        // the first message to a new address: open the link in it, then bKash starts sending
        if ($message['Type'] === 'SubscriptionConfirmation') {
            $isOpened = $this->isAmazonUrl($message['SubscribeURL'] ?? '') && $this->get($message['SubscribeURL']) !== null;
            Log::info('bKash webhook: address ' . ($isOpened ? 'confirmed' : 'NOT confirmed'));

            return null;
        }

        $payment = json_decode((string) ($message['Message'] ?? ''), true);
        $invoice = is_array($payment) ? ($payment['merchantInvoiceNumber'] ?? null) : null;

        return is_string($invoice) && $invoice !== '' ? $invoice : null;
    }

    private function isSigned(array $message): bool
    {
        foreach (['Type', 'MessageId', 'TopicArn', 'Timestamp', 'Message', 'Signature', 'SigningCertURL'] as $name) {
            if (!isset($message[$name]) || !is_string($message[$name])) {
                return false;
            }
        }

        if (!$this->isAmazonUrl($message['SigningCertURL']) || substr($message['SigningCertURL'], -4) !== '.pem') {
            return false;
        }

        $certificate = $this->get($message['SigningCertURL']);
        $publicKey = $certificate ? openssl_pkey_get_public($certificate) : false;

        if (!$publicKey) {
            return false;
        }

        // the signed text: these fields in this order (Amazon's rule for each type of message)
        $fields = $message['Type'] === 'Notification'
            ? ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type']
            : ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'];
        $text = '';

        foreach ($fields as $name) {
            if (isset($message[$name]) && is_string($message[$name])) {
                $text .= $name . "\n" . $message[$name] . "\n";
            }
        }

        $method = ($message['SignatureVersion'] ?? '1') === '2' ? OPENSSL_ALGO_SHA256 : OPENSSL_ALGO_SHA1;

        return openssl_verify($text, (string) base64_decode($message['Signature']), $publicKey, $method) === 1;
    }

    private function isAmazonUrl(string $url): bool
    {
        $parts = parse_url($url);

        return ($parts['scheme'] ?? '') === 'https' && !isset($parts['port']) && !isset($parts['user'])
            && preg_match(self::AMAZON_HOST, $parts['host'] ?? '') === 1;
    }

    protected function get(string $url): ?string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 10,
        ]);
        $answer = curl_exec($ch);

        return is_string($answer) && (int) curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200 ? $answer : null;
    }
}
