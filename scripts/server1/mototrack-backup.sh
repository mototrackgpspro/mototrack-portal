#!/bin/bash
# MotoTrack daily database backup - runs on SERVER 1 (the main database), root cron once a day:
#   30 3 * * * /usr/local/bin/mototrack-backup >> /var/log/mototrack-backup.log 2>&1
#
# Makes two files every day in /var/backups/mototrack-db and copies them to the web servers (Server 2 and
# Server 3 / BD), where admins download them from the portal (Admin > DB Backups):
#   mototrack-portal-<date>.sql.gz     the whole portal database (users, devices, payments, settings, ...)
#   mototrack-positions-<day>.sql.gz   the GPS positions of the day before (additive: CREATE TABLE IF NOT EXISTS
#                                      + INSERT IGNORE, so loading it never deletes or duplicates anything)
# Only reads the database (consistent snapshot, no locks). Keeps KEEP_DAYS days; older backup files are removed
# from the backup folders only. Writes status.json next to the files for the Server Status page.
set -uo pipefail

DIR=/var/backups/mototrack-db
KEEP_DAYS="${KEEP_DAYS:-14}"
WEB_DB=mototrack_portal
TRK_DB=mototrack_traccar
TARGETS=(root@104.207.86.211 root@163.128.144.192)          # Server 2, Server 3 (BD)
REMOTE_DIR=/var/www/mototrack/storage/app/db-backups
KEY=/root/.ssh/mototrack_backup
SSH="ssh -i $KEY -o BatchMode=yes -o ConnectTimeout=15"

exec 9>/run/mototrack-backup.lock
flock -n 9 || { echo "$(date '+%F %T') another backup is running - skipped"; exit 0; }

log() { echo "$(date '+%F %T') $*"; }
START=$(date +%s)
TODAY=$(date +%F)
DAY=$(date -d yesterday +%F)
ERRORS=()

mkdir -p "$DIR"
chmod 750 "$DIR"

# ---------------------------------------------------------------- 1. portal database (full)
F="$DIR/mototrack-portal-$TODAY.sql.gz"
log "portal database -> $F"
mysqldump --single-transaction --quick --routines --triggers --events --hex-blob "$WEB_DB" | gzip -6 > "$F.tmp"
if [ "${PIPESTATUS[0]}" -eq 0 ] && gzip -t "$F.tmp"; then mv -f "$F.tmp" "$F"; else rm -f "$F.tmp"; ERRORS+=("portal dump failed"); fi

# ---------------------------------------------------------------- 2. positions of yesterday
F="$DIR/mototrack-positions-$DAY.sql.gz"
log "positions of $DAY -> $F"
POS=$(mysql -N -e "SELECT table_name FROM information_schema.tables WHERE table_schema='$TRK_DB' AND table_name LIKE 'positions\\_%' ORDER BY table_name")
if [ -z "$POS" ]; then
    ERRORS+=("no position tables found")
else
    {
        echo "-- MotoTrack positions of $DAY. Additive: tables are created only if missing, rows are added with INSERT IGNORE."
        echo "-- Load with: zcat $(basename "$F") | mysql $TRK_DB"
        # shellcheck disable=SC2086
        mysqldump --no-data --skip-add-drop-table "$TRK_DB" $POS | sed 's/^CREATE TABLE /CREATE TABLE IF NOT EXISTS /'
        # shellcheck disable=SC2086
        mysqldump --single-transaction --quick --no-create-info --insert-ignore --skip-add-locks \
            --where="server_time >= '$DAY 00:00:00' AND server_time < '$DAY 00:00:00' + INTERVAL 1 DAY" "$TRK_DB" $POS
    } | gzip -6 > "$F.tmp"
    if [ "${PIPESTATUS[0]}" -eq 0 ] && gzip -t "$F.tmp"; then mv -f "$F.tmp" "$F"; else rm -f "$F.tmp"; ERRORS+=("positions dump failed"); fi
fi

# ---------------------------------------------------------------- 3. keep KEEP_DAYS days (backup folder only)
find "$DIR" -maxdepth 1 -type f -name 'mototrack-*.sql.gz' -mtime +"$KEEP_DAYS" -print -delete

# ---------------------------------------------------------------- 4. status.json (for the portal pages)
python3 - "$DIR" "$START" "${ERRORS[*]:-}" <<'PY'
import hashlib, json, os, sys, time
d, start, err = sys.argv[1], int(sys.argv[2]), sys.argv[3]
files = []
for n in sorted(os.listdir(d), reverse=True):
    p = os.path.join(d, n)
    if n.startswith('mototrack-') and n.endswith('.sql.gz') and os.path.isfile(p):
        st = os.stat(p)
        files.append({'name': n, 'size': st.st_size, 'mtime': int(st.st_mtime)})
out = {'generated_ts': int(time.time()), 'took_s': int(time.time()) - start, 'ok': err.strip() == '',
       'error': err.strip(), 'files': files}
tmp = os.path.join(d, 'status.json.tmp')
open(tmp, 'w').write(json.dumps(out))
os.replace(tmp, os.path.join(d, 'status.json'))
PY

# ---------------------------------------------------------------- 5. copy to the web servers
# REMOTE_DIR holds only these backups, so it is made exactly like DIR (old days removed there too).
for T in "${TARGETS[@]}"; do
    log "copy to $T"
    if ! $SSH "$T" "mkdir -p $REMOTE_DIR && chown root:www-data $REMOTE_DIR && chmod 750 $REMOTE_DIR"; then
        ERRORS+=("cannot reach $T"); continue
    fi
    rsync -a --delete-after --chown=root:www-data --chmod=D750,F640 -e "$SSH" \
        --include='mototrack-*.sql.gz' --include='status.json' --exclude='*' \
        "$DIR"/ "$T:$REMOTE_DIR/" || ERRORS+=("copy to $T failed")
done

if [ ${#ERRORS[@]} -gt 0 ]; then
    # record the copy errors too
    python3 -c "import json,sys;p=sys.argv[1];s=json.load(open(p));s['ok']=False;s['error']=sys.argv[2];open(p,'w').write(json.dumps(s))" \
        "$DIR/status.json" "${ERRORS[*]}"
    log "FINISHED WITH ERRORS: ${ERRORS[*]}"
    exit 1
fi
log "OK in $(( $(date +%s) - START )) s"
