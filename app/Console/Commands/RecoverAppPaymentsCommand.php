<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tobuli\Entities\DevicePlan;
use Tobuli\Entities\User;
use Tobuli\Helpers\Payments\Gateways\DgepayGateway;

/**
 * MotoTrack: finds every app payment (MOTO-APP-...) that DGePay reported but the portal never recorded
 * (the app's POST /api/ipn was refused), checks each one with DGePay and records it.
 *
 * Where the payments come from (storage/logs/laravel*.log of the last --days days):
 *  - "DgepayGateway: IPN received"            DGePay's own notice: every app payment, but no customer / vehicle
 *  - "IpnController: request refused (422)"   the app's refused confirm: the customer and what the app sent
 *
 * For each payment not recorded yet:
 *  1. DGePay must say it is paid (status success) - the paid amount comes from DGePay, never from the app
 *  2. customer = the user of the refused app request
 *     vehicles = the ids the app sent (any of device_ids / device_id / deviceId / ...), otherwise the customer's
 *                only vehicle when he has exactly one
 *     plan     = the plan id the app sent, otherwise the vehicles' current plan, otherwise the only plan of the
 *                customer whose price fits the amount
 *  3. recorded with payments:record-app (the same code as a successful /api/ipn call): vehicles renewed, SMS, report,
 *     MyTeam through its payment sync. Already recorded = skipped, so it never makes a duplicate.
 * Anything it cannot work out safely is listed as "needs manual" and left alone.
 *
 *   php artisan payments:recover-app --dry-run          # show everything, record nothing
 *   php artisan payments:recover-app                    # record what is safe to record
 *   php artisan payments:recover-app --days=30 --dry-run
 */
class RecoverAppPaymentsCommand extends Command
{
    protected $signature = 'payments:recover-app
        {--days=7 : how many days of logs to look through}
        {--dry-run : only show what would be done}';

    protected $description = 'Find app (MOTO-APP) DGePay payments that were paid but not recorded, and record them';

