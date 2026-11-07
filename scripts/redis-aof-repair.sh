#!/bin/bash
# MotoTrack - Redis start guard.
#
# Runs BEFORE redis-server starts (systemd ExecStartPre, see the install steps below). If the server lost power or
# was reset while Redis was writing, its append-only file can be left half written and Redis then refuses to start
# ("Bad file format reading the append only file") - which stopped the live tracking for 8 hours on 2026-11-07.
#
# What it does, only when the file is damaged:
#   1. copies /var/lib/redis to /var/backups/redis-aof/redis-<time> (keeps the last 5 copies)
#   2. repairs the file with redis-check-aof --fix (cuts it at the first bad entry: only the newest writes are lost)
# A healthy file, or a running Redis, is never touched. The script always exits 0, so it can never stop Redis from
# starting. Result is written to /var/log/redis/aof-repair.log.
#
# Install (as root, once):
#   install -m 750 /var/www/mototrack/scripts/redis-aof-repair.sh /usr/local/sbin/mototrack-redis-aof-repair
#   printf '[Service]\nExecStartPre=+/usr/local/sbin/mototrack-redis-aof-repair\n' > /etc/systemd/system/redis-server.service.d/mototrack-aof-guard.conf
#   systemctl daemon-reload
# Remove: delete that .conf file and run systemctl daemon-reload.

set -u

DIR=/var/lib/redis/appendonlydir
MANIFEST="$DIR/appendonly.aof.manifest"
BACKUP=/var/backups/redis-aof
LOG=/var/log/redis/aof-repair.log
CHECK="$(command -v redis-check-aof || echo /usr/bin/redis-check-aof)"

log() { echo "$(date '+%F %T') $*" >> "$LOG" 2>/dev/null || true; }

[ -f "$MANIFEST" ] || exit 0

if [ ! -x "$CHECK" ]; then
    log "redis-check-aof not found - skipped"
    exit 0
fi

# a running Redis must never be touched
if pgrep -x redis-server >/dev/null 2>&1; then
    exit 0
fi

# healthy file: nothing to do
if "$CHECK" "$MANIFEST" >/dev/null 2>&1; then
    exit 0
fi

log "append-only file is damaged - backing up and repairing"

mkdir -p "$BACKUP" && chmod 700 "$BACKUP"
if ! cp -a /var/lib/redis "$BACKUP/redis-$(date +%Y%m%d-%H%M%S)"; then
    log "backup failed - NOT repaired (nothing changed)"
    exit 0
fi
ls -1dt "$BACKUP"/redis-* 2>/dev/null | tail -n +6 | xargs -r rm -rf --

yes | "$CHECK" --fix "$MANIFEST" >> "$LOG" 2>&1
chown -R redis:redis /var/lib/redis

log "repair finished"
exit 0
