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
 * Only a customer the server KNOWS paid is ever recorded: the logged-in customer of the app's own (refused) confirm,
 * or the customer the app put into the payment itself (DGePay metadata "mt1-u..-p..-q..-d..", MotoTrack Pro 3.0.9+).
 * Old payments (before SKIP_UNKNOWN_BEFORE) whose customer is not known are skipped and not alerted.
 * When the app never said who paid (closed app, or before refused requests were logged) the nginx access log is used
 * only to SUGGEST the likely customer (see matchFromAccessLog); that is never recorded automatically, so a payment
 * can never renew another customer's vehicles. Everything not recorded is shown on Server Status (and SMS alert).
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

    /**
     * App payments seen before this (portal time) whose customer is not known for certain are skipped, not alerted:
     * they were made before the app sent the customer with the payment and before refused confirms were logged.
     */
    const SKIP_UNKNOWN_BEFORE = '2026-11-21 14:00:00';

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

        // payments the app never confirmed: search the access log for all of them in one pass
        $windows = [];
        foreach ($txns as $txn) {
            if (isset($recorded[$txn]) || !empty($refused[$txn]['user_id'])) continue;
            $w = $this->window($txn, $seen[$txn] ?? ($refused[$txn]['time'] ?? ''));
            if ($w) $windows[$txn] = $w;
        }
        $this->prefetchAccessLog($windows);

        $rows = [];
        $counts = ['already' => 0, 'record' => 0, 'manual' => 0, 'unpaid' => 0, 'failed' => 0, 'skipped' => 0];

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

            // MotoTrack: authenticated intent saved in shared Redis by IpnController::confirm() before calling DGePay
            // (covers temporary DGePay outages / 502 / 503 / timeouts across both web servers with 100% certainty).
            if (!$user) {
                try {
                    $intent = \Illuminate\Support\Facades\Cache::get('app_payment_intent:' . $txn);
                    if (is_array($intent) && !empty($intent['user_id'])) {
                        $intentInfo = [
                            'user_id' => (int) $intent['user_id'],
                            'input'   => [
                                'device_ids' => $intent['device_ids'] ?? [],
                                'plan_id'    => $intent['plan_id'] ?? null,
                                'amount'     => $intent['amount'] ?? $amount,
                            ],
                        ];
                        [$user, $deviceIds, $plan, $why] = $this->resolve($intentInfo, $amount);
                    }
                } catch (\Throwable $e) {
                    // fall through
                }
            }

            // the app put the customer / plan / vehicles into the payment itself (DGePay metadata, app 3.0.9+):
            // certain, even when the app was closed before it could confirm
            if (!$user) {
                $fromMeta = $this->fromMetadata($remote['metadata'] ?? []);
                if ($fromMeta) {
                    [$user, $deviceIds, $plan, $why] = $fromMeta;
                }
            }

            // old payment (before the app sent the customer with it, and before refused confirms were logged): no way
            // to know the customer for certain - skipped, not alerted
            if (!$user && $time !== '' && $time < self::SKIP_UNKNOWN_BEFORE) {
                $counts['skipped']++;
                $rows[] = [$txn, $time, $amount, '?', '?', '?', 'skipped: old payment without customer data'];
                continue;
            }

            // the app never said who paid (app closed, or before the confirm was logged): the access log can only
            // SUGGEST who it probably was. A guess is NEVER recorded - a payment must not renew another customer's
            // vehicles - so it is shown on Server Status with the command to record it once checked.
            if (!$user) {
                [$user, $deviceIds, $plan, $why] = $this->matchFromAccessLog($txn, $time, $amount);
                if ($user && !$why) {
                    $why = "likely customer #{$user->id} ({$user->phone_number}) from app activity - NOT recorded, confirm the payer "
                        . "(DGePay panel: payer phone) then: php artisan payments:record-app {$txn} --user={$user->id} --devices="
                        . implode(',', $deviceIds) . " --plan={$plan->id}";
                }
            }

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
            '%s: %d already recorded, %d %s, %d need manual, %d not paid, %d failed/no answer, %d old skipped.',
            $dry ? 'Dry run' : 'Done',
            $counts['already'], $counts['record'], $dry ? 'would be recorded' : 'recorded',
            $counts['manual'], $counts['unpaid'], $counts['failed'], $counts['skipped']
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

    /**
     * Finds who paid from the nginx access log. The app's payment screen reloads the plan list (/device-plans) every
     * time it opens, right before the payment starts, and loads /reports/payment-report; opened from a vehicle's page
     * it first loads /vehicle-details?vehicle_id=X. All carry the customer's user_api_hash in the URL.
     * Gives a SUGGESTION only (never recorded automatically) when exactly ONE customer passes both checks:
     *  - had the payment screen open around the payment (the plan list loaded in the 5 minutes before it started
     *    counts first; only if nobody did, the wider 15 minutes), and
     *  - exactly ONE way of their vehicles x an active plan offered to them x 1-12 periods gives the paid amount:
     *    the vehicle whose page the screen was opened from, or all their vehicles (the app's default).
     * Anything else stays "needs manual" with the reason. Each payment's log search is done once and kept.
     */
    private function matchFromAccessLog(string $txn, string $seenAt, float $amount): array
    {
        $none = function ($why) { return [null, [], null, $why]; };

        $window = $this->window($txn, $seenAt);
        if (!$window) {
            return $none('customer unknown');
        }
        [$from, $to, $started] = $window;

        $activity = $this->accessLogActivity($txn, $from, $to);
        if ($activity === null) {
            return $none('customer unknown (nginx access log not readable for this user - see NGINX_ACCESS_LOGS)');
        }
        if (!$activity) {
            return $none('customer unknown (no app opened the payment screen at that time)');
        }

        // strongest signal first: the plan list loaded just before the payment started
        $tight = array_keys(array_filter($activity, function ($a) use ($started) {
            foreach ($a['plans_ts'] ?? [] as $ts) {
                if ($ts >= $started - 300 && $ts <= $started + 30) return true;
            }
            return false;
        }));
        $pool = $tight ?: array_keys($activity);

        // then the amount: only a customer whose vehicles x plan add up to it can be the payer
        $fits = [];
        foreach ($pool as $uid) {
            $user = User::find($uid);
            if (!$user) continue;
            $options = $this->optionsFor($user, $activity[$uid]['vehicles'] ?? [], $amount);
            if (count($options) === 1) {
                $fits[$uid] = [$user, $options[0]];
            }
        }

        if (count($fits) === 1) {
            [$user, [$plan, $deviceIds]] = reset($fits);
            return [$user, array_map('intval', $deviceIds), $plan, null];
        }

        $who = 'users ' . implode(', ', $pool);
        return $none(count($fits) > 1
            ? 'customer not certain: ' . count($fits) . ' customers fit ' . $amount . ' (users ' . implode(', ', array_keys($fits)) . ')'
            : 'customer unknown: nobody of ' . count($pool) . ' with the payment screen open (' . $who . ') has vehicles + plan adding up to ' . $amount);
    }

    /**
     * The ways this customer's payment could add up to $amount: [[plan, vehicle ids], ...].
     * Choices: the vehicle whose page the payment screen was opened from, or all their vehicles.
     */
    private function optionsFor(User $user, array $openedVehicles, float $amount): array
    {
        $owned = $user->accessibleDevices()->with('plans')->get();
        $ownedIds = $owned->pluck('id')->map('intval')->all();
        $opened = array_values(array_intersect($openedVehicles, $ownedIds));
        $opened = $opened ? [end($opened)] : [];

        $choices = [$ownedIds];
        if ($opened && $opened !== $ownedIds) {
            $choices[] = $opened;
        }

        $options = [];
        foreach (DevicePlan::active()->forUser($user)->get() as $p) {
            if ((float) $p->price <= 0) continue;
            $units = $amount / (float) $p->price;                 // vehicles x periods
            if (abs($units - round($units)) > 0.001) continue;
            $units = (int) round($units);
            foreach ($choices as $choice) {
                $n = count($choice);
                if ($n > 0 && $units % $n === 0 && $units / $n >= 1 && $units / $n <= 12) {
                    $options[] = [$p, $choice];
                }
            }
        }

        // several fit: keep the ones whose vehicles are already on that plan (a vehicle renews with its own plan)
        if (count($options) > 1) {
            $onOwnPlan = array_values(array_filter($options, function ($o) use ($owned) {
                $current = $owned->whereIn('id', $o[1])->map(function ($d) { return optional($d->plans->first())->id; })->filter()->unique();
                return $current->count() === 1 && (int) $current->first() === (int) $o[0]->id;
            }));
            if ($onOwnPlan) {
                $options = $onOwnPlan;
            }
        }

        return $options;
    }

    /** [from, to, started] unix times for a payment, or null */
    private function window(string $txn, string $seenAt): ?array
    {
        if (!preg_match('/^MOTO-APP-(\d{13})-/', $txn, $m)) {
            return null;
        }
        $started = (int) floor((int) $m[1] / 1000);              // the app's clock when the payment started
        $seen    = $seenAt ? (int) strtotime($seenAt) : 0;        // when DGePay told us (server clock)
        if (!$seen || abs($seen - $started) > 7200) {
            $started = $seen ? $seen - 120 : $started;            // phone clock is off: trust the server time
        }

        return [$started - 900, max($started, $seen) + 60, $started];
    }

    /** txn => activity found by prefetchAccessLog() in this run */
    private $prefetched = [];

    /** cache key of a payment's log search (changed when what is kept changes) */
    const MATCH_CACHE_KEY = 'activity_v2';

    /**
     * ONE pass over the access logs for every payment that needs it (instead of one pass per payment). In a plain
     * log file it first jumps to the earliest time needed (the log is in time order), so a big log is cheap.
     * Keeps per customer: the vehicle pages opened and the times the plan list was loaded.
     *
     * @param array $windows txn => [from, to, started]
     */
    private function prefetchAccessLog(array $windows): void
    {
        $cacheFile = storage_path('app/monitor/app_payment_matches.json');
        $cache = is_file($cacheFile) ? (json_decode((string) @file_get_contents($cacheFile), true) ?: []) : [];
        foreach ($windows as $txn => $w) {
            if (isset($cache[$txn][self::MATCH_CACHE_KEY])) {
                $this->prefetched[$txn] = $cache[$txn][self::MATCH_CACHE_KEY];
                unset($windows[$txn]);
            }
        }
        if (!$windows) {
            return;
        }
        $from = min(array_column($windows, 0));
        $to   = max(array_column($windows, 1));

        $files = [];
        foreach (array_filter(array_map('trim', explode(',', (string) env('NGINX_ACCESS_LOGS', '/var/log/nginx/access.log*')))) as $pattern) {
            foreach (glob($pattern) ?: [] as $f) {
                if (is_file($f) && @filemtime($f) >= $from) $files[] = $f;   // a log last written before can't have it
            }
        }
        $readable = array_values(array_filter($files, 'is_readable'));
        if ($files && !$readable) {
            foreach (array_keys($windows) as $txn) $this->prefetched[$txn] = null;   // not readable
            return;
        }

        $byTxn = [];  // txn => hash => ['screen' => bool, 'vehicles' => [], 'plans_ts' => []]
        foreach ($readable as $f) {
            $gz = substr($f, -3) === '.gz';
            $fh = $gz ? @gzopen($f, 'r') : @fopen($f, 'r');
            if (!$fh) continue;
            if (!$gz) {
                $this->seekToTime($fh, (int) filesize($f), $from - 600);   // margin: nginx lines are not strictly in order
            }
            while (($line = ($gz ? gzgets($fh) : fgets($fh))) !== false) {
                $ts = $this->lineTime($line);
                if ($ts === null) continue;
                if ($ts > $to + 300) break;                        // past every window (logs are in time order)
                if ($ts < $from || strpos($line, 'user_api_hash=') === false) continue;
                $plans   = strpos($line, '/device-plans') !== false;
                $screen  = $plans || strpos($line, '/reports/payment-report') !== false;
                $vehicle = strpos($line, '/vehicle-details') !== false;
                if (!$screen && !$vehicle) continue;
                if (!preg_match('~[?&]user_api_hash=([^&\s"]+)~', $line, $h)) continue;
                $hash = urldecode($h[1]);
                $vid = ($vehicle && preg_match('~[?&]vehicle_id=(\d+)~', $line, $v)) ? (int) $v[1] : null;
                foreach ($windows as $txn => $w) {
                    if ($ts < $w[0] || $ts > $w[1]) continue;
                    $byTxn[$txn][$hash] = $byTxn[$txn][$hash] ?? ['screen' => false, 'vehicles' => [], 'plans_ts' => []];
                    if ($screen) $byTxn[$txn][$hash]['screen'] = true;
                    if ($plans) $byTxn[$txn][$hash]['plans_ts'][] = $ts;
                    if ($vid) $byTxn[$txn][$hash]['vehicles'][] = $vid;
                }
            }
            $gz ? gzclose($fh) : fclose($fh);
        }

        $users = [];
        foreach ($windows as $txn => $w) {
            $activity = [];
            foreach ($byTxn[$txn] ?? [] as $hash => $a) {
                if (!$a['screen']) continue;                       // only customers who opened the payment screen
                $uid = $users[$hash] ?? ($users[$hash] = (int) DB::table('users')->where('api_hash', $hash)->value('id'));
                if (!$uid) continue;
                $activity[$uid] = [
                    'vehicles' => array_values(array_unique(array_merge($activity[$uid]['vehicles'] ?? [], $a['vehicles']))),
                    'plans_ts' => array_values(array_unique(array_merge($activity[$uid]['plans_ts'] ?? [], $a['plans_ts']))),
                ];
            }
            $this->prefetched[$txn] = $activity;
            $cache[$txn][self::MATCH_CACHE_KEY] = $activity;
            $cache[$txn]['searched_at'] = date('Y-m-d H:i:s');
        }
        if (!$this->option('dry-run')) {   // a dry run writes nothing
            @file_put_contents($cacheFile, json_encode($cache, JSON_PRETTY_PRINT));
        }
    }

    /** unix time of an access log line, or null */
    private function lineTime(string $line): ?int
    {
        if (!preg_match('~\[(\d{2}/\w{3}/\d{4}:\d{2}:\d{2}:\d{2} [+-]\d{4})\]~', $line, $t)) return null;
        $when = \DateTime::createFromFormat('d/M/Y:H:i:s O', $t[1]);
        return $when ? $when->getTimestamp() : null;
    }

    /** Moves a plain log file to a little before the first line at or after $from (binary search). */
    private function seekToTime($fh, int $size, int $from): void
    {
        $lo = 0;
        $hi = $size;
        while ($hi - $lo > 65536) {
            $mid = intdiv($lo + $hi, 2);
            fseek($fh, $mid);
            fgets($fh);                                           // finish the partial line
            $ts = null;
            for ($i = 0; $i < 20 && $ts === null && ($l = fgets($fh)) !== false; $i++) {
                $ts = $this->lineTime($l);
            }
            if ($ts !== null && $ts < $from) $lo = $mid; else $hi = $mid;
        }
        fseek($fh, $lo);
        if ($lo > 0) fgets($fh);
    }

    /**
     * [user id => ['vehicles' => [...], 'plans_ts' => [...]]] for one payment, or null when no access log is readable.
     */
    private function accessLogActivity(string $txn, int $from, int $to): ?array
    {
        if (!array_key_exists($txn, $this->prefetched)) {
            $w = $this->window($txn, '');
            $this->prefetchAccessLog([$txn => $w ?: [$from, $to, $to]]);
        }

        return $this->prefetched[$txn] ?? null;
    }

    /**
     * The order the app put in the payment's DGePay metadata (MotoTrack Pro 3.0.9+), e.g. "mt1-u123-p2-q1-d55_56":
     * customer #123, plan #2, 1 period, vehicles 55 and 56. [user, device ids, plan, why-not] or null when absent.
     * Safe: DGePay returns it server-to-server, and payments:record-app still checks the vehicles are this
     * customer's, the plan is offered to them and the paid amount covers it.
     */
    private function fromMetadata(array $meta): ?array
    {
        foreach ($meta as $value) {
            if (!is_string($value) || !preg_match('/^mt1-u(\d+)-p(\d+)-q(\d+)-d(\d+(?:_\d+)*)$/', trim($value), $m)) {
                continue;
            }
            $user = User::find((int) $m[1]);
            $plan = DevicePlan::find((int) $m[2]);
            $deviceIds = array_values(array_unique(array_map('intval', explode('_', $m[4]))));
            if (!$user) return [null, [], null, "customer #{$m[1]} from the payment not found"];
            if (!$plan) return [$user, $deviceIds, null, "plan #{$m[2]} from the payment not found"];

            return [$user, $deviceIds, $plan, null];
        }

        return null;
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

            return [
                'paid'     => (bool) $isOk->invoke($gateway, $r['status'] ?? null),
                'status'   => $r['status'] ?? null,
                'amount'   => $r['amount'] ?? null,
                'metadata' => is_array($r['metadata'] ?? null) ? $r['metadata'] : [],
            ];
        } catch (\Throwable $e) {
            return null;
        }
    }
}
