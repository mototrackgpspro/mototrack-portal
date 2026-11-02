<?php namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Tobuli\Entities\Device;
use Tobuli\Entities\User;
use Tobuli\Services\DeviceActivationLog;

/**
 * Device Activation Report: history of "GPS device activation" (setup SMS sent from the portal),
 * with the result of the SMS and whether the tracker connected afterwards.
 */
class DeviceActivationReportController extends Controller
{
    const MAX_DAYS = 92;

    public function index()
    {
        if (!$this->user->perm('reports', 'view')) {
            return redirect()->route('objects.index');
        }

        DeviceActivationLog::ensureTable();

        $search   = trim((string) request('search_phrase', ''));
        $deviceId = (int) request('device_id', 0);
        $status   = (string) request('status', '');

        $today  = date('Y-m-d');
        $defFrom = Carbon::parse($today)->subDays(29)->startOfDay();   // default: last 30 days
        $defTo   = Carbon::parse($today)->startOfDay();

        $fromDay  = $this->dateParts('from', $defFrom);
        $toDay    = $this->dateParts('to', $defTo);
        $fromTime = $this->timeParam('from_time', '00:00');
        $toTime   = $this->timeParam('to_time', '23:59');
        if ($fromDay->gt($toDay)) list($fromDay, $toDay) = [$toDay, $fromDay];
        if ($fromDay->diffInDays($toDay) >= self::MAX_DAYS) $fromDay = $toDay->copy()->subDays(self::MAX_DAYS - 1);

        // log times are written with date() in the server's own time zone (Asia/Dhaka)
        $dbFrom = $fromDay->format('Y-m-d') . ' ' . $fromTime . ':00';
        $dbTo   = $toDay->format('Y-m-d') . ' ' . $toTime . ':59';

        $allDevices = $this->user->accessibleDevices()->get(['id', 'name', 'plate_number', 'imei'])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
        $deviceIds = $allDevices->pluck('id')->all();
        $selectedDevice = $deviceId ? $allDevices->firstWhere('id', $deviceId) : null;
        if ($deviceId && !$selectedDevice) $deviceId = 0;

        $statusOptions = [
            'sent'      => 'Sent',
            'queued'    => 'Waiting to send',
            'failed'    => 'Failed',
            'partial'   => 'Partly sent',
            'connected' => 'Tracker connected',
            'no_data'   => 'Sent, no data yet',
        ];
        if ($status !== '' && !isset($statusOptions[$status])) $status = '';

        $rows = [];

        try {
            $q = DB::table(DeviceActivationLog::TABLE)
                ->where('created_at', '>=', $dbFrom)
                ->where('created_at', '<=', $dbTo)
                ->orderBy('id', 'desc');

            // admins see everything; everyone else only their own vehicles / their own activations
            if (!$this->user->isAdmin() && !$this->user->isNational()) {
                $q->where(function ($w) use ($deviceIds) {
                    $w->whereIn('device_id', $deviceIds ?: [0])->orWhere('user_id', $this->user->id);
                });
            }
            if ($deviceId) $q->where('device_id', $deviceId);
            if (in_array($status, ['sent', 'failed', 'partial'])) $q->where('status', $status);
            if ($status === 'queued') $q->whereIn('status', ['queued', 'sending']);
            if ($search !== '') {
                $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $search) . '%';
                $q->where(function ($w) use ($like) {
                    $w->where('device_name', 'like', $like)->orWhere('imei', 'like', $like)
                      ->orWhere('sim_number', 'like', $like)->orWhere('config_name', 'like', $like)
                      ->orWhere('apn_name', 'like', $like);
                });
            }

            $logs = $q->limit(5000)->get();

            $devices = Device::with('traccar')->whereIn('id', $logs->pluck('device_id')->filter()->unique()->all())->get()->keyBy('id');
            $users   = User::whereIn('id', $logs->pluck('user_id')->filter()->unique()->all())->get(['id', 'email'])->keyBy('id');

            foreach ($logs as $l) {
                $dev = $l->device_id ? $devices->get($l->device_id) : null;

                // did the tracker send data after the activation?
                $lastData = $dev && $dev->traccar ? (string) $dev->traccar->server_time : '';
                if (!$lastData || strpos($lastData, '0000') === 0) $lastData = '';
                $connected = $lastData && strtotime($lastData) >= strtotime($l->created_at);

                $st = $l->status;
                if (in_array($st, ['queued', 'sending']) && strtotime($l->created_at) < time() - 600) $st = 'stuck';

                if ($status === 'connected' && !$connected) continue;
                if ($status === 'no_data' && ($connected || $l->status !== 'sent')) continue;

                $rows[] = [
                    'id'         => $l->id,
                    'time'       => $l->created_at,
                    'sent_at'    => $l->sent_at,
                    'device'     => $l->device_name ?: ($dev->name ?? '-'),
                    'plate'      => $dev->plate_number ?? '',
                    'imei'       => $l->imei ?: '-',
                    'sim'        => $l->sim_number ?: '-',
                    'config'     => $l->config_name ?: '-',
                    'apn'        => $l->apn_name ?: '-',
                    'user'       => $l->user_id ? ($users->get($l->user_id)->email ?? '#' . $l->user_id) : '-',
                    'source'     => $l->source ?: '-',
                    'status'     => $st,
                    'error'      => $l->error,
                    'commands'   => json_decode((string) $l->commands, true) ?: [],
                    'results'    => json_decode((string) $l->results, true) ?: [],
                    'connected'  => $connected,
                    'last_data'  => $lastData,
                ];
            }
        } catch (\Throwable $e) {
            \Log::error('Device activation report: ' . $e->getMessage());
        }

