<?php

namespace App\Console\Commands;

use App\Jobs\SendConfigurationCommands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tobuli\Entities\User;
use Tobuli\Helpers\SMS\SMSGatewayManager;
use Tobuli\Services\DeviceActivationLog;
use Tobuli\Services\PermissionService;

/**
 * Send a customer their app login once: the app link, their username (their phone number) and the default
 * password. ONE SMS per customer for all of their devices.
 *
 * Only customers who:
 *   - still have the default password mt123456 (so the login in the SMS is correct),
 *   - have at least one device that is connected to the server now,
 *   - were created in the last --days days (newly set up),
 *   - have not already been sent this SMS.
 *
 *   php artisan customers:send-login-sms                 # dry run: only counts, sends nothing
 *   php artisan customers:send-login-sms --send          # queue the SMS (up to --limit customers)
 *   php artisan customers:send-login-sms --send --limit=300 --days=120
 *
 * The SMS is queued (queue "send") and shows in My report -> Device activation report (source "Login SMS").
 * Safe to repeat: a customer who already got it is skipped.
 */
class SendCustomerLoginSmsCommand extends Command
{
    protected $signature = 'customers:send-login-sms
        {--send : actually queue the SMS (without this flag nothing is sent, only counted)}
        {--limit=200 : the most customers to send to in one run}
        {--days=120 : only customers whose account was created in the last N days}
        {--exclude= : extra customer phone numbers to skip, comma separated}';

    protected $description = 'Send new customers their app login (link + username + default password), one SMS per customer';

    const SOURCE = 'Login SMS';
    const DEFAULT_PASSWORD = 'mt123456';

    public function handle(): int
    {
        $send  = (bool) $this->option('send');
        $limit = max(1, (int) $this->option('limit'));
        $days  = max(1, (int) $this->option('days'));
        $url   = trim((string) env('CUSTOMER_LOGIN_SMS_URL', 'https://tinyurl.com/mototrackpro'));

        $admin = User::where('group_id', PermissionService::GROUP_ADMIN)->where('active', 1)->orderBy('id')->first();
        if (! $admin) {
            $this->error('No active admin user to send as.');
            return self::FAILURE;
        }

        $sender = null;
        if ($send) {
            try {
                $sender = $this->sender($admin);
            } catch (\Throwable $e) {
                $this->error('SMS gateway is not set up (Setup -> SMS gateway): ' . $e->getMessage());
                return self::FAILURE;
            }
        }

        // customers already sent this SMS (dedup by user), and phone numbers to exclude
        DeviceActivationLog::ensureTable();
        $alreadySent = DB::table(DeviceActivationLog::TABLE)
            ->where('source', self::SOURCE)->whereNotNull('user_id')
            ->pluck('user_id')->flip()->all();

        $excludeLast10 = $this->excludeLast10();

        $timeoutSeconds = (int) settings('main_settings.default_object_online_timeout') * 60;
        $onlineAfter    = date('Y-m-d H:i:s', time() - $timeoutSeconds);
        $createdAfter   = date('Y-m-d H:i:s', time() - $days * 86400);

        $candidates = 0;  // customers that match everything except the password check
        $queued     = 0;
        $skippedPw  = 0;  // password already changed
        $skippedEx  = 0;  // excluded

        User::query()
            ->where('group_id', PermissionService::GROUP_USER)
            ->where('active', 1)
            ->whereNotNull('phone_number')->where('phone_number', '!=', '')
            ->where('created_at', '>=', $createdAfter)
            ->whereExists(function ($q) use ($onlineAfter) {
                $q->select(DB::raw(1))
                    ->from('user_device_pivot as p')
                    ->join('devices as d', 'd.id', '=', 'p.device_id')
                    ->join('traccar_devices as t', 't.id', '=', 'd.traccar_device_id')
                    ->whereColumn('p.user_id', 'users.id')
                    ->where('t.server_time', '>=', $onlineAfter);
            })
            ->orderBy('id')
            ->chunkById(300, function ($users) use (
                &$candidates, &$queued, &$skippedPw, &$skippedEx,
                $alreadySent, $excludeLast10, $send, $limit, $url, $admin, $sender
            ) {
                foreach ($users as $user) {
                    if (isset($alreadySent[$user->id])) {
                        continue;
                    }

                    $last10 = substr(preg_replace('/\D+/', '', (string) $user->phone_number), -10);
                    if (isset($excludeLast10[$last10])) {
                        $skippedEx++;
                        continue;
                    }

                    // the SMS gives mt123456, so only send where that is still the password
                    if (! Hash::check(self::DEFAULT_PASSWORD, (string) $user->password)) {
                        $skippedPw++;
                        continue;
                    }

                    $candidates++;

                    if (! $send) {
                        continue;
                    }
                    if ($queued >= $limit) {
                        return false;
                    }

                    // Bangla: "Track your vehicle on the MotoTrack GPS app. Link / Username / Password"
                    $body = "মোটোট্র্যাক জিপিএস অ্যাপে আপনার গাড়ি ট্র্যাক করুন।\n"
                        . "লিংক: {$url}\n"
                        . "ইউজারনেম: {$user->username}\n"
                        . "পাসওয়ার্ড: " . self::DEFAULT_PASSWORD;

                    $logId = DeviceActivationLog::start((string) $user->phone_number, [$body], [
                        'user'   => $user,
                        'source' => self::SOURCE,
                    ]);

                    dispatch(new SendConfigurationCommands($sender, $user->phone_number, [$body], $logId));
                    $queued++;
                }

                return true;
            });

        $this->info("Matching customers (new, connected, still default password): {$candidates}. "
            . "Skipped - password changed: {$skippedPw}, excluded: {$skippedEx}.");

        if (! $send) {
            $this->line("Dry run - nothing was sent. Up to {$candidates} customer(s) would get the SMS (--limit per run). Add --send to queue them.");
            $this->line("Link: {$url}");
        } else {
            $this->info("Queued the login SMS for {$queued} customer(s). They appear in My report -> Device activation report (source 'Login SMS').");
            if ($queued >= $limit) {
                $this->line("Stopped at --limit. Run again to reach the rest.");
            }
        }

        return self::SUCCESS;
    }

    private function excludeLast10(): array
    {
        $out = [];
        foreach (explode(',', (string) $this->option('exclude')) as $p) {
            $d = preg_replace('/\D+/', '', (string) $p);
            if (strlen($d) >= 10) {
                $out[substr($d, -10)] = true;
            }
        }
        return $out;
    }

    private function sender(User $admin)
    {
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
