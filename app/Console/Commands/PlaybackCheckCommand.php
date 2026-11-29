<?php namespace App\Console\Commands;

use Illuminate\Console\Command;
use Tobuli\Entities\Device;

/**
 * READ ONLY. Day by day: where does the Playback "Total KM" of one vehicle come from, and what is missing.
 *
 *   php artisan playback:check IMEI 2026-10-22 2026-11-16
 *
 * Counts distance with the same rules as the Playback page (Tobuli/Views/Frontend/Playback/index.blade.php, keep in
 * step). It does not correct a wrong tracker clock as the page does: see the badClock column.
 */
class PlaybackCheckCommand extends Command
{
    protected $signature = 'playback:check {imei : tracker IMEI}
        {from : first day, YYYY-MM-DD}
        {to? : last day, YYYY-MM-DD (default: same as from)}';

    protected $description = 'Read only: check a vehicle\'s playback distance and missing GPS data day by day, by IMEI';

    const MAX_DAYS = 93;

    /** rows the Playback page can load */
    const PAGE_LIMIT = 20000;

    public function handle()
    {
        $imei = trim($this->argument('imei'));
        $from = (string) $this->argument('from');
        $to   = (string) ($this->argument('to') ?: $from);

        if (!$this->isDay($from) || !$this->isDay($to) || $from > $to) {
            $this->error('Dates must be YYYY-MM-DD, and "to" must not be before "from".');
            return 1;
        }

        if ((strtotime($to) - strtotime($from)) / 86400 >= self::MAX_DAYS) {
            $this->error('Choose ' . self::MAX_DAYS . ' days or less.');
            return 1;
        }

        $device = Device::where('imei', $imei)->first();

        if (!$device) {
            $this->error("No vehicle with IMEI {$imei}.");
            return 1;
        }

        $this->line("Vehicle #{$device->id} {$device->name} | IMEI {$device->imei} | {$from} to {$to}");
        $this->line('Vehicle added on: ' . ($device->created_at ?: 'unknown'));

        try {
            $first = $device->positions()->orderBy('time', 'asc')->first();
            $last  = $device->positions()->orderBy('time', 'desc')->first();

            $this->line('All saved GPS data: ' . ($first->time ?? 'none') . ' -> ' . ($last->time ?? 'none'));

            // the web page asks for one extra day on each side, and gets the oldest rows first
            $asked = $device->positions()
                ->where('time', '>=', date('Y-m-d', strtotime("$from -1 day")) . ' 00:00:00')
                ->where('time', '<=', date('Y-m-d', strtotime("$to +1 day")) . ' 23:59:59')
                ->count();

            $rows = $device->positions()
                ->where('time', '>=', "$from 00:00:00")
                ->where('time', '<=', "$to 23:59:59")
                ->orderBy('time')->orderBy('id')
                ->cursor();

            list($days, $moves) = $this->analyse($device, $rows, $from, $to);
        } catch (\Throwable $e) {
            $this->error('Could not read positions: ' . $e->getMessage());
            return 1;
        }

        $this->report($days, $moves, $asked);

        return 0;
    }

    private function isDay(string $day): bool
    {
        $date = \DateTime::createFromFormat('Y-m-d', $day);

        return $date && $date->format('Y-m-d') === $day;
    }

