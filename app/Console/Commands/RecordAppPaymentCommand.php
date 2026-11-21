<?php

namespace App\Console\Commands;

use App\Http\Controllers\Api\V1\IpnController;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Tobuli\Entities\DevicePlan;
use Tobuli\Entities\User;
use Tobuli\Helpers\Payments\Gateways\DgepayGateway;

/**
 * MotoTrack: record an app payment (MOTO-APP-...) that was paid at DGePay but never recorded, because the app's
 * POST /api/ipn was refused. Runs exactly the same code as a successful /api/ipn call (IpnController::confirm), so:
 *  - DGePay is asked again: only a successful payment is recorded, and the paid amount must cover it
 *  - the vehicles are renewed, the payment SMS is sent, it shows in the Payment report ("mobile_ipn")
 *  - MyTeam gets it through its normal payment sync (api/webhooks/amar-team/payments), once
 *  - running it twice does nothing the second time ("Payment already recorded") - no duplicates
 *
 *   php artisan payments:record-app MOTO-APP-1795236089718-dfee01 --user=123 --devices=456 --plan=2 --dry-run
 *   php artisan payments:record-app MOTO-APP-1795236089718-dfee01 --user=123 --devices=456 --plan=2
 *   (several vehicles: --devices=456,457)
 */
class RecordAppPaymentCommand extends Command
{
    protected $signature = 'payments:record-app
        {transaction_id : the MOTO-APP-... id}
        {--user= : the customer user id who paid}
        {--devices= : vehicle (device) ids, comma separated}
        {--plan= : device plan id}
        {--amount= : amount to record (default: the amount DGePay says was paid)}
        {--dry-run : only check and show, record nothing}';

    protected $description = 'Record an app (MOTO-APP) DGePay payment that the app failed to confirm';

    public function handle(): int
    {
        $txn = trim((string) $this->argument('transaction_id'));
        if (strpos($txn, 'MOTO-APP-') !== 0) {
            $this->error('Only app payments (MOTO-APP-...) can be recorded with this command.');
            return self::FAILURE;
        }

        $user = User::find((int) $this->option('user'));
        if (!$user) {
            $this->error('User not found (--user).');
            return self::FAILURE;
        }

        $deviceIds = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) $this->option('devices'))))));
        if (!$deviceIds) {
            $this->error('Give the vehicle ids (--devices=1,2).');
            return self::FAILURE;
        }

        $plan = DevicePlan::find((int) $this->option('plan'));
        if (!$plan) {
            $this->error('Plan not found (--plan).');
            return self::FAILURE;
        }

        // what DGePay says about the payment
        $remote = $this->dgepay($txn);
        if (!$remote) {
            $this->error('Could not ask DGePay about this transaction. Try again.');
            return self::FAILURE;
        }
        $this->line("DGePay: status {$remote['status']}, paid " . ($remote['amount'] ?? '?'));

        $amount = $this->option('amount') !== null ? (float) $this->option('amount') : (float) ($remote['amount'] ?? 0);
        if ($amount <= 0) {
            $this->error('No amount (DGePay did not report it; give --amount).');
            return self::FAILURE;
        }

        $devices = $user->accessibleDevices()->whereIn('devices.id', $deviceIds)->get(['devices.id', 'devices.name', 'devices.plate_number', 'devices.expiration_date']);
        $this->line("Customer: #{$user->id} {$user->username} {$user->phone_number}");
        $this->line("Plan: #{$plan->id} {$plan->title} ({$plan->price} per vehicle per period)");
        foreach ($devices as $d) {
            $this->line("  vehicle #{$d->id} {$d->name} {$d->plate_number}  expires {$d->expiration_date}");
        }
        $missing = array_diff($deviceIds, $devices->pluck('id')->map('intval')->all());
        if ($missing) {
            $this->error('Not this customer\'s vehicles: ' . implode(', ', $missing));
            return self::FAILURE;
        }
        $periodPrice = (float) $plan->price * count($deviceIds);
        $periods = $periodPrice > 0 ? (int) floor(round($amount / $periodPrice, 6)) : 1;
        $this->line("Amount {$amount} = {$periods} period(s) x " . count($deviceIds) . " vehicle(s)");

        if ($this->option('dry-run')) {
            $this->info('Dry run: nothing recorded. Run again without --dry-run to record it.');
            return self::SUCCESS;
        }

        // the same request the app sends to POST /api/ipn, handled by the same controller as that user
        \Auth::setUser($user);
        if (function_exists('setActingUser')) setActingUser($user);

        $request = Request::create('/api/ipn', 'POST', [
            'device_ids'     => $deviceIds,
            'plan_id'        => $plan->id,
            'amount'         => $amount,
            'transaction_id' => $txn,
        ]);
        app()->instance('request', $request);

        $controller = app(IpnController::class);
        (function ($user) { $this->user = $user; })->call($controller, $user);

        $response = $controller->confirm($request);
        $body = json_decode($response->getContent(), true);

        $this->line(json_encode($body, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        if (($body['status'] ?? 0) == 1) {
            \Log::info('payments:record-app: recorded by hand', ['transaction_id' => $txn, 'user_id' => $user->id, 'device_ids' => $deviceIds, 'plan_id' => $plan->id, 'amount' => $amount]);
            $this->info('Done.');
            return self::SUCCESS;
        }

        $this->error('Not recorded (see the message above).');
        return self::FAILURE;
    }

    private function dgepay(string $txn): ?array
    {
        try {
            $gateway = new DgepayGateway();
            $method = new \ReflectionMethod($gateway, 'checkTransaction');

            return $method->invoke($gateway, $txn);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
            return null;
        }
    }
}
