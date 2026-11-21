<?php

namespace App\Console\Commands;

use App\Http\Controllers\Admin\ServerStatusController;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Tobuli\Entities\User;
use Tobuli\Helpers\SMS\SMSGatewayManager;
use Tobuli\Services\PermissionService;

/**
 * MotoTrack: SMS to the admins when the Server Status pop-up shows a problem.
 *
 * Uses exactly the same problem list as the pop-up (ServerStatusController::alertList).
 *  - a problem must be seen on 2 checks in a row before it is texted (no SMS for a one-minute blip)
 *  - one SMS when it starts, a reminder every REMIND_AFTER while it lasts, one SMS when it is fixed
 *  - the SMS is sent directly (not through the queue), so it still goes out when the queue workers are down
 *
 * Numbers: SERVER_ALERT_SMS_TO in .env (comma separated), otherwise DEFAULT_TO.
 *
 *   php artisan server:alert-sms --dry-run   # show what would be sent, send nothing, change nothing
 *   php artisan server:alert-sms --test      # send a test SMS to the numbers now
 */
class ServerAlertSmsCommand extends Command
{
    protected $signature = 'server:alert-sms
        {--dry-run : only print what would be sent}
        {--test : send a test SMS now}';

    protected $description = 'SMS the admins when the Server Status page has a problem, and when it is fixed';

    const DEFAULT_TO = '01312808289,01711159196';

    /** checks in a row a problem must be seen before it is texted */
    const CONFIRM_RUNS = 2;

    /** while a problem lasts, remind every ... seconds */
    const REMIND_AFTER = 3600;

    /** problems named in one SMS (the rest are counted) */
    const MAX_IN_SMS = 3;

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $to  = $this->numbers();

        if (!$to) {
            $this->error('No phone numbers (SERVER_ALERT_SMS_TO).');
            return self::FAILURE;
        }

        if ($this->option('test')) {
            $ok = $this->sendAll($to, 'MotoTrack test: server alert SMS is working. ' . $this->now());
            return $ok ? self::SUCCESS : self::FAILURE;
        }

        $dir = storage_path('app/monitor');
        if (!is_dir($dir)) @mkdir($dir, 0775, true);

        // one run at a time (the scheduler and a manual run must not text twice)
        $lock = fopen($dir . '/alert_sms.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            $this->line('Another run is busy.');
            return self::SUCCESS;
        }

        try {
            $stateFile = $dir . '/alert_sms_state.json';
            $state = is_file($stateFile) ? json_decode((string) file_get_contents($stateFile), true) : [];
            if (!is_array($state)) $state = [];

            $list = app(ServerStatusController::class)->alertList();
            $now  = time();

            $current = [];
            foreach ($list['alerts'] as $a) {
                $current[$a['id']] = $a;
            }

            // fixed: was texted, not in the list any more
            $fixed = [];
            foreach ($state as $id => $s) {
                if (!isset($current[$id])) {
                    if (!empty($s['sms_ts'])) $fixed[] = $s['title'];
                    unset($state[$id]);
                }
            }

            // still / newly failing
            $due = false;
            foreach ($current as $id => $a) {
                $s = $state[$id] ?? ['title' => $a['title'], 'seen' => 0, 'sms_ts' => null];
                $s['title'] = $a['title'];
                $s['seen']++;
                if ($s['seen'] >= self::CONFIRM_RUNS
                    && (empty($s['sms_ts']) || $now - $s['sms_ts'] >= self::REMIND_AFTER)) {
                    $due = true;
                }
                $state[$id] = $s;
            }

            if ($due) {
                $confirmed = array_filter($state, function ($s) { return $s['seen'] >= self::CONFIRM_RUNS; });
                $body = 'MotoTrack SERVER PROBLEM ' . $this->now() . ': '
                    . $this->names(array_column($confirmed, 'title'))
                    . '. Check Admin > Server Status.';

                if ($dry) {
                    $this->line("Would send: {$body}");
                } elseif ($this->sendAll($to, $body)) {
                    foreach ($confirmed as $id => $s) $state[$id]['sms_ts'] = $now;
                }
                // send failed: sms_ts stays empty, so it is tried again next minute
            }

            if ($fixed) {
                $body = 'MotoTrack server OK again ' . $this->now() . ': ' . $this->names($fixed) . ' fixed.';
                if ($dry) $this->line("Would send: {$body}");
                else $this->sendAll($to, $body);
            }

            if (!$due && !$fixed) {
                $this->line(count($current) ? count($current) . ' problem(s), nothing to send now.' : 'No problems.');
            }

            if (!$dry) {
                file_put_contents($stateFile, json_encode($state, JSON_PRETTY_PRINT));
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        return self::SUCCESS;
    }

    private function numbers(): array
    {
        $raw = (string) env('SERVER_ALERT_SMS_TO', self::DEFAULT_TO);

        return array_values(array_unique(array_filter(array_map(function ($n) {
            $n = preg_replace('/\D+/', '', $n);
            // 8801XXXXXXXXX -> 01XXXXXXXXX (same format as the customers' numbers)
            if (strlen($n) === 13 && strpos($n, '880') === 0) $n = substr($n, 2);
            return strlen($n) === 11 ? $n : null;
        }, explode(',', $raw)))));
    }

    private function names(array $titles): string
    {
        $titles = array_values(array_unique($titles));
        $shown  = array_map(function ($t) { return mb_strimwidth($t, 0, 45, '..'); }, array_slice($titles, 0, self::MAX_IN_SMS));
        $more   = count($titles) - count($shown);

        return implode('; ', $shown) . ($more > 0 ? " (+{$more} more)" : '');
    }

    private function now(): string
    {
        return Carbon::now('Asia/Dhaka')->format('d M h:i A');
    }

    /** true when at least one number got it */
    private function sendAll(array $to, string $body): bool
    {
        try {
            $sender = $this->sender();
        } catch (\Throwable $e) {
            $this->error('SMS gateway is not set up: ' . $e->getMessage());
            \Log::error('server:alert-sms: no SMS gateway: ' . $e->getMessage());
            return false;
        }

        $sent = 0;
        foreach ($to as $phone) {
            try {
                $sender->send($phone, $body);
                $sent++;
                $this->info("Sent to {$phone}: {$body}");
            } catch (\Throwable $e) {
                $this->error("Failed to {$phone}: " . $e->getMessage());
                \Log::error("server:alert-sms: SMS to {$phone} failed: " . $e->getMessage());
            }
        }

        return $sent > 0;
    }

    /** same gateway choice as the customer login SMS */
    private function sender()
    {
        $admin = User::where('group_id', PermissionService::GROUP_ADMIN)->where('active', 1)->orderBy('id')->first();
        if (!$admin) {
            throw new \RuntimeException('no active admin user');
        }

        if (settings('sms_gateway.use_as_system_gateway')) {
            $args = ['request_method' => 'system'];
        } elseif ($admin->sms_gateway) {
            $args = null;
        } else {
            $args = ['request_method' => 'server'];
        }

        return (new SMSGatewayManager())->loadSender($admin, $args);
    }
}
