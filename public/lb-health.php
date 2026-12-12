<?php
/**
 * MotoTrack: light health check for the Cloudflare load balancer.
 *
 * Does NOT boot Laravel. A Laravel request on a server far from the main database (server 3 in
 * Bangladesh -> Server 1) first runs several settings queries at boot, which made /health take
 * 6-13 s there. This file checks only what the server needs to serve users:
 *   1. the main MySQL (DB_HOST, same login and TLS as the app) answers SELECT 1
 *   2. the main Redis (REDIS_HOST) answers PING
 * Answers "OK" (200) or "FAIL" (503). Never prints hosts, errors or passwords.
 * Read-only: it writes nothing anywhere.
 */

header('Content-Type: text/plain');
header('Cache-Control: no-store');

function lb_env(): array
{
    $env = [];
    $lines = @file(__DIR__ . '/../.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];

    foreach ($lines as $line) {
        $line = trim($line);

        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
            continue;
        }

        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);

        if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && substr($value, -1) === $value[0]) {
            $value = substr($value, 1, -1);
        }

        // Laravel uses the FIRST value of a duplicated key, so do the same.
        if (!array_key_exists($key, $env)) {
            $env[$key] = $value;
        }
    }

    return $env;
}

function lb_get(array $env, string $key, ?string $fallbackKey = null, $default = null)
{
    if (isset($env[$key]) && $env[$key] !== '' && strtolower($env[$key]) !== 'null') {
        return $env[$key];
    }

    if ($fallbackKey !== null) {
        return lb_get($env, $fallbackKey, null, $default);
    }

    return $default;
}

function lb_fail(): void
{
    http_response_code(503);
    echo 'FAIL';
    exit;
}

$env = lb_env();

// 1. Main MySQL: same settings as config/database.php (connection "mysql", write side).
try {
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT => 8,
    ];

    if ($ca = lb_get($env, 'DB_SSL_CA')) {
        $sslCa = defined('Pdo\Mysql::ATTR_SSL_CA') ? constant('Pdo\Mysql::ATTR_SSL_CA') : constant('PDO::MYSQL_ATTR_SSL_CA');
        $sslVerify = defined('Pdo\Mysql::ATTR_SSL_VERIFY_SERVER_CERT')
            ? constant('Pdo\Mysql::ATTR_SSL_VERIFY_SERVER_CERT')
            : constant('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT');
        $options[$sslCa] = $ca;
        $options[$sslVerify] = filter_var(lb_get($env, 'DB_SSL_VERIFY', null, 'false'), FILTER_VALIDATE_BOOLEAN);
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s',
        lb_get($env, 'DB_HOST', null, 'localhost'),
        lb_get($env, 'DB_PORT', null, '3306'),
        lb_get($env, 'web_database', null, 'gpswox_web')
    );

    $pdo = new PDO(
        $dsn,
        lb_get($env, 'web_username', 'DB_USERNAME', 'root'),
        lb_get($env, 'web_password', 'DB_PASSWORD', ''),
        $options
    );

    if ((string) $pdo->query('SELECT 1')->fetchColumn() !== '1') {
        lb_fail();
    }

    $pdo = null;
} catch (Throwable $e) {
    lb_fail();
}

// 2. Main Redis: AUTH (if a password is set for a non-local Redis, as socket.js does) + PING.
try {
    $redisHost = lb_get($env, 'REDIS_HOST', null, '127.0.0.1');
    $redisPort = (int) lb_get($env, 'REDIS_PORT', null, '6379');
    $redisPass = lb_get($env, 'REDIS_PASSWORD');

    $fp = @fsockopen($redisHost, $redisPort, $errno, $errstr, 8);

    if (!$fp) {
        lb_fail();
    }

    stream_set_timeout($fp, 8);

    $commands = '';

    if ($redisPass !== null) {
        $commands .= '*2' . "\r\n" . '$4' . "\r\n" . 'AUTH' . "\r\n" . '$' . strlen($redisPass) . "\r\n" . $redisPass . "\r\n";
    }

    $commands .= '*1' . "\r\n" . '$4' . "\r\n" . 'PING' . "\r\n";

    // Sent together, so it costs one round trip.
    fwrite($fp, $commands);

    if ($redisPass !== null) {
        $auth = (string) fgets($fp);

        if (strpos($auth, '+OK') !== 0) {
            fclose($fp);
            lb_fail();
        }
    }

    $pong = (string) fgets($fp);
    fclose($fp);

    if (strpos($pong, '+PONG') !== 0) {
        lb_fail();
    }
} catch (Throwable $e) {
    lb_fail();
}

// 3. Local MySQL replica (only when DB_READ_HOST is configured): fail if replication stopped or lag > max seconds.
if ($readHost = lb_get($env, 'DB_READ_HOST')) {
    try {
        $maxLag = (int) lb_get($env, 'DB_READ_MAX_LAG_SEC', null, '30');
        $readDsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s',
            $readHost,
            lb_get($env, 'DB_READ_PORT', null, '3306'),
            lb_get($env, 'web_read_database', null, 'gpswox_web')
        );
        $readPdo = new PDO(
            $readDsn,
            lb_get($env, 'DB_READ_USERNAME', null, 'root'),
            lb_get($env, 'DB_READ_PASSWORD', null, ''),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => 3,
            ]
        );

        try {
            $status = $readPdo->query('SHOW REPLICA STATUS')->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            $status = $readPdo->query('SHOW SLAVE STATUS')->fetch(PDO::FETCH_ASSOC);
        }

        $readPdo = null;

        if (!is_array($status)) {
            lb_fail();
        }

        $io  = $status['Replica_IO_Running'] ?? $status['Slave_IO_Running'] ?? null;
        $sql = $status['Replica_SQL_Running'] ?? $status['Slave_SQL_Running'] ?? null;
        $lag = $status['Seconds_Behind_Source'] ?? $status['Seconds_Behind_Master'] ?? null;

        if ($io !== 'Yes' || $sql !== 'Yes' || $lag === null || !is_numeric($lag) || (int) $lag > $maxLag) {
            lb_fail();
        }
    } catch (Throwable $e) {
        lb_fail();
    }
}

http_response_code(200);
echo 'OK';