    public function handle(): int
    {
        $dry  = (bool) $this->option('dry-run');
        $days = max(1, (int) $this->option('days'));

        [$seen, $refused] = $this->readLogs($days);

        if (!$seen && !$refused) {
            $this->info("No app payments in the logs of the last {$days} day(s).");
            return self::SUCCESS;
        }

        $txns = array_unique(array_merge(array_keys($seen), array_keys($refused)));
        sort($txns);

        $recorded = DB::table('subscriptions')->whereIn('gateway_id', $txns)->pluck('gateway_id')->flip()->all();

        $rows = [];
        $counts = ['already' => 0, 'record' => 0, 'manual' => 0, 'unpaid' => 0, 'failed' => 0];

        foreach ($txns as $txn) {
            $time = $seen[$txn] ?? ($refused[$txn]['time'] ?? '');

            if (isset($recorded[$txn])) {
                $counts['already']++;
                $rows[] = [$txn, $time, '', '', '', '', 'already recorded'];
                continue;
            }

            $remote = $this->dgepay($txn);
            if ($remote === null) {
                $counts['failed']++;
                $rows[] = [$txn, $time, '', '', '', '', 'DGePay did not answer - try again'];
                continue;
            }
            if (!$remote['paid']) {
                $counts['unpaid']++;
                $rows[] = [$txn, $time, $remote['amount'] ?? '', '', '', '', 'not paid at DGePay (status ' . $remote['status'] . ')'];
                continue;
            }

            $amount = (float) ($remote['amount'] ?? 0);
            [$user, $deviceIds, $plan, $why] = $this->resolve($refused[$txn] ?? null, $amount);

            $who     = $user ? "#{$user->id} " . ($user->phone_number ?: $user->username) : '?';
            $devText = $deviceIds ? implode(',', $deviceIds) : '?';
            $planTxt = $plan ? "#{$plan->id} {$plan->title}" : '?';

            if ($why) {
                $counts['manual']++;
                $rows[] = [$txn, $time, $amount, $who, $devText, $planTxt, 'NEEDS MANUAL: ' . $why];
                continue;
            }

            if ($dry) {
                $counts['record']++;
                $rows[] = [$txn, $time, $amount, $who, $devText, $planTxt, 'would record'];
                continue;
            }

            $exit = Artisan::call('payments:record-app', [
                'transaction_id' => $txn,
                '--user'    => $user->id,
                '--devices' => implode(',', $deviceIds),
                '--plan'    => $plan->id,
            ]);

            if ($exit === 0) {
                $counts['record']++;
                $rows[] = [$txn, $time, $amount, $who, $devText, $planTxt, 'RECORDED'];
            } else {
                $counts['failed']++;
                $out = trim(Artisan::output());
                $rows[] = [$txn, $time, $amount, $who, $devText, $planTxt, 'FAILED: ' . mb_substr(preg_replace('/\s+/', ' ', $out), -160)];
                \Log::error('payments:recover-app: record failed', ['transaction_id' => $txn, 'output' => $out]);
            }
        }

        // Server Status / SMS alert: paid app payments that are still not recorded (cleared once they are)
        if (!$dry) {
            $open = array_values(array_filter($rows, function ($r) {
                return strpos($r[6], 'NEEDS MANUAL') === 0 || strpos($r[6], 'FAILED') === 0;
            }));
            $dir = storage_path('app/monitor');
            if (!is_dir($dir)) @mkdir($dir, 0775, true);
            @file_put_contents($dir . '/app_payments_unrecorded.json', json_encode([
                'generated_ts' => time(),
                'items' => array_map(function ($r) {
                    return ['transaction' => $r[0], 'time' => $r[1], 'amount' => $r[2], 'reason' => $r[6]];
                }, $open),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }

        $this->table(['Transaction', 'Time', 'Paid', 'Customer', 'Vehicles', 'Plan', 'Result'], $rows);
        $this->line(sprintf(
            '%s: %d already recorded, %d %s, %d need manual, %d not paid, %d failed/no answer.',
            $dry ? 'Dry run' : 'Done',
            $counts['already'], $counts['record'], $dry ? 'would be recorded' : 'recorded',
            $counts['manual'], $counts['unpaid'], $counts['failed']
        ));
        if ($counts['manual']) {
            $this->line('Needs manual: php artisan payments:record-app <transaction> --user=<id> --devices=<ids> --plan=<id> --dry-run');
        }

        return self::SUCCESS;
    }

    /**
     * [txn => time] of DGePay notices, and [txn => [time, user_id, input]] of refused app confirms.
     */
    private function readLogs(int $days): array
    {
        $since = time() - $days * 86400;
        $seen = [];
        $refused = [];

        $files = glob(storage_path('logs/laravel*.log')) ?: [];
        foreach ($files as $file) {
            if (@filemtime($file) < $since) continue;

            $fh = @fopen($file, 'r');
            if (!$fh) continue;

            while (($line = fgets($fh)) !== false) {
                $isSeen    = strpos($line, 'DgepayGateway: IPN received') !== false;
                $isRefused = !$isSeen && strpos($line, 'IpnController: request refused (422)') !== false;
                if (!$isSeen && !$isRefused) continue;

                $time = preg_match('/^\[([0-9: -]{19})\]/', $line, $m) ? $m[1] : '';
                if ($time && strtotime($time) < $since) continue;

                $json = trim(substr($line, strpos($line, '{') ?: 0));
                $json = preg_replace('/\s*\[\]$/', '', $json);   // monolog's empty "extra"
                $ctx  = json_decode($json, true);
                if (!is_array($ctx)) continue;

                if ($isSeen) {
                    $txn = (string) ($ctx['unique_txn_id'] ?? '');
                    if (strpos($txn, 'MOTO-APP-') === 0 && !isset($seen[$txn])) $seen[$txn] = $time;
                    continue;
                }

                $input = is_array($ctx['input'] ?? null) ? $ctx['input'] : [];
                if (!$input && !empty($ctx['content'])) {
                    $decoded = json_decode((string) $ctx['content'], true);
                    if (is_array($decoded)) {
                        $input = $decoded;
                    } else {
                        parse_str((string) $ctx['content'], $input);
                    }
                }
                $txn = trim((string) ($input['transaction_id'] ?? $input['transactionId'] ?? $input['unique_txn_id'] ?? ''));
                if (strpos($txn, 'MOTO-APP-') !== 0) continue;

                // keep the latest refused request of each payment
                $refused[$txn] = ['time' => $time, 'user_id' => (int) ($ctx['user_id'] ?? 0), 'input' => $input];
            }
            fclose($fh);
        }

        return [$seen, $refused];
    }

    /** [user, device ids, plan, reason it can't be done or null] */
    private function resolve(?array $refused, float $amount): array
    {
        if (!$refused || !$refused['user_id']) {
            return [null, [], null, 'customer unknown (the app\'s confirm was not logged)'];
        }

        $user = User::find($refused['user_id']);
        if (!$user) {
            return [null, [], null, "user #{$refused['user_id']} not found"];
        }

        $input = $refused['input'];
        $owned = $user->accessibleDevices()->with('plans')->get();

        // vehicles: what the app sent (whatever the field is called), only this customer's vehicles
        $sent = [];
        foreach (['device_ids', 'device_id', 'deviceIds', 'deviceId', 'devices', 'device', 'vehicle_ids', 'vehicle_id', 'ids', 'id'] as $key) {
            if (array_key_exists($key, $input)) {
                $sent = array_merge($sent, $this->ids($input[$key]));
            }
        }
        $sent = array_values(array_unique($sent));
        $deviceIds = array_values(array_intersect($sent, $owned->pluck('id')->map('intval')->all()));

        if ($sent && count($deviceIds) !== count($sent)) {
            return [$user, $sent, null, 'the app sent vehicles that are not this customer\'s'];
        }
        if (!$deviceIds) {
            if ($owned->count() !== 1) {
                return [$user, [], null, 'vehicles unknown (customer has ' . $owned->count() . ' vehicles)'];
            }
            $deviceIds = [(int) $owned->first()->id];
        }
        $devices = $owned->whereIn('id', $deviceIds);

        // plan: what the app sent, else the vehicles' plan, else the one plan whose price fits the amount
        $plan = null;
        foreach (['plan_id', 'planId', 'plan'] as $key) {
            $id = isset($input[$key]) && is_scalar($input[$key]) ? (int) $input[$key] : 0;
            if ($id && ($plan = DevicePlan::find($id))) break;
        }
        if (!$plan) {
            $planIds = $devices->map(function ($d) { return optional($d->plans->first())->id; })->filter()->unique();
            if ($planIds->count() === 1) {
                $plan = DevicePlan::find($planIds->first());
            }
        }
        if (!$plan) {
            $fits = DevicePlan::active()->forUser($user)->get()->filter(function ($p) use ($amount, $deviceIds) {
                $period = (float) $p->price * count($deviceIds);
                return $period > 0 && $amount + 0.01 >= $period && abs($amount / $period - round($amount / $period)) < 0.001;
            });
            if ($fits->count() === 1) {
                $plan = $fits->first();
            }
        }
        if (!$plan) {
            return [$user, $deviceIds, null, 'plan unknown'];
        }

        $period = (float) $plan->price * count($deviceIds);
        if ($period > 0 && $amount + 0.01 < $period) {
            return [$user, $deviceIds, $plan, "paid {$amount} is less than {$period} (plan price x vehicles)"];
        }

        return [$user, $deviceIds, $plan, null];
    }

    private function ids($value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = $decoded !== null ? $decoded : explode(',', $value);
        }
        if (!is_array($value)) {
            $value = [$value];
        }
        $out = [];
        array_walk_recursive($value, function ($v) use (&$out) {
            if (!is_scalar($v)) return;
            $v = trim((string) $v, " \t\n\r\0\x0B[]\"'");
            if ($v !== '' && ctype_digit($v) && (int) $v > 0) $out[] = (int) $v;
        });
        return $out;
    }

    /** ['paid' => bool, 'status' => .., 'amount' => ..] or null when DGePay did not answer */
    private function dgepay(string $txn): ?array
    {
        try {
            $gateway = new DgepayGateway();
            $check = new \ReflectionMethod($gateway, 'checkTransaction');
            $isOk  = new \ReflectionMethod($gateway, 'isSuccessStatus');

            $r = $check->invoke($gateway, $txn);
            if (!is_array($r)) return null;

            return ['paid' => (bool) $isOk->invoke($gateway, $r['status'] ?? null), 'status' => $r['status'] ?? null, 'amount' => $r['amount'] ?? null];
        } catch (\Throwable $e) {
            return null;
        }
    }
}
