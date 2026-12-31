<?php

namespace App\Http\Controllers\Admin;

use App\Console\ScheduleMonitor;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\View;

/**
 * Admin page "Server Status": shows what scripts/monitor-collect.php (root cron, every minute) saw on the server,
 * and the scheduled jobs of app/Console/Kernel.php with their runs (recorded by App\Console\ScheduleMonitor).
 * Read only: this page never runs a command, it only reads storage/app/monitor/status.json and the job history.
 *
 * MotoTrack: several servers - every collector also hands its report to the shared Redis (REDIS_HOST). This page and
 * the admin SMS (server:alert-sms) show the reports of ALL servers, each section named after its server, plus a
 * "Servers" section that turns red when a server stops reporting. With one server nothing changes.
 */
class ServerStatusController
{
    /** the collector runs every minute: older than this = it has stopped */
    const STALE_AFTER = 180;

    public function index()
    {
        return View::make('Admin.ServerStatus.index')->with(['status' => $this->status()]);
    }

    public function data()
    {
        return response()->json($this->status());
    }

    /** shared Redis keys written by scripts/monitor-collect.php */
    const SHARED_KEY = 'mototrack:monitor:status:';
    const SHARED_SEEN = 'mototrack:monitor:seen';

    /** a server that has not reported for this long is no longer shown (it was most likely removed) */
    const FORGET_AFTER = 7 * 86400;

    /** seconds one built report is reused (the page refreshes every 30 s and the alert pop-up polls on every admin page) */
    const REUSE_FOR = 20;

    /**
     * MotoTrack: built at most once per REUSE_FOR seconds per server, kept in the local file cache (not Redis: on
     * Node 3 Redis and the main DB are ~290 ms away). 'timings' says what the build cost, shown on the page.
     */
    private function status(): array
    {
        try {
            return Cache::store('file')->remember('server_status_report', self::REUSE_FOR, function () {
                return $this->buildStatus();
            });
        } catch (\Throwable $e) {
            return $this->buildStatus();
        }
    }

    private function buildStatus(): array
    {
        $t0 = microtime(true);
        $local = $this->localStatus();
        $t1 = microtime(true);
        $others = $this->otherServers($local['label'] ?? null);
        $t2 = microtime(true);
        $local['timings'] = [
            'jobs_ms'  => (int) round(($t1 - $t0) * 1000), // job history from the database
            'redis_ms' => (int) round(($t2 - $t1) * 1000), // other servers' reports from the shared Redis
            'built_at' => date('Y-m-d H:i:s'),
        ];

        if (!$others) {
            return $this->withLoadBalancing($local, [$local + ['is_local' => true]]); // one server: as before + traffic
        }

        $servers = array_merge([$local + ['is_local' => true]], $others);
        $summary = ['ok' => 0, 'warn' => 0, 'fail' => 0];
        $overview = [];
        $groups = [];

        foreach ($servers as $srv) {
            $label = $srv['label'] ?? ($srv['host'] ?? 'server');
            $fresh = !empty($srv['available']) && $srv['age'] !== null && $srv['age'] <= self::STALE_AFTER;

            $overview[] = [
                'name'   => 'Reports from ' . $label,
                'status' => $fresh ? 'ok' : 'fail',
                'detail' => ($srv['age'] === null ? 'no report' : 'last report ' . self::ago($srv['age']) . ' ago')
                    . (!empty($srv['is_local']) ? ' (this page is served by this server)' : ''),
                'hint'   => $fresh ? null : 'The server is down, or its collector stopped (root cron: scripts/monitor-collect.php). Its values below are old.',
            ];

            foreach (($srv['groups'] ?? []) as $g) {
                $groups[] = ['name' => $g['name'] . ' - ' . $label, 'base' => $g['name'], 'server' => $label, 'checks' => $g['checks']];
            }
        }

        array_unshift($groups, ['name' => 'Servers', 'base' => 'Servers', 'checks' => $overview]);

        foreach ($groups as $g) {
            foreach ($g['checks'] as $c) {
                if (isset($summary[$c['status'] ?? ''])) {
                    $summary[$c['status']]++;
                }
            }
        }

        return $this->withLoadBalancing(array_merge($local, [
            'host'    => implode(' + ', array_map(function ($srv) { return $srv['label'] ?? ($srv['host'] ?? '?'); }, $servers)),
            'summary' => $summary,
            'groups'  => $groups,
        ]), $servers);
    }

