<?php
/**
 * MotoTrack server monitor - collector.
 *
 * Run by root's cron every minute (see DEPLOYMENT notes in the Server Status page):
 *   * * * * * /usr/bin/php /var/www/mototrack/scripts/monitor-collect.php >> /var/log/mototrack-monitor.log 2>&1
 *
 * READ ONLY. It looks at the services, the data flow, the scheduler and the deploy, and writes the result to
 *   storage/app/monitor/status.json
 * which the admin page "Server Status" shows. It never restarts, changes, clears or deletes anything, does not
 * boot Laravel (so it leaves no root-owned files behind) and keeps no secrets. From .env it reads the DB name and, only
 * when MySQL / Redis are on another server (DB_HOST / REDIS_HOST not local), their login, which it hands to mysql /
 * redis-cli for this run and never writes into the status file.
 */

date_default_timezone_set('Asia/Dhaka');

$APP = dirname(__DIR__);
$OUT_DIR = $APP . '/storage/app/monitor';
$started = microtime(true);
$groups = [];

// ---------------------------------------------------------------- helpers

/** Runs a fixed command with a time limit and returns its trimmed output (empty when it fails). */
function sh($cmd, $timeout = 8)
{
    $out = @shell_exec('timeout ' . (int) $timeout . ' ' . $cmd . ' 2>/dev/null');

    return trim((string) $out);
}

function add(&$groups, $group, $name, $status, $detail, $hint = null)
{
    if (!isset($groups[$group])) {
        $groups[$group] = [];
    }

    $groups[$group][] = ['name' => $name, 'status' => $status, 'detail' => $detail, 'hint' => $hint];
}

function human_age($seconds)
{
    $seconds = (int) $seconds;

    if ($seconds < 90) {
        return $seconds . ' sec';
    }
    if ($seconds < 5400) {
        return round($seconds / 60) . ' min';
    }
    if ($seconds < 172800) {
        return round($seconds / 3600, 1) . ' h';
    }

    return round($seconds / 86400, 1) . ' days';
}

function env_value($file, $key)
{
    if (!is_readable($file)) {
        return null;
    }

    foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
        if (preg_match('/^' . preg_quote($key, '/') . '=(.*)$/', $line, $m)) {
            return trim($m[1], " \t\"'");
        }
    }

    return null;
}

/** MotoTrack: true when the .env host is this server (several servers: DB and Redis can be on another one). */
function is_local_host($host)
{
    return $host === null || $host === '' || in_array(strtolower($host), ['127.0.0.1', 'localhost', '::1'], true);
}

/** Extra mysql options for a database on another server; empty for a local one (root socket, as before). */
$MYSQL_OPTS = '';

/**
 * One row of a query, or null; $error gets mysql's own message.
 * MotoTrack: Node 3 (BD) reads the main DB on Server 1 over a ~290 ms internet link, where a lost packet now and then
 * makes one connection hang past the limit. Tried twice, so one dropped connection no longer pops up as "DB down".
 */
function mysql_row($db, $sql, &$error = null)
{
    global $MYSQL_OPTS;

    $cmd = 'timeout 10 mysql ' . $MYSQL_OPTS . '--connect-timeout=6 -N -B ' . escapeshellarg($db) . ' -e ' . escapeshellarg($sql) . ' 2>&1';

    for ($try = 1; $try <= 2; $try++) {
        $lines = [];
        @exec($cmd, $lines, $code);
        $lines = array_values(array_filter($lines, function ($l) { return strpos($l, 'Using a password') === false; }));

        if ($code === 0 && isset($lines[0]) && $lines[0] !== '') {
            $error = null;

            return preg_split('/\t/', $lines[0]);
        }

        $error = $code === 124 ? 'no answer within 10 sec' : (trim((string) end($lines)) ?: 'mysql exit code ' . $code);
        if ($try === 1) {
            sleep(2);
        }
    }

    return null;
}

/** True when a systemd unit is installed on this server. */
function unit_installed($unit)
{
    return sh('systemctl list-unit-files --no-legend ' . escapeshellarg($unit . '.service')) !== '';
}

/**
 * MotoTrack: web traffic of this server, read from the end of the nginx access log (no nginx change needed).
 * Counts the last $window minutes: requests, status classes, busiest paths and, when the log line ends with
 * "host=$host rt=$request_time" (DEPLOY notes), only the portal's $hosts and response times. Static files and
 * socket.io polling are not counted. Also keeps a per-minute count in $historyFile (last 24 h) for the chart.
 * Reads at most the last 40 MB of the log, so it stays fast.
 */
