<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Support\Facades\View;

/**
 * Admin page "Server Status": shows what scripts/monitor-collect.php (root cron, every minute) saw on the server.
 * Read only: this page never runs a command, it only reads storage/app/monitor/status.json.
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

    private function status(): array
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
            ];
        }

        $age = max(0, time() - (int) ($data['generated_ts'] ?? 0));

        return [
            'available'    => true,
            'age'          => $age,
            'stale'        => $age > self::STALE_AFTER,
            'generated_at' => $data['generated_at'] ?? null,
            'host'         => $data['host'] ?? null,
            'summary'      => $data['summary'] ?? ['ok' => 0, 'warn' => 0, 'fail' => 0],
            'groups'       => $data['groups'],
        ];
    }
}
