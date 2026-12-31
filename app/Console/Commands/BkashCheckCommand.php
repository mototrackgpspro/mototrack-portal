<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Tobuli\Helpers\Payments\Bkash\BkashClient;

/**
 * Checks the saved bKash keys and starts a Tk 1 payment that belongs to no order.
 * Sandbox only. Nothing is paid or renewed.
 *
 *   php artisan bkash:check
 */
class BkashCheckCommand extends Command
{
    protected $signature = 'bkash:check';

    protected $description = 'Check the bKash sandbox keys';

    public function handle()
    {
        $client = BkashClient::fromSettings();

        if (!$client->isConfigured()) {
            $this->error('The bKash keys are not complete. Fill them in on Admin > Billing > Payment gateways.');

            return 1;
        }

        if (!$client->isSandbox()) {
            $this->error('The environment is "live". This check only runs in sandbox.');

            return 1;
        }

        foreach ($client->keyLengths() as $name => $length) {
            $this->line(sprintf('%-11s %d characters', $name, $length));
        }

        if (!$client->isVerified()) {
            $this->error('bKash has not accepted these keys yet. Save them on Admin > Billing > Payment gateways: that checks them.');

            return 1;
        }

        $this->line('API version ' . $client->version());

        $answer = $client->createPayment(1, 'CHECK-' . uniqid(), 'check', route('bkash.return'));

        if (empty($answer['bkashURL'])) {
            $this->error('bKash did not start a payment: ' . ($answer['statusMessage'] ?? ($answer['errorMessage'] ?? 'no answer (see storage/logs)')));

            return 1;
        }

        $this->info('The keys work. bKash started payment ' . $answer['paymentID']);

        return 0;
    }
}