function traffic_scan($log, $now, $historyFile, array $hosts = [], $window = 5)
{
    if (!is_readable($log)) {
        return null;
    }

    $fh = fopen($log, 'rb');
    $size = filesize($log);
    fseek($fh, max(0, $size - 40 * 1048576));
    if ($size > 40 * 1048576) {
        fgets($fh); // skip the cut first line
    }

    $from = $now - $window * 60;
    $t = ['requests' => 0, 's2xx' => 0, 's3xx' => 0, 's4xx' => 0, 's5xx' => 0, 'times' => [], 'paths' => [], 'minutes' => [], 'has_host' => false];
    $re = '/\[(\d{2}\/\w{3}\/\d{4}:\d{2}:\d{2}:\d{2} [+-]\d{4})\] "(?:[A-Z]+ )?([^ "?]*)[^"]*" (\d{3}) .*?(?:\shost=(\S+))?(?:\s(?:rt=)?(\d+\.\d{3}))?\s*$/';
    // static files, socket.io polling and the Server Status page's own refresh calls are not user traffic
    $static = '/(\.(css|js|map|png|jpe?g|gif|svg|ico|webp|woff2?|ttf|eot)$)|^\/socket\.io\/|^\/admin\/server-status/i';

    while (($line = fgets($fh)) !== false) {
        if (!preg_match($re, $line, $m)) {
            continue;
        }
        $d = DateTime::createFromFormat('d/M/Y:H:i:s O', $m[1]);
        if (!$d || ($ts = $d->getTimestamp()) < $from - 3600 || $ts > $now + 60) {
            continue;
        }
        if (isset($m[4]) && $m[4] !== '') {
            $t['has_host'] = true;
            if ($hosts && !in_array(strtolower($m[4]), $hosts, true)) {
                continue; // another site on this server (myteam, phpMyAdmin, ...)
            }
        }
        if (preg_match($static, $m[2])) {
            continue;
        }

        $minute = $ts - $ts % 60;
        $status = (int) $m[3];
        if (!isset($t['minutes'][$minute])) {
            $t['minutes'][$minute] = [0, 0];
        }
        $t['minutes'][$minute][0]++;
        if ($status >= 500) {
            $t['minutes'][$minute][1]++;
        }

        if ($ts < $from) {
            continue; // older lines only feed the history
        }

        $t['requests']++;
        $class = 's' . intdiv($status, 100) . 'xx';
        if (isset($t[$class])) {
            $t[$class]++;
        }
        if (isset($m[5]) && $m[5] !== '') {
            $t['times'][] = (float) $m[5];
        }
        $path = preg_replace('/\/\d+(?=\/|$)/', '/{id}', $m[2]); // group /devices/123 and /devices/456
        $t['paths'][$path] = ($t['paths'][$path] ?? 0) + 1;
    }
    fclose($fh);

    // per-minute history, last 24 h, kept between runs
    $history = is_file($historyFile) ? (array) json_decode((string) @file_get_contents($historyFile), true) : [];
    foreach ($t['minutes'] as $minute => $counts) {
        $history[$minute] = $counts;
    }
    foreach (array_keys($history) as $minute) {
        if ($minute < $now - 86400) {
            unset($history[$minute]);
        }
    }
    ksort($history);
    @file_put_contents($historyFile . '.tmp', json_encode($history));
    @rename($historyFile . '.tmp', $historyFile);

    sort($t['times']);
    $n = count($t['times']);
    arsort($t['paths']);

    // 10-minute buckets for the chart: [bucket start, requests per minute]
    $buckets = [];
    foreach ($history as $minute => $counts) {
        $b = $minute - $minute % 600;
        $buckets[$b] = ($buckets[$b] ?? 0) + $counts[0];
    }
    $chart = [];
    foreach ($buckets as $b => $count) {
        if ($b + 600 > $now) {
            continue; // unfinished 10 minutes would read too low
        }
        $chart[] = [(int) $b, round($count / 10, 1)];
    }

    return [
        'window_min' => $window,
        'requests'   => $t['requests'],
        'per_min'    => round($t['requests'] / $window, 1),
        'status'     => ['2xx' => $t['s2xx'], '3xx' => $t['s3xx'], '4xx' => $t['s4xx'], '5xx' => $t['s5xx']],
        'error_pct'  => $t['requests'] ? round($t['s5xx'] / $t['requests'] * 100, 2) : 0,
        'avg_ms'     => $n ? (int) round(array_sum($t['times']) / $n * 1000) : null,
        'p95_ms'     => $n ? (int) round($t['times'][max(0, (int) ceil($n * 0.95) - 1)] * 1000) : null,
        'top_paths'  => array_slice($t['paths'], 0, 5, true),
        'has_host'   => $t['has_host'],
        'hosts'      => $hosts,
        'history'    => $chart,
    ];
}

