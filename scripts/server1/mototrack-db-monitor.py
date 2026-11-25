#!/usr/bin/env python3
"""MotoTrack: health report of SERVER 1 (main MySQL, Redis, Traccar, backups) for the portal "Server Status" page.

Runs on Server 1 from root's cron every minute:
  * * * * * /usr/local/bin/mototrack-db-monitor >> /var/log/mototrack-db-monitor.log 2>&1

READ ONLY: it never starts, stops or changes anything. It writes its report to the local Redis (db 1, the same place
the web servers' collectors use), where the Server Status page and the admin SMS on the web servers read it.
"""
import json, os, re, subprocess, time

LABEL = os.environ.get('SERVER_LABEL', 'Server 1 (database)')
WEB_DB = 'mototrack_portal'
BACKUP_STATUS = '/var/backups/mototrack-db/status.json'
REDIS_DB = '1'
groups = {}


def sh(cmd, timeout=10):
    try:
        return subprocess.run(cmd, shell=True, capture_output=True, text=True, timeout=timeout).stdout.strip()
    except Exception:
        return ''


def add(group, name, status, detail, hint=None):
    groups.setdefault(group, []).append({'name': name, 'status': status, 'detail': detail, 'hint': hint})


def age(s):
    s = int(s)
    if s < 90: return f'{s} sec'
    if s < 5400: return f'{round(s / 60)} min'
    if s < 172800: return f'{round(s / 3600, 1)} h'
    return f'{round(s / 86400, 1)} days'


