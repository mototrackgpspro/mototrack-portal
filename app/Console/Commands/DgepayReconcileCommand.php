<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Tobuli\Entities\Subscription;
use Tobuli\Helpers\Payments\Gateways\DgepayGateway;

/**
 * Safety net for DGePay: finds unpaid DGePay orders from the last few days, asks DGePay for
 * their real status (check_transaction_status) and activates the ones that were paid.
 * Covers customers who closed the browser before returning to MotoTrack.
 *
 *   php artisan dgepay:reconcile              (last 3 days)
 *   php artisan dgepay:reconcile --days=7
 *   php artisan dgepay:reconcile --txn=MOTO-123-abc
 */
class DgepayReconcileCommand extends Command
{
    protected $signature = 'dgepay:reconcile {--days=3} {--txn= : Check one transaction id}';

    protected $description = 'Activate DGePay payments that were paid but not confirmed by the callback';

    public function handle()
    {
        $query = Subscription::where('gateway', 'dgepay')
            ->where('gateway_id', 'not like', '%-D%') // linked devices are handled with their main payment
            ->whereHas('order', function ($q) {
                $q->whereNull('paid_at');
            })
            ->with('order');

        if ($txn = $this->option('txn')) {
            $query->where('gateway_id', $txn);
        } else {
            $query->where('created_at', '>=', now()->subDays(max(1, (int) $this->option('days'))));
        }

        $subscriptions = $query->orderBy('id')->get();

        $this->line('Pending DGePay payments: ' . $subscriptions->count());

        $gateway = new DgepayGateway();
        $activated = 0;

        // unpaid orders older than 2 hours are re-checked every 30 minutes instead of every 5 (fewer DGePay logins)
        $fullPass = $this->option('txn') || ((int) now()->format('i')) % 30 < 5;

        foreach ($subscriptions as $subscription) {
            if (!$fullPass && $subscription->created_at < now()->subHours(2)) {
                continue;
            }

            try {
                $paid = $gateway->reconcile($subscription);
                $this->line(sprintf('%s  order #%d  %s', $subscription->gateway_id, $subscription->order_id, $paid ? 'PAID -> activated' : 'not paid'));
                $activated += $paid ? 1 : 0;
            } catch (\Throwable $e) {
                $this->error($subscription->gateway_id . ': ' . $e->getMessage());
            }
        }

        $this->info("Activated: {$activated}");

        return 0;
    }
}