        $summary = [
            'total'     => count($rows),
            'sent'      => count(array_filter($rows, function ($r) { return $r['status'] === 'sent'; })),
            'failed'    => count(array_filter($rows, function ($r) { return in_array($r['status'], ['failed', 'partial', 'stuck']); })),
            'connected' => count(array_filter($rows, function ($r) { return $r['connected']; })),
        ];

        $perPage = (int) request('per_page', 50);
        if (!in_array($perPage, [25, 50, 100, 200])) $perPage = 50;
        $page   = Paginator::resolveCurrentPage();
        $items  = new LengthAwarePaginator(
            array_slice($rows, ($page - 1) * $perPage, $perPage), count($rows), $perPage, $page,
            ['path' => Paginator::resolveCurrentPath(), 'query' => request()->query()]
        );

        $filter = [
            'from_day' => $fromDay->format('d'), 'from_month' => $fromDay->format('m'), 'from_year' => $fromDay->format('Y'), 'from_time' => $fromTime,
            'to_day'   => $toDay->format('d'),   'to_month'   => $toDay->format('m'),   'to_year'   => $toDay->format('Y'),   'to_time'   => $toTime,
        ];
        $date = $fromDay->format('Y-m-d');
        $generatedAt = date('d M Y H:i');

        return view('admin::Reports.device_activation')->with(compact(
            'items', 'allDevices', 'selectedDevice', 'deviceId', 'status', 'statusOptions', 'search',
            'filter', 'today', 'summary', 'generatedAt', 'date', 'perPage'
        ));
    }

    private function dateParts(string $prefix, Carbon $default): Carbon
    {
        $day = (int) request($prefix . '_day', 0);
        $month = (int) request($prefix . '_month', 0);
        $year = (int) request($prefix . '_year', 0);
        if (!$day || !$month || !$year || $year < 2000 || $year > 2100 || $month > 12) return $default->copy()->startOfDay();
        $day = min($day, Carbon::create($year, $month, 1)->daysInMonth);
        return Carbon::create($year, $month, $day)->startOfDay();
    }

    private function timeParam(string $key, string $default): string
    {
        $value = (string) request($key, $default);
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) ? $value : $default;
    }
}