    /** @return array [per day totals, movements of 1 km or more while data was missing] */
    private function analyse($device, $rows, string $from, string $to): array
    {
        $blank = ['points' => 0, 'drive' => 0, 'gapkm' => 0, 'gaps' => 0, 'longest' => 0, 'slow' => 0, 'jump' => 0, 'late' => 0];
        $days = [];

        for ($t = strtotime($from); $t <= strtotime($to); $t = strtotime('+1 day', $t)) {
            $days[date('Y-m-d', $t)] = $blank;
        }

        $moves = [];
        $prev = null;

        foreach ($rows as $p) {
            if ((float) $p->latitude == 0 && (float) $p->longitude == 0) {
                continue;
            }

            $cur = [(float) $p->latitude, (float) $p->longitude, strtotime($p->time), (int) $device->getSpeed($p)];
            $day = substr($p->time, 0, 10);
            $days[$day]['points']++;

            if (!empty($p->server_time) && strtotime($p->time) - strtotime($p->server_time) > 600) {
                $days[$day]['late']++;
            }

            if ($prev) {
                $seconds = $cur[2] - $prev[2];
                $hop = $this->km($prev, $cur);
                $type = $seconds > 300 ? 'gap' : (($prev[3] > 3 || $cur[3] > 3) ? 'drive' : 'stop');

                if ($seconds > 0 && $hop / ($seconds / 3600) > 150) {
                    $days[$day]['jump'] += $hop;
                } elseif ($type === 'drive') {
                    $days[$day]['drive'] += $hop;
                } elseif ($type === 'gap' && $hop >= 0.2) {
                    $days[$day]['gapkm'] += $hop;
                } elseif ($type === 'stop' && $hop >= 0.05) {
                    $days[$day]['slow'] += $hop;
                }

                if ($type === 'gap') {
                    $days[$day]['gaps']++;
                    $days[$day]['longest'] = max($days[$day]['longest'], $seconds);

                    if ($hop >= 1) {
                        $moves[] = [$hop, date('Y-m-d H:i', $prev[2]), date('Y-m-d H:i', $cur[2])];
                    }
                }
            }

            $prev = $cur;
        }

        return [$days, $moves];
    }

    private function km(array $a, array $b): float
    {
        $r = M_PI / 180;
        $x = sin(($b[0] - $a[0]) * $r / 2) ** 2 + cos($a[0] * $r) * cos($b[0] * $r) * sin(($b[1] - $a[1]) * $r / 2) ** 2;

        return 2 * 6371 * atan2(sqrt($x), sqrt(1 - $x));
    }

    private function report(array $days, array $moves, int $asked): void
    {
        $table = [];
        $sum = null;

        foreach ($days as $day => $d) {
            $table[] = $this->row($day, $d);

            if ($sum === null) {
                $sum = $d;
                continue;
            }

            foreach ($d as $k => $v) {
                $sum[$k] = $k === 'longest' ? max($sum[$k], $v) : $sum[$k] + $v;
            }
        }

        $table[] = $this->row('TOTAL', $sum);
        $this->table(['date', 'points', 'totalKM', 'gapKM', 'gaps', 'longest', 'slowKM', 'jumpKM', 'badClock'], $table);

        $this->line('gapKM  = straight line across missing data (already in totalKM, real road distance is unknown)');
        $this->line('slowKM = moved while speed was 3 or less (NOT counted)    jumpKM = over 150 km/h (NOT counted)');
        $this->line('badClock = points with a time ahead of the server');

        if ($moves) {
            rsort($moves);
            $this->line("\nBiggest movements while data was missing (straight line):");

            foreach (array_slice($moves, 0, 10) as $m) {
                $this->line(sprintf('  %6.1f km   %s -> %s', $m[0], $m[1], $m[2]));
            }
        }

        $empty = array_keys(array_filter($days, function ($d) {
            return !$d['points'];
        }));

        $this->line("\nSUMMARY");
        $this->line(sprintf('Total KM: %.1f', $sum['drive'] + $sum['gapkm']));
        $this->line('Days with no GPS data: ' . count($empty) . ' of ' . count($days)
            . ($empty ? ' (' . implode(', ', $empty) . ')' : ''));

        if ($asked > self::PAGE_LIMIT) {
            $this->warn("The web page asks for {$asked} rows but loads only " . self::PAGE_LIMIT
                . ': its newest data is cut off. Check a shorter period there.');
        }

        if ($sum['late']) {
            $this->warn("{$sum['late']} points have a wrong tracker clock. The web page corrects this, this check does not, so totals can differ.");
        }
    }

    private function row(string $label, array $d): array
    {
        return [
            $label, $d['points'], sprintf('%.1f', $d['drive'] + $d['gapkm']), sprintf('%.1f', $d['gapkm']), $d['gaps'],
            sprintf('%.1fh', $d['longest'] / 3600), sprintf('%.1f', $d['slow']), sprintf('%.1f', $d['jump']), $d['late'],
        ];
    }
}
