#!/bin/bash
# MotoTrack watchdog - run every minute from root's crontab:
#   * * * * * /var/www/mototrack/scripts/watchdog.sh >> /var/log/mototrack-watchdog.log 2>&1
#
# What it does:
#  1. Traccar service down            -> restart it
#  2. gpswox-insert / events not RUNNING -> rebuild autoload, restart them (never touches the config / app cache)
#  3. No new position saved for STALE_MIN minutes -> restart workers + alert
#  4. Sends a Telegram alert (optional) so you know before customers call

APP=/var/www/mototrack
STALE_MIN=10

# Optional Telegram alert - leave empty to disable
TG_TOKEN=""
TG_CHAT=""

ts() { date '+%F %T'; }

alert() {
    echo "$(ts) ALERT: $1"
    if [ -n "$TG_TOKEN" ] && [ -n "$TG_CHAT" ]; then
        curl -s -m 10 "https://api.telegram.org/bot${TG_TOKEN}/sendMessage" \
             -d chat_id="$TG_CHAT" -d text="MotoTrack: $1" >/dev/null
    fi
}

# Send the same alert at most once per 30 min
alert_once() {
    local f="/tmp/mototrack-alert-$(echo "$1" | md5sum | cut -c1-8)"
    if [ ! -f "$f" ] || [ $(( $(date +%s) - $(stat -c %Y "$f") )) -gt 1800 ]; then
        touch "$f"; alert "$1"
    fi
}

repair_app() {
    cd "$APP" || return
    sudo -u www-data composer dump-autoload -o -q 2>/dev/null || composer dump-autoload -o -q
    php artisan up >/dev/null 2>&1
    chown -R www-data:www-data storage bootstrap/cache
}

# MotoTrack: several servers - WORKERS_ENABLED=false in .env means this server must NOT run Traccar or the
# gpswox-insert / mototrack-events workers (another server does). Then the watchdog leaves them stopped,
# otherwise it would start them again and positions / alerts would be processed twice.
# Not set = true, so a server without the line works exactly as before.
WORKERS_ENABLED=$(grep -E '^WORKERS_ENABLED=' "$APP/.env" 2>/dev/null | tail -n 1 | cut -d= -f2- | tr -d '"'"'"'\r ' | tr 'A-Z' 'a-z')
case "$WORKERS_ENABLED" in
    false|0|no|off) exit 0 ;;
esac

# 1. Traccar (only on a server where it is installed and not switched off with TRACCAR_ENABLED=false in .env)
TRACCAR_ENABLED=$(grep -E '^TRACCAR_ENABLED=' "$APP/.env" 2>/dev/null | tail -n 1 | cut -d= -f2- | tr -d '"'"'"'\r ' | tr 'A-Z' 'a-z')
case "$TRACCAR_ENABLED" in false|0|no|off) TRACCAR_HERE=0 ;; *) TRACCAR_HERE=1 ;; esac
if [ "$TRACCAR_HERE" = 1 ] && systemctl cat traccar >/dev/null 2>&1 && ! systemctl is-active --quiet traccar; then
    systemctl restart traccar
    alert_once "Traccar was down - restarted"
fi

# 2. Supervisor workers
# insert:run and the events worker exit cleanly after a short run and supervisor starts them again at once, so for
# a moment they are STARTING / EXITED. Only a real failure counts, and only if it is still there 10 seconds later.
bad_workers() {
    supervisorctl status | grep -E 'gpswox-insert|mototrack-events' | grep -E 'FATAL|STOPPED|UNKNOWN|BACKOFF'
}
BAD=$(bad_workers)
if [ -n "$BAD" ]; then
    sleep 10
    BAD=$(bad_workers)
fi
if [ -n "$BAD" ]; then
    repair_app
    supervisorctl restart 'gpswox-insert:*' 'mototrack-events:*' >/dev/null
    sleep 5
    if [ -n "$(bad_workers)" ]; then
        ERR=$(tail -n 5 "$APP/storage/logs/insert.log" 2>/dev/null | grep -v '^\s*$' | tail -n 2)
        # insert.log is often empty: then name at least which worker is in which state
        [ -z "$ERR" ] && ERR=$(bad_workers | awk '{print $1" "$2}' | tr '\n' ' ')
        alert_once "Insert worker keeps crashing: $ERR"
    else
        alert_once "Insert worker was stopped - repaired and restarted"
    fi
fi

# 2b. Scheduler (supervisor program mototrack-scheduler): it runs every scheduled job (expiry SMS, DGePay,
#     queues, ...). If supervisor itself restarts and the program is not autostart, or someone stops it, no job runs
#     on any server. Here (WORKERS_ENABLED is not false) it must run, so start it again. Only "start": a running
#     scheduler is never restarted. Jobs are onOneServer, so nothing can run twice.
SCHED=$(supervisorctl status 2>/dev/null | grep -E '^mototrack-scheduler(:|[[:space:]])')
if [ -n "$SCHED" ] && ! echo "$SCHED" | grep -qE 'RUNNING|STARTING'; then
    supervisorctl start 'mototrack-scheduler:*' >/dev/null
    sleep 3
    if supervisorctl status 2>/dev/null | grep -E '^mototrack-scheduler(:|[[:space:]])' | grep -q RUNNING; then
        alert_once "Scheduler was stopped - started again"
    else
        alert_once "Scheduler does not start: $(echo "$SCHED" | awk '{print $1" "$2}' | tr '\n' ' ')"
    fi
fi

# 3. Data freshness: newest position time saved in the portal DB
#    (uses the DB login from .env; checks devices' last server time)
cd "$APP" || exit
LAST=$(php artisan tinker --execute="echo \Tobuli\Entities\Device::query()->join('traccar_devices','traccar_devices.id','=','devices.traccar_device_id')->max('traccar_devices.server_time');" 2>/dev/null | tail -n 1)
if [ -n "$LAST" ]; then
    AGE=$(( ( $(date -u +%s) - $(date -u -d "$LAST" +%s 2>/dev/null || echo 0) ) / 60 ))
    if [ "$AGE" -gt "$STALE_MIN" ]; then
        supervisorctl restart 'gpswox-insert:*' 'mototrack-events:*' >/dev/null
        alert_once "No new positions for ${AGE} min (last: $LAST UTC) - workers restarted"
    fi
fi
