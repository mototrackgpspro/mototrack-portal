<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Tobuli\Entities\BkashPayment;
use Tobuli\Helpers\Payments\Gateways\BkashGateway;

/**
 * Safety net for bKash (like dgepay:reconcile):
 *  - payments bKash took but whose vehicles are not all renewed: tries the renewal again
 *  - payments not known as paid: asks bKash again (its payment page lives 24 hours, so 2 days back is enough)
 *
 *   php artisan bkash:reconcile
 *   php artisan bkash:reconcile --txn=MOTO-123-abc
 */
class BkashReconcileCommand extends Command
{
    protected $signature = 'bkash:reconcile {--txn= : Check one transaction id}';

    protected $description = 'Finish bKash payments that were paid but not renewed';

    public function handle()
    {
        $query = BkashPayment::query()->whereNotNull('payment_id');

        if ($txn = $this->option('txn')) {
            $query->where('transaction_id', $txn);
        } else {
            $query->where(function ($query) {
                $query->where('status', 'paid')->orWhere(function ($query) {
                    $query->whereIn('status', BkashPayment::UNPAID)->where('created_at', '>=', now()->subDays(2));
                });
            });
        }

        // unpaid ones older than 2 hours: every 30 minutes instead of every 5
        $fullPass = $txn || ((int) now()->format('i')) % 30 < 5;
        $gateway = new BkashGateway();

        foreach ($query->orderBy('id')->get() as $payment) {
            if (!$fullPass && $payment->status !== 'paid' && $payment->created_at < now()->subHours(2)) {
                continue;
            }

            try {
                $gateway->finish($payment, false);
                $this->line($payment->transaction_id . '  ' . $payment->fresh()->status);
            } catch (\Throwable $e) {
                $this->error($payment->transaction_id . ': ' . $e->getMessage());
            }
        }

        return 0;
    }
}
