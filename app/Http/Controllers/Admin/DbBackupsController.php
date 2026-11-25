<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\View;

/**
 * MotoTrack: Admin > DB Backups - lists and downloads the daily database backups.
 *
 * The backups are made on Server 1 (scripts/server1/mototrack-backup.sh, root cron) and copied to every web server
 * into storage/app/db-backups (not public). This page lists, streams and deletes those files; it never makes or
 * changes a backup. Admins only; every download and delete is written to the Laravel log.
 *
 * Delete removes the copy on this server at once and asks Server 1 (shared Redis set DELETE_QUEUE) to remove the
 * original and the other web servers' copies - Server 1 does that within a minute (mototrack-backup --deletes).
 */
class DbBackupsController
{
    const NAME = '/^mototrack-(portal|positions)-\d{4}-\d{2}-\d{2}\.sql\.gz$/';

    /** shared Redis set (REDIS_HOST, db REDIS_DB): backups to delete everywhere, read by Server 1 */
    const DELETE_QUEUE = 'mototrack:backups:delete';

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

    public function destroy(string $file)
    {
        $this->allowed();
        abort_unless(preg_match(self::NAME, $file), 404);

        $path = $this->dir() . '/' . $file;
        $local = is_file($path) ? @unlink($path) : true;

        try {
            Redis::connection('default')->sadd(self::DELETE_QUEUE, $file);
            $queued = true;
        } catch (\Throwable $e) {
            $queued = false;
        }

        Log::info('DB backup deleted', [
            'file'   => $file,
            'user'   => optional(auth()->user())->email,
            'ip'     => request()->ip(),
            'server' => env('SERVER_LABEL') ?: php_uname('n'),
            'local'  => $local,
            'queued' => $queued,
        ]);

        $msg = !$local ? 'Could not delete the file on this server (permissions).'
            : (!$queued ? 'Deleted here, but Server 1 could not be told - delete it there by hand.'
                        : $file . ' deleted. The other copies are removed within a minute.');

        return redirect()->route('admin.db_backups.index')->with('dbbk_msg', $msg);
    }
}