try {
    // ------------------------------------------------------------ 0. where DB and Redis are
    // MotoTrack: with several servers MySQL / Redis can be on another server (.env DB_HOST / REDIS_HOST).
    // Local host (or not set) = exactly as before: local services, root socket, no password.
    $envFile = $APP . '/.env';
    $dbHost = env_value($envFile, 'DB_HOST');
    $dbPort = env_value($envFile, 'DB_PORT') ?: '3306';
    $dbRemote = !is_local_host($dbHost) || (int) $dbPort !== 3306;
    $redisHost = env_value($envFile, 'REDIS_HOST');
    $redisRemote = !is_local_host($redisHost);
    $workersOff = in_array(strtolower((string) env_value($envFile, 'WORKERS_ENABLED')), ['false', '0', 'no', 'off'], true);
    // TRACCAR_ENABLED=false: Traccar runs on another server (it may still be installed here, stopped)
    $traccarOff = $workersOff || in_array(strtolower((string) env_value($envFile, 'TRACCAR_ENABLED')), ['false', '0', 'no', 'off'], true);

    // MotoTrack: a web server with its own read-only copy of the main database (DB_READ_HOST = this server)
    $readHost = env_value($envFile, 'DB_READ_HOST');
    $localCopy = $readHost !== null && $readHost !== '' && is_local_host($readHost);
    // MotoTrack: Redis for the cache on this server while REDIS_HOST is the shared one (REDIS_CACHE_HOST = this server)
    $cacheRedisHost = env_value($envFile, 'REDIS_CACHE_HOST');
    $localCacheRedis = $redisRemote && $cacheRedisHost !== null && $cacheRedisHost !== '' && is_local_host($cacheRedisHost);
    // MotoTrack: name of this server on the Server Status page (SERVER_LABEL in .env, otherwise the host name)
    $serverLabel = env_value($envFile, 'SERVER_LABEL') ?: php_uname('n');

    $REDIS = 'redis-cli';
    if ($redisRemote) {
        $REDIS .= ' -h ' . escapeshellarg($redisHost) . ' -p ' . escapeshellarg(env_value($envFile, 'REDIS_PORT') ?: '6379');
        $redisPass = env_value($envFile, 'REDIS_PASSWORD');
        if ($redisPass !== null && $redisPass !== '' && strtolower($redisPass) !== 'null') {
            putenv('REDISCLI_AUTH=' . $redisPass); // passed to redis-cli only, never shown or saved
        }
    }
    $queueDb = env_value($envFile, 'REDIS_DB');
    $REDIS_QUEUE = $REDIS . ' -n ' . escapeshellarg($queueDb !== null && $queueDb !== '' ? $queueDb : '1');

    if ($dbRemote) {
        $cnf = tempnam(sys_get_temp_dir(), 'mtmon');
        @chmod($cnf, 0600);
        file_put_contents($cnf, "[client]\nprotocol=TCP\nhost=" . $dbHost . "\nport=" . $dbPort
            . "\nuser=" . (env_value($envFile, 'web_username') ?: env_value($envFile, 'DB_USERNAME'))
            . "\npassword=\"" . addcslashes((string) (env_value($envFile, 'web_password') ?: env_value($envFile, 'DB_PASSWORD')), "\"\\") . "\"\n");
        register_shutdown_function(function () use ($cnf) { @unlink($cnf); });
        $MYSQL_OPTS = '--defaults-extra-file=' . escapeshellarg($cnf) . ' ';
    }

    // ------------------------------------------------------------ 1. services
    $services = [
        ['Traccar (GPS receiver)', 'traccar'],
        ['Redis', 'redis-server'],
        ['MySQL', 'mysql'],
        ['Nginx (web server)', 'nginx'],
        ['Cron', 'cron'],
        ['Supervisor', 'supervisor'],
    ];

    foreach ($services as $svc) {
        // MotoTrack: several servers - what runs on another server is not listed for this one
        if (($svc[1] === 'redis-server' && $redisRemote) || ($svc[1] === 'mysql' && $dbRemote)
            || ($svc[1] === 'traccar' && ($traccarOff || !unit_installed('traccar')))) {
            continue;
        }

        $state = sh('systemctl is-active ' . escapeshellarg($svc[1]));
        add($groups, 'Services', $svc[0], $state === 'active' ? 'ok' : 'fail',
            $state === '' ? 'not found' : $state,
            $state === 'active' ? null : 'Service is not running on the server.');
    }

    // MotoTrack: this server reads from its own copy of the main database - is the copy running and up to date?
    if ($localCopy) {
        $rep = sh('mysql -e ' . escapeshellarg('SHOW REPLICA STATUS\G'), 10);
        $io = preg_match('/Replica_IO_Running:\s*(\S+)/', $rep, $m) ? $m[1] : '';
        $sqlRun = preg_match('/Replica_SQL_Running:\s*(\S+)/', $rep, $m) ? $m[1] : '';
        $behind = preg_match('/Seconds_Behind_Source:\s*(\S+)/', $rep, $m) ? $m[1] : 'NULL';
        $err = preg_match('/Last_(?:IO|SQL)_Error:\s*(\S.*)/', $rep, $m) ? trim($m[1]) : '';

        if ($rep === '') {
            $status = 'fail';
            $detail = 'no copy found (MySQL not answering, or replication is not set up)';
        } elseif ($io === 'Yes' && $sqlRun === 'Yes' && is_numeric($behind)) {
            $status = $behind <= 60 ? 'ok' : ($behind <= 600 ? 'warn' : 'fail');
            $detail = 'running (IO ' . $io . ', SQL ' . $sqlRun . '), ' . human_age((int) $behind) . ' behind';
        } else {
            $status = 'fail';
            $detail = 'IO ' . ($io ?: '?') . ', SQL ' . ($sqlRun ?: '?') . ($err !== '' ? ' - ' . mb_substr($err, 0, 160) : '');
        }

        add($groups, 'Services', 'MySQL copy (this server)', $status, $detail,
            $status === 'ok' ? null : 'This server shows old data until the copy catches up. Check: mysql -e "SHOW REPLICA STATUS\G"');

        // Is the copy really receiving changes? The place it has read up to (log file + position) must keep moving, because
        // the main database is written all the time. Compared with the previous run (one minute ago), kept in a small file.
        $copyFile = preg_match('/^\s*Source_Log_File:\s*(\S+)/m', $rep, $m) ? $m[1] : '';
        $copyPos = preg_match('/Exec_Source_Log_Pos:\s*(\d+)/', $rep, $m) ? $m[1] : '';
        $stateFile = $OUT_DIR . '/copy_state.json';
        $prev = is_file($stateFile) ? json_decode((string) @file_get_contents($stateFile), true) : null;
        $movedAt = time();
        if (is_array($prev) && ($prev['file'] ?? '') === $copyFile && ($prev['pos'] ?? '') === $copyPos) {
            $movedAt = (int) ($prev['moved_at'] ?? time());
        }
        if ($copyFile !== '' && is_dir($OUT_DIR)) {
            @file_put_contents($stateFile, json_encode(['file' => $copyFile, 'pos' => $copyPos, 'moved_at' => $movedAt]));
        }
        $still = time() - $movedAt;
        if ($copyFile === '') {
            add($groups, 'Services', 'MySQL copy is receiving changes', 'fail', 'no replication position found');
        } else {
            add($groups, 'Services', 'MySQL copy is receiving changes', $still <= 300 ? 'ok' : ($still <= 900 ? 'warn' : 'fail'),
                $copyFile . ' @ ' . $copyPos . ', last moved ' . ($still < 90 ? 'just now' : human_age($still) . ' ago'),
                $still <= 300 ? null : 'The copy has stopped receiving changes from the main database. Check the link to it and: mysql -e "SHOW REPLICA STATUS\G"');
        }

        // The newest position written on THIS copy (not on the main database): compare it with "Newest position saved" below
        // The copy may name the database differently from the main server (replication rewrites it, e.g. mototrack_portal ->
        // gpswox_web): the name is taken from "Replicate_Rewrite_DB" of the replication settings.
        $copyDb = env_value($APP . '/.env', 'DB_DATABASE') ?: 'gpswox_web';
        $rewrites = preg_match('/Replicate_Rewrite_DB:\s*(.*)/', $rep, $m) ? $m[1] : '';
        if (preg_match_all('/\((\w+),(\w+)\)/', $rewrites, $maps, PREG_SET_ORDER)) {
            foreach ($maps as $map) {
                if ($map[1] === $copyDb) {
                    $copyDb = $map[2];
                }
            }
        }
        $copyNewest = sh('mysql -N -B ' . escapeshellarg($copyDb)
            . ' -e ' . escapeshellarg('SELECT IFNULL(TIMESTAMPDIFF(SECOND, MAX(server_time), NOW()), -1) FROM traccar_devices'), 10);
        if ($copyNewest === '' || !is_numeric($copyNewest) || (int) $copyNewest < 0) {
            add($groups, 'Services', 'MySQL copy: newest position', 'warn', 'could not read it from the copy (database ' . $copyDb . ')');
        } else {
            $newest = (int) $copyNewest;
            add($groups, 'Services', 'MySQL copy: newest position', $newest <= 180 ? 'ok' : ($newest <= 600 ? 'warn' : 'fail'),
                'written on this copy ' . human_age($newest) . ' ago',
                $newest <= 180 ? null : 'The copy holds no recent positions. Compare with "Newest position saved" on the main server.');
        }
    }

    // MotoTrack: the cache Redis on this server (REDIS_CACHE_HOST local)
    if ($localCacheRedis) {
        $cachePing = sh('redis-cli ping');
        add($groups, 'Services', 'Redis (cache, this server)', $cachePing === 'PONG' ? 'ok' : 'fail',
            $cachePing === 'PONG' ? 'PONG' : 'no answer', $cachePing === 'PONG' ? null : 'Run: systemctl status redis-server');
    }

    $fpm = sh("systemctl list-units --type=service --state=running --no-legend --plain 'php*-fpm*' | awk '{print $1}' | head -n 1");
    add($groups, 'Services', 'PHP-FPM (web app)', $fpm !== '' ? 'ok' : 'fail', $fpm !== '' ? $fpm . ' running' : 'not running');

    // supervisor programs: insert / events exit cleanly after a short run and are started again at once, so
    // STARTING / EXITED are normal for them for a moment; only FATAL / STOPPED / BACKOFF / UNKNOWN are failures.
    $programs = [
        'gpswox-insert'       => ['Position insert worker', true],
        'mototrack-events'    => ['Events worker (alerts)', true],
        'mototrack-scheduler' => ['Scheduler', false],
    ];
    $sup = sh('supervisorctl status');

    if ($sup === '') {
        add($groups, 'Workers', 'Supervisor programs', 'warn', 'could not read supervisorctl status');
    } else {
        $seen = [];

        foreach (preg_split('/\R/', $sup) as $line) {
            $parts = preg_split('/\s+/', trim($line), 3);
            if (count($parts) < 2) {
                continue;
            }

            $program = preg_replace('/:.*/', '', $parts[0]);
            if (!isset($programs[$program])) {
                continue;
            }

            $seen[$program] = true;
            list($label, $tolerant) = $programs[$program];
            $state = $parts[1];
            $info = $parts[2] ?? '';

            // MotoTrack: WORKERS_ENABLED=false - another server runs the insert / events workers and the scheduler
            // Stopped as it should be = not listed; still running here = warning.
            if ($workersOff) {
                if (!in_array($state, ['STOPPED', 'EXITED'], true)) {
                    add($groups, 'Workers', $label, 'warn', trim($state . ' ' . $info) . ' (WORKERS_ENABLED=false: another server runs it)',
                        'It should be stopped on this server, or it can run twice: supervisorctl stop ' . $program . ($tolerant ? ':*' : ''));
                }
                continue;
            }

            if ($state === 'RUNNING') {
                $status = 'ok';
            } elseif ($tolerant && in_array($state, ['STARTING', 'EXITED'], true)) {
                $status = 'ok';
            } else {
                $status = 'fail';
            }

            add($groups, 'Workers', $label, $status, trim($state . ' ' . $info),
                $status === 'fail' ? 'Worker is not running. Check: supervisorctl status' : null);
        }

        foreach ($programs as $program => $meta) {
            if (empty($seen[$program]) && !$workersOff) {
                add($groups, 'Workers', $meta[0], 'fail', 'not found in supervisor');
            }
        }
    }

    $pm2 = sh('pm2 jlist', 10);
    $pos = strpos($pm2, '[');
    $list = $pos === false ? null : json_decode(substr($pm2, $pos), true);

    if (!is_array($list) && sh('sh -c ' . escapeshellarg('command -v pm2')) === '' && !is_file('/usr/local/bin/pm2') && !is_file('/usr/bin/pm2')) {
        // MotoTrack: several servers - the live map socket runs on another server: not listed here
    } elseif (!is_array($list)) {
        add($groups, 'Workers', 'Live map socket (pm2)', 'warn', 'could not read pm2');
    } else {
        $found = false;

        foreach ($list as $proc) {
            if (($proc['name'] ?? '') !== 'socket') {
                continue;
            }

            $found = true;
            $state = $proc['pm2_env']['status'] ?? 'unknown';
            add($groups, 'Workers', 'Live map socket (pm2)', $state === 'online' ? 'ok' : 'fail',
                $state . ', restarts: ' . ($proc['pm2_env']['restart_time'] ?? 0),
                $state === 'online' ? null : 'Run: pm2 restart socket');
        }

        if (!$found) {
            add($groups, 'Workers', 'Live map socket (pm2)', 'fail', 'process "socket" not found in pm2');
        }
    }

    // ------------------------------------------------------------ 2. live data
    $ping = sh($REDIS . ' ping');
    add($groups, 'Live data', 'Redis answers', $ping === 'PONG' ? 'ok' : 'fail', $ping === 'PONG' ? 'PONG' : 'no answer');

    if ($ping === 'PONG') {
        $aof = sh($REDIS . " info persistence | grep aof_last_write_status | cut -d: -f2 | tr -d '\\r'");
        if ($aof !== '') {
            add($groups, 'Live data', 'Redis saves its data', $aof === 'ok' ? 'ok' : 'fail', 'last write: ' . $aof);
        }

        $backlog = (int) sh($REDIS . ' llen list.imeis');
        add($groups, 'Live data', 'Positions waiting to be inserted', $backlog < 1000 ? 'ok' : ($backlog < 5000 ? 'warn' : 'fail'),
            $backlog . ' devices in the queue',
            $backlog < 1000 ? null : 'The insert worker is behind. Check the Workers group above.');
    }

    $dbName = env_value($APP . '/.env', 'DB_DATABASE') ?: 'gpswox_web';
    $row = mysql_row($dbName, 'SELECT IFNULL(TIMESTAMPDIFF(SECOND, MAX(server_time), NOW()), -1), COUNT(*), '
        . 'IFNULL(SUM(server_time > NOW() - INTERVAL 10 MINUTE), 0) FROM traccar_devices', $dbError);

    if ($row === null || count($row) < 3) {
        add($groups, 'Live data', 'Newest position saved', 'fail',
            'could not read the database (' . substr((string) ($dbError ?: 'unexpected answer'), 0, 160) . ')',
            $dbRemote ? 'Failed twice in a row. Check the link to the DB server ' . $dbHost . ' and that MySQL there answers.' : null);
    } else {
        $age = (int) $row[0];
        $total = (int) $row[1];
        $recent = (int) $row[2];

        if ($age < 0) {
            add($groups, 'Live data', 'Newest position saved', 'warn', 'no data yet');
        } else {
            add($groups, 'Live data', 'Newest position saved', $age <= 180 ? 'ok' : ($age <= 600 ? 'warn' : 'fail'),
                human_age($age) . ' ago',
                $age <= 180 ? null : 'No new GPS data is being saved. Check Traccar and the insert worker.');
        }

        add($groups, 'Live data', 'Devices heard in the last 10 minutes', $recent > 0 ? 'ok' : 'warn', $recent . ' of ' . $total . ' devices');
    }

    // ------------------------------------------------------------ 3. scheduler / cron
    $schedLog = $APP . '/storage/logs/scheduler.log';
    // MotoTrack: with WORKERS_ENABLED=false the scheduler runs on another server: not listed here
    if (!$workersOff && is_file($schedLog)) {
        $age = time() - filemtime($schedLog);
        add($groups, 'Scheduler & queues', 'Scheduler last ran a job', $age <= 180 ? 'ok' : ($age <= 600 ? 'warn' : 'fail'),
            human_age($age) . ' ago', $age <= 180 ? null : 'Scheduled jobs are not running. Check the scheduler program.');
    } elseif (!$workersOff) {
        add($groups, 'Scheduler & queues', 'Scheduler last ran a job', 'warn', 'scheduler.log not found');
    }

    foreach (['default', 'send'] as $queue) {
        if ($ping !== 'PONG') {
            break;
        }

        $waiting = (int) sh($REDIS_QUEUE . ' llen ' . escapeshellarg('queues:' . $queue));
        $delayed = (int) sh($REDIS_QUEUE . ' zcard ' . escapeshellarg('queues:' . $queue . ':delayed'));
        add($groups, 'Scheduler & queues', 'Queue "' . $queue . '"', $waiting < 500 ? 'ok' : ($waiting < 5000 ? 'warn' : 'fail'),
            $waiting . ' waiting, ' . $delayed . ' delayed');
    }

    $todayLog = $APP . '/storage/logs/laravel-' . date('Y-m-d') . '.log';
    if (is_file($todayLog)) {
        $errors = (int) sh('grep -ac ' . escapeshellarg('production.ERROR') . ' ' . escapeshellarg($todayLog), 15);
        add($groups, 'Scheduler & queues', 'App errors logged today', $errors < 100 ? 'ok' : ($errors < 1000 ? 'warn' : 'fail'),
            $errors . ' error lines in ' . basename($todayLog));
    }

    // ------------------------------------------------------------ 3b. cron jobs outside Laravel (crontab)
    // Every crontab line of root and www-data. When the line writes to a log file (">> file.log"), its last line
    // and when it was written are shown; a recent line with ALERT / ERROR / FAIL is a warning.
    foreach (['root', 'www-data'] as $cronUser) {
        $tab = sh('crontab -l -u ' . escapeshellarg($cronUser));

        foreach (preg_split('/\R/', $tab) as $line) {
            $line = trim($line);

            if ($line === '' || $line[0] === '#' || preg_match('/^[A-Z_]+=/', $line)) {
                continue;
            }

            if (preg_match('/^(@\w+)\s+(.*)$/', $line, $m)) {
                $when = $m[1];
                $command = $m[2];
            } else {
                $parts = preg_split('/\s+/', $line, 6);
                if (count($parts) < 6) {
                    continue;
                }
                $when = implode(' ', array_slice($parts, 0, 5));
                $command = $parts[5];
            }

            $status = 'ok';
            $hint = null;
            $detail = $command;

            if (preg_match('/>>?\s*(\/\S+)/', $command, $m) && $m[1] !== '/dev/null') {
                $log = $m[1];

                if (is_file($log)) {
                    $age = time() - filemtime($log);
                    $lastLine = sh('tail -n 1 ' . escapeshellarg($log));
                    $detail .= ' | log written ' . human_age($age) . ' ago' . ($lastLine !== '' ? ': ' . mb_substr($lastLine, 0, 200) : '');

                    if ($age < 86400 && preg_match('/\b(ALERT|ERROR|FAIL|FATAL|cannot)\b/i', $lastLine)) {
                        $status = 'warn';
                        $hint = 'Its last log line reports a problem (see above). Full log: ' . $log;
                    }
                } else {
                    $detail .= ' | log not written yet';
                }
            }

            add($groups, 'Cron jobs (crontab)', $cronUser . ' - ' . $when, $status, $detail, $hint);
        }
    }

    // ------------------------------------------------------------ 4. payments and deploy
    if (is_file($todayLog)) {
        $line = sh('tail -n 4000 ' . escapeshellarg($todayLog) . ' | grep -a ' . escapeshellarg('DgepayGateway: authenticate response') . ' | tail -n 1', 10);

        if ($line === '') {
            add($groups, 'Payments & deploy', 'DGePay payment gateway', 'ok', 'no payment activity today');
        } else {
            $code = preg_match('/"http_code":(\d+)/', $line, $m) ? (int) $m[1] : 0;
            $time = preg_match('/^\[([^\]]+)\]/', $line, $t) ? $t[1] : '';
            add($groups, 'Payments & deploy', 'DGePay payment gateway', $code === 200 ? 'ok' : 'fail',
                'last login answer: HTTP ' . $code . ($time ? ' at ' . $time : ''),
                $code === 200 ? null : 'DGePay refused the server (403 means the IP or request rate is blocked). Customers cannot pay online.');
        }
    } else {
        add($groups, 'Payments & deploy', 'DGePay payment gateway', 'ok', 'no payment activity today');
    }

    $versionFile = $APP . '/storage/app/deployed_version.json';
    $version = is_file($versionFile) ? json_decode((string) file_get_contents($versionFile), true) : null;
    if (is_array($version)) {
        add($groups, 'Payments & deploy', 'Version running now', 'ok',
            ($version['short'] ?? '?') . ' - ' . ($version['subject'] ?? '') . ' (deployed ' . ($version['deployed_at'] ?? '?') . ')');
    } else {
        add($groups, 'Payments & deploy', 'Version running now', 'warn', 'no deploy record yet');
    }

    $history = $APP . '/storage/logs/deploy-history.log';
    if (is_file($history)) {
        $last = sh('tail -n 1 ' . escapeshellarg($history));
        $parts = array_map('trim', explode('|', $last));
        $failed = isset($parts[1]) && $parts[1] === 'FAILED';
        add($groups, 'Payments & deploy', 'Last deploy', $failed ? 'fail' : 'ok', $last === '' ? 'no deploys yet' : $last,
            $failed ? 'The last deploy failed. Open storage/logs/deploy.log on the server or the GitHub Actions run.' : null);
    }

    // ------------------------------------------------------------ 5. the server itself
    $total = @disk_total_space('/');
    $free = @disk_free_space('/');
    if ($total > 0) {
        $used = round(100 - ($free / $total * 100));
        add($groups, 'Server', 'Disk space used', $used < 80 ? 'ok' : ($used < 90 ? 'warn' : 'fail'),
            $used . '% used, ' . round($free / 1073741824, 1) . ' GB free');
    }

    $mem = @file_get_contents('/proc/meminfo');
    if ($mem && preg_match('/MemTotal:\s+(\d+)/', $mem, $a) && preg_match('/MemAvailable:\s+(\d+)/', $mem, $b)) {
        $pct = round($b[1] / $a[1] * 100);
        add($groups, 'Server', 'Memory available', $pct > 15 ? 'ok' : ($pct > 7 ? 'warn' : 'fail'),
            $pct . '% free (' . round($b[1] / 1048576, 1) . ' GB of ' . round($a[1] / 1048576, 1) . ' GB)');
    }

    $load = function_exists('sys_getloadavg') ? sys_getloadavg() : null;
    $cores = max(1, (int) sh('nproc'));
    if ($load) {
        $l = round($load[0], 2);
        add($groups, 'Server', 'CPU load (1 min)', $l < $cores ? 'ok' : ($l < $cores * 2 ? 'warn' : 'fail'), $l . ' with ' . $cores . ' CPU cores');
    }
    // ------------------------------------------------------------ 6. web traffic (load balancing)
    // MotoTrack: NGINX_ACCESS_LOG in .env when the site logs somewhere else
    // PORTAL_HOSTS in .env (comma list); default: the APP_URL host with and without www
    $portalHosts = array_filter(array_map('trim', explode(',', strtolower((string) env_value($envFile, 'PORTAL_HOSTS')))));
    if (!$portalHosts && ($appHost = strtolower((string) parse_url((string) env_value($envFile, 'APP_URL'), PHP_URL_HOST)))) {
        $bare = preg_replace('/^www\./', '', $appHost);
        $portalHosts = [$bare, 'www.' . $bare];
    }
    $traffic = traffic_scan(env_value($envFile, 'NGINX_ACCESS_LOG') ?: '/var/log/nginx/access.log', time(),
        $OUT_DIR . '/traffic-history.json', array_values($portalHosts));

    if ($traffic === null) {
        add($groups, 'Web traffic', 'Nginx access log', 'warn', 'cannot read the access log',
            'Set NGINX_ACCESS_LOG in .env to the log of the portal site (see nginx -T | grep access_log).');
    } else {
        $s = $traffic['status'];
        add($groups, 'Web traffic', 'Requests (last ' . $traffic['window_min'] . ' min)', 'ok',
            $traffic['requests'] . ' requests, ' . $traffic['per_min'] . ' per minute');
        add($groups, 'Web traffic', 'Answers by status', 'ok',
            '2xx ' . $s['2xx'] . ' | 3xx ' . $s['3xx'] . ' | 4xx ' . $s['4xx'] . ' | 5xx ' . $s['5xx']);
        add($groups, 'Web traffic', 'Server errors (5xx)',
            $traffic['error_pct'] < 1 ? 'ok' : ($traffic['error_pct'] < 5 ? 'warn' : 'fail'),
            $traffic['error_pct'] . '% of requests',
            $traffic['error_pct'] < 1 ? null : 'Users get error pages. Check storage/logs/laravel-' . date('Y-m-d') . '.log and /var/log/nginx/error.log.');

        add($groups, 'Web traffic', 'Counted site', $traffic['has_host'] ? 'ok' : 'warn',
            $traffic['has_host'] ? implode(', ', $traffic['hosts']) . ' (static files and socket.io not counted)'
                : 'all sites in the log (the log has no host name)',
            $traffic['has_host'] ? null : 'Other sites on this server are counted too. Add host=$host rt=$request_time to the nginx log format (lb-stats/DEPLOY.md).');

        if ($traffic['avg_ms'] === null) {
            add($groups, 'Web traffic', 'Response time', 'warn', 'not in the log',
                'Add host=$host rt=$request_time to the end of the nginx log format (lb-stats/DEPLOY.md).');
        } else {
            add($groups, 'Web traffic', 'Response time', $traffic['p95_ms'] < 2000 ? 'ok' : ($traffic['p95_ms'] < 5000 ? 'warn' : 'fail'),
                'average ' . $traffic['avg_ms'] . ' ms, 95% under ' . $traffic['p95_ms'] . ' ms');
        }

        if ($traffic['top_paths']) {
            add($groups, 'Web traffic', 'Busiest pages', 'ok', implode(' | ', array_map(function ($p, $c) { return $p . ' (' . $c . ')'; },
                array_keys($traffic['top_paths']), $traffic['top_paths'])));
        }
    }
} catch (Throwable $e) {
    add($groups, 'Collector', 'Collector error', 'fail', $e->getMessage());
}