    /**
     * MotoTrack: "Web traffic by server" section on top: how the web traffic is split over the servers (from the nginx log
     * each collector reads), whether each server is up, plus the per-server requests/min of the last 24 h for the chart.
     * Nothing changes when no collector reports traffic yet.
     */
    private function withLoadBalancing(array $status, array $servers): array
    {
        $rows = [];
        $total = 0;

        foreach ($servers as $srv) {
            $t = $srv['traffic'] ?? null;
            if (!is_array($t)) {
                continue;
            }
            $label = $srv['label'] ?? ($srv['host'] ?? 'server');
            $up = !empty($srv['available']) && $srv['age'] !== null && $srv['age'] <= self::STALE_AFTER;
            $rows[] = ['label' => $label, 'up' => $up, 't' => $t];
            $total += $up ? (float) $t['per_min'] : 0;
        }

        if (!$rows) {
            return $this->withCloudflare($status, $servers);
        }

        $checks = [];
        $chart = [];

        foreach ($rows as $r) {
            $t = $r['t'];
            $share = $r['up'] && $total > 0 ? round($t['per_min'] / $total * 100) : 0;
            $detail = $share . '% share, ' . $t['per_min'] . ' req/min, 5xx ' . $t['error_pct'] . '%'
                . ($t['avg_ms'] !== null ? ', avg ' . $t['avg_ms'] . ' ms, p95 ' . $t['p95_ms'] . ' ms' : '');

            $checks[] = [
                'name'   => $r['label'] . ($r['up'] ? ' - up' : ' - down'),
                'status' => !$r['up'] ? 'fail' : ($t['error_pct'] >= 5 ? 'fail' : ($t['error_pct'] >= 1 ? 'warn' : 'ok')),
                'detail' => $r['up'] ? $detail : 'no report for a while: the server or its collector is down, numbers are old',
                'hint'   => null,
                'share'  => $share,
            ];
            $chart[] = ['label' => $r['label'], 'points' => $t['history'] ?? []];
        }

        $top = max(array_column($checks, 'share'));
        $checks[] = [
            'name'   => 'All servers',
            'status' => 'ok',
            'detail' => round($total, 1) . ' req/min in total (last ' . ($rows[0]['t']['window_min'] ?? 5) . ' min, pages and API calls only)',
            'hint'   => $total > 0 && $top >= 95 ? 'Practically all traffic goes to one server: nothing is balancing it.' : null,
        ];

        foreach ($checks as $c) {
            if (isset($status['summary'][$c['status']])) {
                $status['summary'][$c['status']]++;
            }
        }

        array_unshift($status['groups'], ['name' => 'Web traffic by server', 'base' => 'Web traffic by server', 'checks' => $checks]);
        $status['traffic_chart'] = $chart;

        return $this->withCloudflare($status, $servers);
    }

