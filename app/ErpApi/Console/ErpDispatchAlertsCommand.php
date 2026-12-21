<?php

namespace App\ErpApi\Console;

use App\ErpApi\Models\ErpClient;
use App\ErpApi\Support\ErpSafe;
use App\ErpApi\Support\ErpTime;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tobuli\Entities\Event;

/**
 * Sends new alerts of the ERP's devices to its webhook URL (POST, JSON, signed).
 *
 *   php artisan erp:dispatch-alerts            one round (for cron, every minute)
 *   php artisan erp:dispatch-alerts --loop     runs for ever, a round every few seconds (for supervisor)
 *
 * It only reads the MotoTrack events table, nothing else is touched.
 * Types sent: power_cut, backup_battery_low, overspeed, long_idle, geofence_enter, geofence_exit.
 */
class ErpDispatchAlertsCommand extends Command
{
    protected $signature = 'erp:dispatch-alerts {--loop} {--sleep=5 : seconds between rounds with --loop}';

    protected $description = 'Send new alerts to the webhook URL of every ERP API client';

    const MAX_TRIES = 20;

    public function handle()
    {
        do {
            try {
                $this->round();
            } catch (\Throwable $e) {
                $this->error($e->getMessage());
                report($e);
            }

            if ($this->option('loop')) {
                sleep(max(1, (int)$this->option('sleep')));
            }
        } while ($this->option('loop'));

        return 0;
    }

    private function round(): void
    {
        $clients = ErpClient::with('user')->where('active', 1)->whereNotNull('webhook_url')->get();

        foreach ($clients as $client) {
            if (!$client->user) {
                continue;
            }

            $deviceIds = DB::table('user_device_pivot')->where('user_id', $client->user_id)->pluck('device_id')->all();

            if (!$deviceIds) {
                continue;
            }

            $events = Event::query()
                ->where('events.id', '>', $client->last_event_id)
                ->whereIn('events.device_id', $deviceIds)
                ->where('events.created_at', '>', date('Y-m-d H:i:s', time() - 86400))
                ->with('device', 'geofence')
                ->orderBy('events.id')
                ->limit(200)
                ->get();

            foreach ($events as $event) {
                $type = self::mapType($event);

                if ($type !== null && $this->notSeen($client, $event, $type)) {
                    if (!$this->send($client, $event, $type)) {
                        // keep the position: this alert is tried again in the next round
                        $tries = Cache::increment("erp_hook_tries:{$client->id}:{$event->id}");

                        if ($tries < self::MAX_TRIES) {
                            break;
                        }

                        $this->error("Giving up on event #{$event->id} after {$tries} tries.");
                    }
                }

                $client->last_event_id = $event->id;
                $client->save();
            }
        }
    }

    /** the same alert is saved once per user: send it once */
    private function notSeen(ErpClient $client, Event $event, string $type): bool
    {
        $key = 'erp_hook_sent:' . $client->id . ':' . md5($event->device_id . '|' . $type . '|' . $event->time);

        return Cache::add($key, 1, 3600);
    }

    private function send(ErpClient $client, Event $event, string $type): bool
    {
        $body = json_encode([
            'event_id'  => (int)$event->id,
            'imei'      => $event->device ? $event->device->imei : null,
            'type'      => $type,
            'time'      => ErpTime::out($event->time),
            'lat'       => $event->latitude !== null ? (float)$event->latitude : null,
            'lng'       => $event->longitude !== null ? (float)$event->longitude : null,
            'message'   => $event->getAttributes()['message'] ?? null,
            'speed_kmh' => $event->speed !== null ? round((float)$event->speed, 1) : null,
            // added for VMS: readable names (old receivers can ignore them)
            'device_name'   => $event->device ? $event->device->name : null,
            'plate_number'  => $event->device ? $event->device->plate_number : null,
            'geofence_id'   => $event->geofence_id ? (int)$event->geofence_id : null,
            'geofence_name' => $event->geofence ? $event->geofence->name : null,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        // checked again at send time (DNS can change): only the public internet, and we connect to the checked address
        $target = ErpSafe::resolveWebhook((string)$client->webhook_url);

        if ($target['error']) {
            $this->error("webhook of client #{$client->id} refused: " . $target['error']);

            return false;
        }

        $ch = curl_init($client->webhook_url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_FOLLOWLOCATION => false,                       // a redirect could lead to an internal address
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_RESOLVE        => [$target['host'] . ':' . $target['port'] . ':' . $target['ip']],
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'X-Event-Id: ' . $event->id,
                'X-Signature: sha256=' . hash_hmac('sha256', $body, (string)$client->webhook_secret),
            ],
        ]);

        curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code >= 200 && $code < 300) {
            $this->line("sent #{$event->id} {$type} -> {$code}");

            return true;
        }

        $this->error("webhook answered {$code} for event #{$event->id}");

        return false;
    }

    public static function mapType(Event $e): ?string
    {
        switch ($e->type) {
            case Event::TYPE_OVERSPEED:      return 'overspeed';
            case Event::TYPE_ZONE_IN:        return 'geofence_enter';
            case Event::TYPE_ZONE_OUT:       return 'geofence_exit';
            case Event::TYPE_IDLE_DURATION:  return 'long_idle';
            case Event::TYPE_UNPLUGGED:      return 'power_cut';
        }

        // alerts that come from the tracker itself arrive as "custom" events with a text
        $text = strtolower((string)($e->getAttributes()['message'] ?? ''));

        if ($text === '') {
            return null;
        }

        if (preg_match('/battery.*low|low.*battery/', $text) && strpos($text, 'external') === false && strpos($text, 'vehicle') === false) {
            return 'backup_battery_low';
        }

        if (preg_match('/power.*(cut|disconnect|unplug|off)|(cut|disconnect|unplug).*power|tamper|removing|removed|detach/', $text)) {
            return 'power_cut';
        }

        return null;
    }
}