// ---------------------------------------------------------------- write the result (atomic)

$summary = ['ok' => 0, 'warn' => 0, 'fail' => 0];
$out = [];
foreach ($groups as $name => $checks) {
    foreach ($checks as $c) {
        $summary[$c['status']]++;
    }
    $out[] = ['name' => $name, 'checks' => $checks];
}

$result = [
    'generated_at' => date('Y-m-d H:i:s'),
    'generated_ts' => time(),
    'took_ms'      => (int) round((microtime(true) - $started) * 1000),
    'host'         => isset($serverLabel) ? $serverLabel : php_uname('n'),
    'label'        => isset($serverLabel) ? $serverLabel : php_uname('n'),
    'summary'      => $summary,
    'groups'       => $out,
    'traffic'      => isset($traffic) ? $traffic : null,
];

if (!is_dir($OUT_DIR)) {
    @mkdir($OUT_DIR, 0755, true);
    @chown($OUT_DIR, 'www-data');
    @chgrp($OUT_DIR, 'www-data');
}

$tmp = $OUT_DIR . '/status.json.tmp';
if (@file_put_contents($tmp, json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) === false) {
    fwrite(STDERR, date('c') . " cannot write $tmp\n");
    exit(1);
}

@chmod($tmp, 0644);
@chown($tmp, 'www-data');
@chgrp($tmp, 'www-data');
rename($tmp, $OUT_DIR . '/status.json');

// MotoTrack: several servers - also hand the result to the shared Redis (REDIS_HOST), so the Server Status page and
// the admin SMS on any server see every server. Key expires after 15 min; the 'seen' list remembers each server so a
// server that stops reporting shows up as a problem. Never fails the collector.
if (isset($REDIS_QUEUE, $serverLabel)) {
    $key = 'mototrack:monitor:status:' . $serverLabel;
    @shell_exec('timeout 8 ' . $REDIS_QUEUE . ' -x SET ' . escapeshellarg($key) . ' < ' . escapeshellarg($OUT_DIR . '/status.json') . ' >/dev/null 2>&1');
    @shell_exec('timeout 8 ' . $REDIS_QUEUE . ' EXPIRE ' . escapeshellarg($key) . ' 900 >/dev/null 2>&1');
    @shell_exec('timeout 8 ' . $REDIS_QUEUE . ' HSET mototrack:monitor:seen ' . escapeshellarg($serverLabel) . ' ' . time() . ' >/dev/null 2>&1');
}
