<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;

/**
 * MotoTrack: Admin > DB Backups - lists and downloads the daily database backups.
 *
 * The backups are made on Server 1 (scripts/server1/mototrack-backup.sh, root cron) and copied to every web server
 * into storage/app/db-backups (not public). This page only lists and streams those files; it never makes,
 * changes or deletes a backup. Admins only; every download is written to the Laravel log.
 */
class DbBackupsController
{
    const NAME = '/^mototrack-(portal|positions)-\d{4}-\d{2}-\d{2}\.sql\.gz$/';

    private function dir(): string
    {
        return storage_path('app/db-backups');
    }

    private function allowed(): void
    {
        $user = auth()->user();
        abort_unless($user && $user->isAdmin(), 403);
    }

    public function index()
    {
        $this->allowed();

        $dir = $this->dir();
        $status = is_file($dir . '/status.json') ? json_decode((string) @file_get_contents($dir . '/status.json'), true) : null;
        $files = [];

        foreach (is_dir($dir) ? (scandir($dir, SCANDIR_SORT_DESCENDING) ?: []) : [] as $name) {
            if (!preg_match(self::NAME, $name, $m) || !is_file($dir . '/' . $name)) {
                continue;
            }

            $files[] = [
                'name' => $name,
                'type' => $m[1] === 'portal' ? 'Portal database (full)' : 'GPS positions of one day',
                'size' => filesize($dir . '/' . $name),
                'time' => filemtime($dir . '/' . $name),
            ];
        }

        return View::make('Admin.DbBackups.index')->with([
            'files'  => $files,
            'status' => is_array($status) ? $status : null,
            'server' => env('SERVER_LABEL') ?: php_uname('n'),
        ]);
    }

    public function download(string $file)
    {
        $this->allowed();

        $path = $this->dir() . '/' . $file;
        abort_unless(preg_match(self::NAME, $file) && is_file($path), 404);

        Log::info('DB backup downloaded', [
            'file'   => $file,
            'user'   => optional(auth()->user())->email,
            'ip'     => request()->ip(),
            'server' => env('SERVER_LABEL') ?: php_uname('n'),
        ]);

        return response()->download($path, $file, ['Content-Type' => 'application/gzip']);
    }
}
