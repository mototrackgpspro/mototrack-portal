<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\View;

/**
 * MotoTrack: Admin > DB Backups - generates (on demand), lists and downloads the database backups.
 *
 * There is no automatic backup. "Generate backup" puts a request into the shared Redis (REQUEST_KEY); Server 1
 * (scripts/server1/mototrack-backup.sh, root cron every minute) sees it, dumps the portal database and copies the
 * file to every web server into storage/app/db-backups (not public). This page never runs mysqldump itself.
 * Admins only; every request, download and delete is written to the Laravel log.
 *
 * Delete removes the copy on this server at once and asks Server 1 (shared Redis set DELETE_QUEUE) to remove the
 * original and the other web servers' copies - Server 1 does that within a minute (mototrack-backup --deletes).
 */
class DbBackupsController
{
    const NAME = '/^mototrack-(portal|positions)-\d{4}-\d{2}-\d{2}(-\d{4})?\.sql\.gz$/';

    /** shared Redis set (REDIS_HOST, db REDIS_DB): backups to delete everywhere, read by Server 1 */
    const DELETE_QUEUE = 'mototrack:backups:delete';

    /** shared Redis keys read / written by Server 1: a requested backup, a backup running now */
    const REQUEST_KEY = 'mototrack:backups:request';
    const RUNNING_KEY = 'mototrack:backups:running';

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

        $requested = $running = null;
        try {
            $redis = Redis::connection('default');
            $requested = $redis->get(self::REQUEST_KEY);
            $running = $redis->get(self::RUNNING_KEY);
        } catch (\Throwable $e) {
        }

        return View::make('Admin.DbBackups.index')->with([
            'files'     => $files,
            'status'    => is_array($status) ? $status : null,
            'server'    => env('SERVER_LABEL') ?: php_uname('n'),
            'requested' => $requested ? (int) explode('|', $requested)[0] : null,
            'running'   => $running ? (int) $running : null,
        ]);
    }

    /** "Generate backup": ask Server 1 to make a portal database backup now (picked up within a minute) */
    public function generate()
    {
        $this->allowed();

        try {
            $redis = Redis::connection('default');

            if ($redis->get(self::RUNNING_KEY)) {
                $msg = 'A backup is already being made. It shows in the list when it is ready.';
            } else {
                $by = optional(auth()->user())->email ?: optional(auth()->user())->id;
                // NX: clicking twice asks for one backup only; EX: a request nobody picked up expires after 1 hour
                $new = $redis->set(self::REQUEST_KEY, time() . '|' . $by, 'EX', 3600, 'NX');
                $msg = $new ? 'Backup requested. Server 1 starts it within a minute; it shows in the list when it is ready.'
                            : 'A backup is already requested. It starts within a minute.';
            }
        } catch (\Throwable $e) {
            $msg = 'Could not reach Server 1 (Redis), so no backup was requested: ' . $e->getMessage();
        }

        Log::info('DB backup requested', [
            'user'   => optional(auth()->user())->email,
            'ip'     => request()->ip(),
            'server' => env('SERVER_LABEL') ?: php_uname('n'),
            'result' => $msg,
        ]);

        return redirect()->route('admin.db_backups.index')->with('dbbk_msg', $msg);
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