try:
    # ---------------------------------------------------------- services
    for label, unit in [('Traccar (GPS receiver)', 'traccar'), ('MySQL (main database)', 'mysql'),
                        ('Redis (main)', 'redis-server'), ('Cron', 'cron')]:
        st = sh(f'systemctl is-active {unit}')
        add('Services', label, 'ok' if st == 'active' else 'fail', st or 'not found',
            None if st == 'active' else f'Service is not running. Check: systemctl status {unit}')

    listening = sh("ss -ltn '( sport = :6023 )' | tail -n +2 | wc -l")
    add('Services', 'GPS port 6023', 'ok' if listening not in ('', '0') else 'fail',
        'listening' if listening not in ('', '0') else 'not listening',
        None if listening not in ('', '0') else 'Devices cannot connect. Check Traccar: systemctl status traccar')

    replicas = sh("mysql -N -e 'SHOW REPLICAS' | wc -l")
    add('Services', 'BD copy connected (Server 3)', 'ok' if replicas not in ('', '0') else 'fail',
        f'{replicas or 0} copy server(s) connected',
        None if replicas not in ('', '0') else 'Server 3 is not copying the database. On Server 3: mysql -e "SHOW REPLICA STATUS\\G"')

    # ---------------------------------------------------------- live data
    devices = sh("ss -tn state established '( sport = :6023 )' | tail -n +2 | wc -l")
    add('Live data', 'GPS devices connected', 'ok' if devices not in ('', '0') else 'warn', f'{devices or 0} connections on port 6023')

    ping = sh('redis-cli ping')
    add('Live data', 'Redis answers', 'ok' if ping == 'PONG' else 'fail', ping or 'no answer')
    if ping == 'PONG':
        aof = sh("redis-cli info persistence | grep aof_last_write_status | cut -d: -f2 | tr -d '\\r'")
        if aof:
            add('Live data', 'Redis saves its data', 'ok' if aof == 'ok' else 'fail', 'last write: ' + aof)
        backlog = int(sh('redis-cli llen list.imeis') or 0)
        add('Live data', 'Positions waiting to be inserted', 'ok' if backlog < 1000 else ('warn' if backlog < 5000 else 'fail'),
            f'{backlog} devices in the queue', None if backlog < 1000 else 'The insert workers (Server 2) are behind.')

    row = sh(f"mysql -N -B {WEB_DB} -e \"SELECT IFNULL(TIMESTAMPDIFF(SECOND, MAX(server_time), NOW()), -1), COUNT(*), "
             f"IFNULL(SUM(server_time > NOW() - INTERVAL 10 MINUTE), 0) FROM traccar_devices\"").split('\t')
    if len(row) < 3:
        add('Live data', 'Newest position saved', 'fail', 'could not read the database')
    else:
        a, total, recent = int(row[0]), int(row[1]), int(row[2])
        if a < 0:
            add('Live data', 'Newest position saved', 'warn', 'no data yet')
        else:
            add('Live data', 'Newest position saved', 'ok' if a <= 180 else ('warn' if a <= 600 else 'fail'), age(a) + ' ago',
                None if a <= 180 else 'No new GPS data is being saved. Check Traccar here and the insert workers on Server 2.')
        add('Live data', 'Devices heard in the last 10 minutes', 'ok' if recent > 0 else 'warn', f'{recent} of {total} devices')

    conns = sh("mysql -N -e \"SHOW GLOBAL STATUS LIKE 'Threads_connected'\" | cut -f2")
    maxc = sh("mysql -N -e 'SELECT @@max_connections'")
    if conns and maxc:
        pct = round(int(conns) / max(1, int(maxc)) * 100)
        add('Live data', 'MySQL connections', 'ok' if pct < 70 else ('warn' if pct < 90 else 'fail'), f'{conns} of {maxc} ({pct}%)')

    # ---------------------------------------------------------- backups
    try:
        b = json.load(open(BACKUP_STATUS))
        a = int(time.time()) - int(b.get('generated_ts', 0))
        files = b.get('files', [])
        size = sum(f.get('size', 0) for f in files)
        detail = f'last backup {age(a)} ago, {len(files)} files, {round(size / 1073741824, 2)} GB kept'
        # backups are made on demand (Generate backup in the portal), so an old backup is not a problem
        if not b.get('generated_ts'):
            add('Backups', 'Database backup (on demand)', 'ok', f'no backup made yet, {len(files)} files kept')
        elif not b.get('ok', False):
            add('Backups', 'Database backup (on demand)', 'fail', detail + ' - ' + (b.get('error') or 'failed'),
                'See /var/log/mototrack-backup.log on Server 1.')
        else:
            add('Backups', 'Database backup (on demand)', 'ok', detail)
    except FileNotFoundError:
        add('Backups', 'Database backup (on demand)', 'ok', 'no backup made yet')
    except Exception as e:
        add('Backups', 'Database backup (on demand)', 'warn', 'cannot read backup status: ' + str(e)[:120])

    # ---------------------------------------------------------- the server itself
    st = os.statvfs('/')
    used = round(100 - st.f_bavail / st.f_blocks * 100)
    add('Server', 'Disk space used', 'ok' if used < 80 else ('warn' if used < 90 else 'fail'),
        f'{used}% used, {round(st.f_bavail * st.f_frsize / 1073741824, 1)} GB free')
    mem = open('/proc/meminfo').read()
    mt = int(re.search(r'MemTotal:\s+(\d+)', mem).group(1)); ma = int(re.search(r'MemAvailable:\s+(\d+)', mem).group(1))
    pct = round(ma / mt * 100)
    add('Server', 'Memory available', 'ok' if pct > 15 else ('warn' if pct > 7 else 'fail'),
        f'{pct}% free ({round(ma / 1048576, 1)} GB of {round(mt / 1048576, 1)} GB)')
    load = os.getloadavg()[0]; cores = os.cpu_count() or 1
    add('Server', 'CPU load (1 min)', 'ok' if load < cores else ('warn' if load < cores * 2 else 'fail'), f'{round(load, 2)} with {cores} CPU cores')
except Exception as e:
    add('Collector', 'Collector error', 'fail', str(e)[:200])

summary = {'ok': 0, 'warn': 0, 'fail': 0}
out = []
for name, checks in groups.items():
    for c in checks:
        summary[c['status']] += 1
    out.append({'name': name, 'checks': checks})

now = int(time.time())
report = json.dumps({'generated_at': time.strftime('%Y-%m-%d %H:%M:%S'), 'generated_ts': now, 'host': os.uname().nodename,
                     'label': LABEL, 'summary': summary, 'groups': out}, ensure_ascii=False)
key = 'mototrack:monitor:status:' + LABEL
try:
    subprocess.run(['redis-cli', '-n', REDIS_DB, '-x', 'SET', key], input=report, text=True, capture_output=True, timeout=10)
    subprocess.run(['redis-cli', '-n', REDIS_DB, 'EXPIRE', key, '900'], capture_output=True, timeout=10)
    subprocess.run(['redis-cli', '-n', REDIS_DB, 'HSET', 'mototrack:monitor:seen', LABEL, str(now)], capture_output=True, timeout=10)
except Exception as e:
    print(time.strftime('%F %T'), 'cannot write the report to Redis:', e)
if os.environ.get('MONITOR_PRINT'):
    print(report)