    /**
     * MotoTrack: "Load balancer (Cloudflare)" section on top, from the server whose collector has the Cloudflare
     * token (CLOUDFLARE_API_TOKEN): each load balancer, each pool with its server's health as Cloudflare's regions
     * see it, and the requests Cloudflare sent to each pool (last hour and a 24 h chart).
     */
    private function withCloudflare(array $status, array $servers): array
    {
        $cf = null;
        $from = null;
        $age = null;
        foreach ($servers as $srv) {
            if (is_array($srv['cloudflare'] ?? null) && ($age === null || $srv['age'] < $age)) {
                $cf = $srv['cloudflare'];
                $from = $srv['label'] ?? ($srv['host'] ?? 'server');
                $age = $srv['age'];
            }
        }
        if ($cf === null) {
            return $status;
        }

        $checks = [];
        $poolNames = array_column($cf['pools'] ?? [], 'name', 'id');

        foreach ($cf['load_balancers'] ?? [] as $lb) {
            $pools = array_map(function ($id) use ($poolNames) { return $poolNames[$id] ?? $id; }, $lb['pools']);
            $checks[] = [
                'name'   => 'Load balancer ' . $lb['name'],
                'status' => $lb['enabled'] ? 'ok' : 'warn',
                'detail' => ($lb['enabled'] ? 'on' : 'OFF') . ', steering: ' . $lb['steering'] . ', pools: ' . implode(', ', $pools)
                    . ($lb['fallback'] ? ' (fallback ' . ($poolNames[$lb['fallback']] ?? $lb['fallback']) . ')' : '')
                    . ($lb['description'] !== '' ? ' - ' . $lb['description'] : ''),
                'hint'   => $lb['enabled'] ? null : 'This load balancer is turned off in Cloudflare.',
            ];
        }

        $lastHour = $cf['requests']['last_hour'] ?? [];
        $total = array_sum($lastHour);

        foreach ($cf['pools'] ?? [] as $pool) {
            $parts = [];
            $state = $pool['enabled'] ? 'ok' : 'warn';

            foreach ($pool['origins'] as $o) {
                if ($o['regions'] === 0) {
                    $health = 'health unknown';
                    $state = $state === 'fail' ? 'fail' : 'warn';
                } elseif ($o['healthy_regions'] === $o['regions']) {
                    $health = 'healthy';
                } else {
                    $health = ($o['healthy_regions'] ? 'unhealthy in ' . ($o['regions'] - $o['healthy_regions']) . ' of ' . $o['regions'] . ' regions' : 'DOWN')
                        . ($o['failure'] ? ' (' . $o['failure'] . ')' : '');
                    $state = $o['healthy_regions'] ? ($state === 'fail' ? 'fail' : 'warn') : 'fail';
                }
                $parts[] = trim($o['name'] . ' ' . $o['address']) . ': ' . $health
                    . ($o['rtt_ms'] !== null ? ', ' . $o['rtt_ms'] . ' ms from Cloudflare' : '')
                    . ($o['code'] ? ', HTTP ' . $o['code'] : '');
            }

            $count = $lastHour[$pool['name']] ?? 0;
            $share = $total > 0 ? (int) round($count / $total * 100) : 0;
            $checks[] = [
                'name'   => 'Pool ' . $pool['name'],
                'status' => $state,
                'detail' => ($cf['requests'] !== null ? $share . '% share, ' . $count . ' requests in the last hour. ' : '')
                    . ($pool['enabled'] ? '' : 'Pool is OFF. ') . implode('; ', $parts)
                    . ($pool['health_error'] ? ' (health: ' . $pool['health_error'] . ')' : ''),
                'hint'   => $state === 'fail' ? 'Cloudflare cannot reach this server: it sends its traffic to the other pool.' : null,
                'share'  => $share,
            ];
        }

        $checks[] = [
            'name'   => 'Read from Cloudflare',
            'status' => $cf['errors'] ? 'warn' : ($age > self::STALE_AFTER ? 'fail' : 'ok'),
            'detail' => ($cf['errors'] ? implode('; ', $cf['errors']) : 'OK') . ' (by ' . $from . ', ' . self::ago((int) $age) . ' ago'
                . ($cf['requests'] !== null ? ', ' . $total . ' requests in the last hour, uncached only' : '') . ')',
            'hint'   => $cf['errors'] ? 'Check the token permissions and CLOUDFLARE_ACCOUNT_ID / CLOUDFLARE_ZONE_ID in that server\'s .env (lb-stats/DEPLOY.md). Request analytics need a Pro plan or higher.' : null,
        ];

        foreach ($checks as $c) {
            if (isset($status['summary'][$c['status']])) {
                $status['summary'][$c['status']]++;
            }
        }

        $chart = [];
        foreach (($cf['requests']['series'] ?? []) as $pool => $points) {
            $chart[] = ['label' => $pool, 'points' => $points];
        }

        array_unshift($status['groups'], ['name' => 'Load balancer (Cloudflare)', 'base' => 'Load balancer (Cloudflare)', 'checks' => $checks]);
        $status['lb_chart'] = $chart;

        return $status;
    }

    /** The reports of the OTHER servers from the shared Redis. Never breaks the page. */
    private function otherServers(?string $localLabel): array
    {
        try {
            $redis = Redis::connection('default');
            $seen = (array) $redis->hgetall(self::SHARED_SEEN);
        } catch (\Throwable $e) {
            return [];
        }

        $list = [];

        foreach ($seen as $label => $ts) {
            $age = max(0, time() - (int) $ts);

            if ($label === $localLabel || $age > self::FORGET_AFTER) {
                continue;
            }

            try {
                $data = json_decode((string) $redis->get(self::SHARED_KEY . $label), true);
            } catch (\Throwable $e) {
                $data = null;
            }

            $ok = is_array($data) && !empty($data['groups']);
            $list[] = [
                'available'    => $ok,
                'label'        => $label,
                'host'         => $ok ? ($data['host'] ?? $label) : $label,
                'age'          => $ok ? max(0, time() - (int) ($data['generated_ts'] ?? 0)) : $age,
                'generated_at' => $ok ? ($data['generated_at'] ?? null) : null,
                'groups'       => $ok ? $data['groups'] : [],
                'traffic'      => $ok ? ($data['traffic'] ?? null) : null,
                'cloudflare'   => $ok ? ($data['cloudflare'] ?? null) : null,
            ];
        }

        usort($list, function ($a, $b) { return strcmp($a['label'], $b['label']); });

        return $list;
    }

