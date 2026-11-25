#!/bin/bash
# MotoTrack database backup ON DEMAND - runs on SERVER 1 (the main database). No automatic nightly backup:
# an admin clicks "Generate backup" in the portal (Admin > DB Backups), the portal puts a request into the
# shared Redis (key mototrack:backups:request, db 1) and this script, started every minute by root cron,
# makes the backup:
#   * * * * *  /usr/local/bin/mototrack-backup --deletes >> /var/log/mototrack-backup.log 2>&1
#
# Makes one file in /var/backups/mototrack-db and copies it to the web servers (Server 2 and Server 3 / BD),
# where admins download it from the portal:
#   mototrack-portal-<date>-<HHMM>.sql.gz   the whole portal database (users, devices, payments, settings, ...)
# Only reads the database (consistent snapshot, no locks). Backups are never removed automatically, only when an
# admin deletes them in the portal. Writes status.json next to the files for the portal and the Server 1 monitor.
#
# --deletes: removes the backups an admin deleted in the portal (Redis set mototrack:backups:delete, db 1) here
#            and on the web servers, then makes a backup if one was requested. Does nothing when neither is set.
# (no option): make a portal database backup now (by hand on Server 1).
set -uo pipefail

DIR="${BACKUP_DIR:-/var/backups/mototrack-db}"
WEB_DB=mototrack_portal
TARGETS=(root@104.207.86.211 root@163.128.144.192)          # Server 2, Server 3 (BD)
REMOTE_DIR=/var/www/mototrack/storage/app/db-backups
KEY=/root/.ssh/mototrack_backup
SSH="ssh -i $KEY -o BatchMode=yes -o ConnectTimeout=15"

NAME_RE='^mototrack-(portal|positions)-[0-9]{4}-[0-9]{2}-[0-9]{2}(-[0-9]{4})?\.sql\.gz$'
DELETE_QUEUE=mototrack:backups:delete
REQUEST_KEY=mototrack:backups:request      # set by the portal "Generate backup" button
RUNNING_KEY=mototrack:backups:running      # set while a backup runs (the portal shows it)

log() { echo "$(date '+%F %T') $*"; }
START=$(date +%s)
STAMP=$(date +%F-%H%M)
ERRORS=()

# status.json: list of the backup files (read by the portal page and the Server 1 monitor)
write_status() {
    python3 - "$DIR" "$START" "$1" "$2" <<'PY'
import json, os, sys, time
d, start, ok, err = sys.argv[1], int(sys.argv[2]), sys.argv[3] == '1', sys.argv[4]
old = {}
try:
    old = json.load(open(os.path.join(d, 'status.json')))
except Exception:
    pass
files = []
for n in sorted(os.listdir(d), reverse=True):
    p = os.path.join(d, n)
    if n.startswith('mototrack-') and n.endswith('.sql.gz') and os.path.isfile(p):
        st = os.stat(p)
        files.append({'name': n, 'size': st.st_size, 'mtime': int(st.st_mtime)})
if start == 0:   # --deletes: keep the result of the last backup run, only refresh the file list
    out = dict(old, files=files)
else:
    out = {'generated_ts': int(time.time()), 'took_s': int(time.time()) - start, 'ok': ok, 'error': err.strip(), 'files': files}
tmp = os.path.join(d, 'status.json.tmp')
open(tmp, 'w').write(json.dumps(out))
os.replace(tmp, os.path.join(d, 'status.json'))
PY
}

# copy status.json (and with $1=all the backup files) to the web servers
push() {
    local T
    for T in "${TARGETS[@]}"; do
        if ! $SSH "$T" "mkdir -p $REMOTE_DIR && chown root:www-data $REMOTE_DIR && chmod 770 $REMOTE_DIR"; then
            ERRORS+=("cannot reach $T"); continue
        fi
        if [ "${1:-}" = all ]; then
            # REMOTE_DIR holds only these backups, so it is made exactly like DIR (old / deleted days removed there too)
            rsync -a --delete-after --chown=root:www-data --chmod=D770,F660 -e "$SSH" \
                --include='mototrack-*.sql.gz' --include='status.json' --exclude='*' \
                "$DIR"/ "$T:$REMOTE_DIR/" || ERRORS+=("copy to $T failed")
        else
            rsync -a --chown=root:www-data --chmod=F660 -e "$SSH" "$DIR/status.json" "$T:$REMOTE_DIR/status.json" \
                || ERRORS+=("copy of status.json to $T failed")
        fi
    done
}

# backups an admin deleted in the portal: remove them here and on every web server
apply_deletes() {
    local n T done_any=0
    while IFS= read -r n; do
        [ -n "$n" ] || continue
        if [[ "$n" =~ $NAME_RE ]]; then
            rm -f -- "$DIR/$n"
            for T in "${TARGETS[@]}"; do $SSH "$T" "rm -f -- $REMOTE_DIR/$n" || ERRORS+=("delete on $T failed"); done
            log "deleted $n (asked in the portal)"
            done_any=1
        fi
        redis-cli -n 1 SREM "$DELETE_QUEUE" "$n" >/dev/null
    done < <(redis-cli -n 1 SMEMBERS "$DELETE_QUEUE")
    return $(( done_any == 1 ? 0 : 1 ))
}

exec 9>"${BACKUP_LOCK:-/run/mototrack-backup.lock}"
flock -n 9 || { [ "${1:-}" = --deletes ] || echo "$(date '+%F %T') another backup is running - skipped"; exit 0; }

mkdir -p "$DIR"
chmod 750 "$DIR"

if [ "${1:-}" = --deletes ]; then
    REQ=$(redis-cli -n 1 GET "$REQUEST_KEY")
    if [ -z "$REQ" ]; then
        START=0
        if apply_deletes; then
            write_status 1 ""
            push status
        fi
        exit 0
    fi
    log "backup requested in the portal: $REQ"
fi

apply_deletes || true
redis-cli -n 1 SET "$RUNNING_KEY" "$(date +%s)" EX 7200 >/dev/null
redis-cli -n 1 DEL "$REQUEST_KEY" >/dev/null

# ---------------------------------------------------------------- portal database (full)
F="$DIR/mototrack-portal-$STAMP.sql.gz"
log "portal database -> $F"
mysqldump --single-transaction --quick --routines --triggers --events --hex-blob "$WEB_DB" | gzip -6 > "$F.tmp"
if [ "${PIPESTATUS[0]}" -eq 0 ] && gzip -t "$F.tmp"; then mv -f "$F.tmp" "$F"; else rm -f "$F.tmp"; ERRORS+=("portal dump failed"); fi

# ---------------------------------------------------------------- status.json + copy to the web servers
DUMP_ERRORS=${#ERRORS[@]}
write_status "$([ "$DUMP_ERRORS" -eq 0 ] && echo 1 || echo 0)" "${ERRORS[*]:-}"
log "copy to the web servers"
push all

if [ ${#ERRORS[@]} -gt 0 ]; then
    write_status 0 "${ERRORS[*]}"        # record the copy errors too (Server Status shows them)
    push status
    redis-cli -n 1 DEL "$RUNNING_KEY" >/dev/null
    log "FINISHED WITH ERRORS: ${ERRORS[*]}"
    exit 1
fi
redis-cli -n 1 DEL "$RUNNING_KEY" >/dev/null
log "OK in $(( $(date +%s) - START )) s"