    private static function ago(int $seconds): string
    {
        if ($seconds < 90) return $seconds . ' sec';
        if ($seconds < 5400) return round($seconds / 60) . ' min';

        return round($seconds / 3600, 1) . ' h';
    }

    /** This server's own report (storage/app/monitor/status.json). */
    private function localStatus(): array
    {
        $file = storage_path('app/monitor/status.json');
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        if (!is_array($data) || empty($data['groups'])) {
            return [
                'available'    => false,
                'age'          => null,
                'stale'        => true,
                'generated_at' => null,
                'summary'      => ['ok' => 0, 'warn' => 0, 'fail' => 0],
                'groups'       => [],
                'schedule'     => $this->schedule(),
            ];
        }

        $age = max(0, time() - (int) ($data['generated_ts'] ?? 0));

        return [
            'available'    => true,
            'age'          => $age,
            'stale'        => $age > self::STALE_AFTER,
            'generated_at' => $data['generated_at'] ?? null,
            'host'         => $data['host'] ?? null,
            'label'        => $data['label'] ?? ($data['host'] ?? null),
            'summary'      => $data['summary'] ?? ['ok' => 0, 'warn' => 0, 'fail' => 0],
            'groups'       => $data['groups'],
            'traffic'      => $data['traffic'] ?? null,
            'cloudflare'   => $data['cloudflare'] ?? null,
            'schedule'     => $this->schedule(),
        ];
    }

    /**
     * Only the IMPORTANT problems, for the alert pop-up on every admin page (partials/system_alerts).
     * Warnings, crontab lines, error counts and CPU are left out on purpose: only a stopped / failed service,
     * worker or key job pops up.
     */
    public function alerts()
    {
        $list = $this->alertList();

        return response()->json([
            'status'     => 1,
            'checked_at' => $list['checked_at'],
            'alerts'     => $list['alerts'],
        ]);
    }

    /**
     * The important problems shown in the pop-up: ['checked_at' => .., 'alerts' => [[id, title, detail, hint], ..]].
     * Also used by the server:alert-sms command, so the SMS always matches the pop-up.
     */
    public function alertList(): array
    {
        $status = $this->status();
        $alerts = [];

        $add = function ($id, $title, $detail, $hint = null) use (&$alerts) {
            if (!isset($alerts[$id])) {
                $alerts[$id] = ['id' => $id, 'title' => $title, 'detail' => (string) $detail, 'hint' => $hint];
            }
        };

        if (!$status['available'] || $status['age'] > self::ALERT_STALE_AFTER) {
            $add('monitor', 'Server monitor stopped',
                $status['available'] ? 'No report for ' . round($status['age'] / 60) . ' min.' : 'No report at all.',
                'Root cron must run scripts/monitor-collect.php every minute. Until it does, nothing below is checked.');
        }

        if ($status['available']) {
            foreach ($status['groups'] as $group) {
                $important = self::IMPORTANT_CHECKS[$group['base'] ?? $group['name']] ?? null;

                if ($important === null) {
                    continue;
                }

                foreach ($group['checks'] as $check) {
                    if (($check['status'] ?? '') !== 'fail') {
                        continue;
                    }
                    if ($important !== '*' && !in_array($check['name'], $important, true)) {
                        continue;
                    }

                    // MotoTrack: several servers - the title names the server, so the SMS says where the problem is
                    $title = $check['name'] . (isset($group['server']) ? ' (' . $group['server'] . ')' : '');
                    $add($group['name'] . '|' . $check['name'], $title, $check['detail'] ?? '', $check['hint'] ?? null);
                }
            }
        }

        $schedule = $status['schedule'];

        if (!empty($schedule['available'])) {
            if (isset($schedule['activity_age']) && $schedule['activity_age'] !== null && $schedule['activity_age'] > self::ALERT_STALE_AFTER) {
                $add('scheduler', 'Scheduled jobs stopped',
                    'No job has started for ' . round($schedule['activity_age'] / 60) . ' min.',
                    'Check the scheduler on the server: supervisorctl status');
            }

            foreach ($schedule['tasks'] as $task) {
                if ($task['state'] !== 'fail' || !self::isImportantJob($task['command'])) {
                    continue;
                }

                $failure = $task['last_failure']['output'] ?? null;
                $add('job|' . $task['key'], 'Job failed: ' . $task['command'], $task['note'] ?? 'Last run failed.',
                    $failure ? mb_substr(trim($failure), -300) : null);
            }
        }

        // MotoTrack: app payments paid at DGePay but not recorded (written by payments:recover-app every 10 minutes)
        $appFile = storage_path('app/monitor/app_payments_unrecorded.json');
        $app = is_file($appFile) ? json_decode((string) @file_get_contents($appFile), true) : null;
        if (is_array($app) && !empty($app['items']) && time() - (int) ($app['generated_ts'] ?? 0) < 86400) {
            $list = array_map(function ($i) {
                $why = trim(preg_replace('/^(NEEDS MANUAL|FAILED):\s*/', '', (string) ($i['reason'] ?? '')));
                return $i['transaction'] . ' (' . $i['amount'] . ' TK, ' . $i['time'] . ($why !== '' ? ' - ' . $why : '') . ')';
            }, array_slice($app['items'], 0, 5));
            $add('app_payments', 'App payment not recorded (' . count($app['items']) . ')',
                'Paid at DGePay but not in the portal: ' . implode('; ', $list),
                'Recorded automatically every 10 minutes when the customer, vehicles and plan are certain. These could not be matched safely (reason shown) - record them with: php artisan payments:record-app <transaction> --user=<id> --devices=<ids> --plan=<id>');
        }

        // MotoTrack: bKash took the money but the vehicles are not renewed (bkash:reconcile could not fix it itself)
        foreach ($this->stuckBkashPayments() as $payment) {
            $add('bkash_' . $payment->transaction_id, 'bKash payment not renewed: ' . $payment->transaction_id,
                'Tk ' . $payment->amount . ', bKash TrxID ' . ($payment->trx_id ?: '-') . ', user ' . $payment->user_id
                    . ($payment->status === 'mismatch' ? '. bKash took a different amount than the order. ' . $payment->message : '. The renewal failed.'),
                $payment->status === 'mismatch'
                    ? 'Check the TrxID in the bKash merchant panel, then renew the vehicle or refund by hand.'
                    : 'It is tried again every 5 minutes. The reason is in storage/logs ("bKash: vehicle not renewed").');
        }

        return [
            'checked_at' => $status['generated_at'] ?? null,
            'alerts'     => array_values($alerts),
        ];
    }

    /** Live payments of the last 7 days that need a person. Never breaks the page. */
    private function stuckBkashPayments()
    {
        try {
            return \Tobuli\Entities\BkashPayment::where('environment', 'live')
                ->where('created_at', '>=', now()->subDays(7))
                ->where(function ($query) {
                    $query->where('status', 'mismatch')->orWhere(function ($query) {
                        $query->where('status', 'paid')->where('paid_at', '<', now()->subMinutes(15));
                    });
                })
                ->orderByDesc('id')->limit(5)->get();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** group => check names that pop up when they FAIL ('*' = every check of the group) */
    const IMPORTANT_CHECKS = [
        'Servers'           => '*',
        'Services'          => '*',
        'Workers'           => '*',
        'Live data'         => ['Redis answers', 'Redis saves its data', 'Newest position saved', 'Positions waiting to be inserted'],
        'Payments & deploy' => ['DGePay payment gateway', 'Last deploy'],
        'Server'            => ['Disk space used', 'Memory available'],
    ];

    /** scheduled jobs whose failure pops up (start of the command) */
    const IMPORTANT_JOBS = [
        'queue:work',
        'devices:check_offline',
        'devices:expiry_supervisor',
        'devices_expiration:check',
        'dgepay:reconcile',
        'bkash:reconcile',
        'devices:bill_call_reminders',
        'devices:auto_repair',
    ];

    /** the monitor / scheduler counts as stopped after this (seconds) */
    const ALERT_STALE_AFTER = 300;

    private static function isImportantJob(string $command): bool
    {
        foreach (self::IMPORTANT_JOBS as $prefix) {
            if (strpos($command, $prefix) === 0) {
                return true;
            }
        }

        return false;
    }

    /** The jobs of app/Console/Kernel.php and their runs. Never breaks the page. */
    private function schedule(): array
    {
        try {
            // resolving the console kernel defines the schedule (Kernel::schedule) in this web request
            app(ConsoleKernel::class);

            return ScheduleMonitor::report(app(Schedule::class));
        } catch (\Throwable $e) {
            return ['available' => false, 'tasks' => [], 'error' => $e->getMessage()];
        }
    }
}
