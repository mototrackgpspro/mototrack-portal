#!/usr/bin/env bash
# MotoTrack - safe deploy on the VPS.
#
# Run by GitHub Actions (.github/workflows/deploy.yml) after every CI check passed.
# By hand, on the VPS:
#   bash scripts/server-deploy.sh             -> latest origin/main
#   bash scripts/server-deploy.sh <commit>    -> that commit of main (also the way to go back to an older version)
#
# What it does:
#   - refuses to start if files were edited directly on the server (they would be lost)
#   - backs up the web database before new migrations run
#   - switches the code, rebuilds autoload, checks the app boots, migrates, clears compiled Blade views only
#   - graceful php-fpm reload (running requests finish, the site never goes down), then checks the site answers
#   - if ANY step fails: puts the previous code back, so the site keeps working
#   - never clears the app cache (with Redis it wipes the tracker's position stack), never clears or builds the
#     config / route cache, never runs optimize - only `view:clear`
#
# Never touched:
#   - .env: git never writes, replaces or deletes it (it is excluded from every code switch; a deploy of a
#     commit that contains .env is refused) and it is checked byte-for-byte after every switch
#   - other untracked server files (uploads, logs, firebase keys ...)
#   - running services: supervisor and its workers (gpswox-insert, mototrack-events ...), the Socket.IO
#     server, cron and the scheduler, Traccar, Redis, MySQL, nginx are NOT stopped or restarted.
#     No maintenance mode. Workers pick up new code at their next restart (the scheduler restarts
#     supervisord hourly) - set RESTART_WORKERS=1 to restart them right after a deploy.
#
# Your data:
#   - only `php artisan migrate --force` is run. NEVER db:seed, migrate:fresh / refresh / reset / rollback.
#   - before anything changes, every pending migration is checked (scripts/migration-guard.php):
#     new tables / columns / indexes / new rows are fine; a migration that would UPDATE, DELETE, DROP,
#     rename or retype existing data stops the deploy (nothing is changed) until it is approved in the file
#     with a "// deploy-allow-data-change: <why>" comment, or once by hand with ALLOW_DATA_MIGRATIONS=1.
#   - stops if the database has no migrations table / no migrations (wrong or empty database).
#   - the web database is backed up before any migration runs.
#
# Settings can be overridden with environment variables (defaults below).

set -Eeuo pipefail

APP_DIR="${APP_DIR:-/var/www/mototrack}"
BRANCH="${DEPLOY_BRANCH:-main}"
TARGET="${1:-origin/$BRANCH}"
WEB_USER="${WEB_USER:-www-data}"
WORKERS="${WORKERS:-gpswox-insert mototrack-events:*}"     # supervisor programs (only with RESTART_WORKERS=1)
RESTART_WORKERS="${RESTART_WORKERS:-0}"                     # 0 = never touch supervisor / workers
RELOAD_PHP_FPM="${RELOAD_PHP_FPM:-1}"                       # graceful reload so php-fpm serves the new code
MAINTENANCE="${MAINTENANCE:-0}"                             # 1 = maintenance mode while migrations run
HEALTH_URL="${HEALTH_URL:-http://127.0.0.1/login}"
HEALTH_HOST="${HEALTH_HOST:-mototrack24.com}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/mototrack}"
KEEP_BACKUPS="${KEEP_BACKUPS:-10}"
DB_BACKUP="${DB_BACKUP:-1}"                                 # 1 = dump the web database before new migrations
ALLOW_ANY_COMMIT="${ALLOW_ANY_COMMIT:-0}"                   # 1 = allow a commit that is not on origin/main
ALLOW_DATA_MIGRATIONS="${ALLOW_DATA_MIGRATIONS:-0}"         # 1 = run migrations that change existing data (after review!)
PENDING=""
PROTECTED_FILES=(.env)                                      # always kept exactly as they are on the server

export COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_NO_INTERACTION=1

# MotoTrack: a web server with its own read-only copy of the database (DB_READ_HOST in .env) - the deploy steps
# (migration check, backup, migrate, boot check) must use the MAIN database directly, never the local copy.
# An empty DB_READ_HOST in the environment wins over .env, so config/database.php adds no read connection.
export DB_READ_HOST=

SUDO=""
if [ "$(id -u)" -ne 0 ]; then SUDO="sudo -n"; fi

git_() { git -c safe.directory="$APP_DIR" -C "$APP_DIR" "$@"; }
log()  { printf '[%s] %s\n' "$(date '+%F %T')" "$*"; }
fail() { log "!!! $*"; return 1; }

cd "$APP_DIR" || { echo "Folder $APP_DIR not found"; exit 1; }
[ -d .git ] || { echo "$APP_DIR is not a git checkout - do the one-time setup in DEPLOYMENT.md first."; exit 1; }

mkdir -p storage/logs
exec > >(tee -a storage/logs/deploy.log) 2>&1

exec 9>/tmp/mototrack-deploy.lock
flock -n 9 || { log "!!! Another deploy is running - stopped."; exit 1; }

WORK="$(mktemp -d "$APP_DIR/storage/deploy.XXXXXX")"   # same disk as the app, so vendor can be moved back quickly
STATE=start            # start -> switched (code changed, roll back on error) -> done
MAINT=0
MIGRATED=0
LOCK_CHANGED=0
DB_DUMP=""
PREV=""
NEW=""

cleanup() { rm -rf "$WORK"; }
trap cleanup EXIT

# ---------------------------------------------------------------- helpers

save_protected() {
    local f
    for f in "${PROTECTED_FILES[@]}"; do
        if [ -f "$f" ]; then cp -p "$f" "$WORK/protected.${f//\//_}"; fi
    done
}

# safety net only: the code switch never writes these files; if one ever differs, put it back and say so
restore_protected() {
    local f saved
    for f in "${PROTECTED_FILES[@]}"; do
        saved="$WORK/protected.${f//\//_}"
        if [ -f "$saved" ] && ! cmp -s "$saved" "$f"; then
            cp -p "$saved" "$f"
            log "!!! $f had changed - the server's own $f was put back"
        fi
    done
}

# switch the working files to a commit WITHOUT ever writing / deleting the protected files (.env):
# move HEAD, then restore every tracked path except the protected ones; untracked files are left alone
switch_code() {
    local commit=$1 f
    local -a exclude=()
    for f in "${PROTECTED_FILES[@]}"; do exclude+=(":(exclude)$f"); done
    git_ reset --quiet --soft "$commit"
    git_ restore --source="$commit" --staged --worktree -- . "${exclude[@]}"
    for f in "${PROTECTED_FILES[@]}"; do
        if git_ ls-files --error-unmatch -- "$f" >/dev/null 2>&1; then
            git_ rm --quiet --cached -f -- "$f"     # index only - the file itself stays
        fi
    done
}

# Only the compiled Blade views are cleared (they are rebuilt on the next request). The app cache, the config
# cache and the route cache are never cleared or built: a stale or wiped cache has caused production errors.
refresh_caches() {
    php artisan view:clear
}

fix_permissions() {
    $SUDO chown -R "$WEB_USER:$WEB_USER" storage bootstrap/cache
    $SUDO chmod -R ug+rwX storage bootstrap/cache
}

# graceful reload: php-fpm finishes running requests and starts new workers with the new code (no downtime).
# It is never stopped or restarted; if the reload does not work, the deploy only warns.
reload_fpm() {
    local units u
    if [ "$RELOAD_PHP_FPM" != 1 ]; then return 0; fi
    units="$(systemctl list-units --type=service --state=running --no-legend --plain 'php*-fpm*' 2>/dev/null | awk '{print $1}')"
    if [ -z "$units" ]; then
        log "php-fpm service not found - not reloaded (new code is used once its opcache sees the changed files)"
        return 0
    fi
    for u in $units; do
        if $SUDO systemctl reload "$u"; then log "$u reloaded (graceful)"; else log "!!! could not reload $u - left running as it is"; fi
    done
}

# read-only look at the workers; they are only restarted when RESTART_WORKERS=1
workers() {
    local -a w
    if ! command -v supervisorctl >/dev/null 2>&1; then return 0; fi
    read -r -a w <<< "$WORKERS"
    if [ "$RESTART_WORKERS" = 1 ]; then
        log "RESTART_WORKERS=1 - restarting ${WORKERS}"
        $SUDO supervisorctl restart "${w[@]}" || log "!!! worker restart reported an error"
        sleep 5
    else
        log "Workers not touched (they keep running; new code is picked up at their next restart)"
    fi
    $SUDO supervisorctl status "${w[@]}" 2>&1 || true
}

apply_code() {
    reload_fpm
    workers
}

http_code() {
    curl -s -o /dev/null -w '%{http_code}' --max-time 20 -H "Host: $HEALTH_HOST" "$HEALTH_URL" || true
}

health_check() {
    local code i
    for i in 1 2 3 4 5 6; do
        code="$(http_code)"
        case "$code" in
            2??|3??) log "Health check OK (HTTP $code)"; return 0 ;;
        esac
        log "Health check: HTTP $code - retry $i/6"
        sleep 5
    done
    fail "The site does not answer correctly ($HEALTH_URL, Host: $HEALTH_HOST, last HTTP $code)."
}

backup_database() {
    local cnf="$WORK/my.cnf" db
    mkdir -p "$BACKUP_DIR"
    chmod 700 "$BACKUP_DIR"
    # read the DB login from the app config (no password on the command line / in the process list)
    db="$(CNF="$cnf" php -r '
        require "vendor/autoload.php";
        $app = require "bootstrap/app.php";
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $c = config("database.connections." . config("database.default"));
        $q = function ($v) { return "\"" . addcslashes((string) $v, "\\\"") . "\""; };
        umask(077);
        file_put_contents(getenv("CNF"), "[client]\nhost=" . $q($c["host"] ?? "127.0.0.1") . "\nport=" . $q($c["port"] ?? 3306)
            . "\nuser=" . $q($c["username"] ?? "") . "\npassword=" . $q($c["password"] ?? "") . "\n");
        echo "\nDB=" . $c["database"] . "\n";
    ' | sed -n 's/^DB=//p' | tail -n 1)"
    [ -n "$db" ] && [ -s "$cnf" ] || fail "Could not read the database settings for the backup."

    DB_DUMP="$BACKUP_DIR/${db}-$(date +%Y%m%d-%H%M%S)-${PREV:0:8}.sql.gz"
    log "Backing up database '$db' -> $DB_DUMP"
    mysqldump --defaults-extra-file="$cnf" --single-transaction --quick --routines --triggers --no-tablespaces "$db" \
        | gzip -c > "$DB_DUMP"
    chmod 600 "$DB_DUMP"
    log "Backup done ($(du -h "$DB_DUMP" | cut -f1))"

    ls -1t "$BACKUP_DIR"/*.sql.gz 2>/dev/null | tail -n +"$((KEEP_BACKUPS + 1))" | xargs -r rm -f --
}

# migrations of the new commit that are not yet in the database's migrations table
find_pending_migrations() {
    local raw="$WORK/ran.raw"
    php -r '
        require "vendor/autoload.php";
        $app = require "bootstrap/app.php";
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $table = config("database.migrations", "migrations");
        if (! Illuminate\Support\Facades\Schema::hasTable($table)) { echo "\nNO_TABLE\n"; exit(0); }
        foreach (Illuminate\Support\Facades\DB::table($table)->pluck("migration") as $m) { echo "\nRAN=" . $m; }
        echo "\nEND\n";
    ' > "$raw" || fail "Could not read the migrations table (is the database running?)."
    grep -qx 'NO_TABLE' "$raw" && fail "The database has no migrations table - wrong or empty database? Stopped, nothing changed."
    grep -qx 'END' "$raw" || fail "Could not read the migrations table."
    sed -n 's/^RAN=//p' "$raw" > "$WORK/ran.txt"
    [ -s "$WORK/ran.txt" ] || fail "The migrations table is empty - wrong or empty database? Stopped, nothing changed."

    git_ ls-tree --name-only "$NEW" database/migrations/ | grep '\.php$' | sort > "$WORK/all.txt" || true
    PENDING=""
    local f
    while IFS= read -r f; do
        [ -n "$f" ] || continue
        if ! grep -qxF "$(basename "$f" .php)" "$WORK/ran.txt"; then
            PENDING+="$f"$'\n'
        fi
    done < "$WORK/all.txt"
    PENDING="${PENDING%$'\n'}"
}

check_pending_migrations() {
    local f
    mkdir -p "$WORK/migrations"
    while IFS= read -r f; do
        git_ show "$NEW:$f" > "$WORK/migrations/$(basename "$f")"
    done <<< "$PENDING"
    git_ show "$NEW:scripts/migration-guard.php" > "$WORK/migration-guard.php"

    log "Checking pending migrations for changes to existing data:"
    if php "$WORK/migration-guard.php" "$WORK"/migrations/*.php; then
        return 0
    fi
    if [ "$ALLOW_DATA_MIGRATIONS" = 1 ]; then
        log "ALLOW_DATA_MIGRATIONS=1 - running them anyway (database is backed up first)."
        return 0
    fi
    fail "Stopped before changing anything: a pending migration would change existing data (list above)."
}

rollback() {
    log "<<< Rolling back to ${PREV:0:8}"
    switch_code "$PREV"
    restore_protected
    if [ "$LOCK_CHANGED" = 1 ] && [ -d "$WORK/vendor.prev" ]; then
        rm -rf vendor
        mv "$WORK/vendor.prev" vendor
    fi
    composer dump-autoload -o --no-interaction -q
    refresh_caches
    fix_permissions
    if [ "$MAINT" = 1 ]; then php artisan up && MAINT=0; fi
    reload_fpm
    log "<<< Rolled back: the site runs ${PREV:0:8} again."
    if [ "$MIGRATED" = 1 ]; then
        log "!!! Migrations of the failed version had already run; the old code now runs on the new tables."
        log "!!! That is normally fine (new columns/tables). If not, restore the backup: ${DB_DUMP:-none}"
    fi
}

# MotoTrack: leave a visible trace of every deploy (never fails the deploy itself)
#   storage/logs/deploy-history.log     one line per deploy: time | OK or FAILED | commit | message
#   storage/app/deployed_version.json   the commit that is live now (the GitHub deploy reads this to confirm)
record_deploy() {
    local status="$1" subject sha
    subject="$(git_ log -1 --format='%s' "${NEW:-HEAD}" 2>/dev/null | tr -d '"\\' | cut -c1-120)"
    sha="$(git_ rev-parse HEAD 2>/dev/null)"
    printf '%s | %s | %s | %s\n' "$(date '+%F %T')" "$status" "${NEW:0:8}" "$subject" >> storage/logs/deploy-history.log 2>/dev/null || true
    if [ "$status" = OK ]; then
        mkdir -p storage/app
        printf '{"sha":"%s","short":"%s","previous":"%s","deployed_at":"%s","subject":"%s"}\n' \
            "$sha" "${sha:0:8}" "${PREV:0:8}" "$(date '+%F %T')" "$subject" > storage/app/deployed_version.json 2>/dev/null || true
    fi
    return 0
}

on_error() {
    local code=$1 line=$2
    trap - ERR
    set +e
    log "!!! Deploy step failed (line $line, exit $code)."
    if [ "$STATE" = switched ]; then rollback; fi
    if [ "$MAINT" = 1 ]; then php artisan up; fi
    record_deploy FAILED || true
    log "!!! DEPLOY OF ${NEW:-$TARGET} FAILED. Running version: $(git_ rev-parse --short HEAD 2>/dev/null)"
    exit "$code"
}
trap 'on_error $? $LINENO' ERR

# ---------------------------------------------------------------- deploy

log "=== MotoTrack deploy: $TARGET ==="

git_ fetch --quiet origin "+refs/heads/$BRANCH:refs/remotes/origin/$BRANCH"
NEW="$(git_ rev-parse --verify --quiet "${TARGET}^{commit}")" || fail "Unknown commit: $TARGET"
PREV="$(git_ rev-parse HEAD)"
log "Running: ${PREV:0:8}  ->  New: ${NEW:0:8} $(git_ log -1 --format='%s (%an)' "$NEW")"

if [ "$ALLOW_ANY_COMMIT" != 1 ] && ! git_ merge-base --is-ancestor "$NEW" "origin/$BRANCH"; then
    fail "${NEW:0:8} is not on origin/$BRANCH (set ALLOW_ANY_COMMIT=1 to force)."
fi

for f in "${PROTECTED_FILES[@]}"; do
    if git_ cat-file -e "$NEW:$f" 2>/dev/null; then
        fail "${NEW:0:8} contains $f in git. Remove it from git (git rm --cached $f) - the server's $f is never replaced."
    fi
done
git_ restore -h >/dev/null 2>&1 || [ $? -eq 129 ] || fail "git is too old (needs 2.23+ for 'git restore')."

# Files edited directly on the server (they are never part of a deploy): they used to stop the deploy. Now they are
# saved first - a patch + a copy of every file in $BACKUP_DIR/server-edits-<time>/ - and then put back to what git has,
# so a push always deploys by itself. File-mode (chmod) differences are ignored.
# (vendor/ is ignored: autoload files are rebuilt on every deploy; .env is protected)
DIRTY="$(git_ -c core.fileMode=false status --porcelain --untracked-files=no -- . ':(exclude)vendor' ':(exclude).env')"
if [ -n "$DIRTY" ]; then
    SAVE_DIR="$BACKUP_DIR/server-edits-$(date +%Y%m%d-%H%M%S)"
    mkdir -p "$SAVE_DIR"
    chmod 700 "$BACKUP_DIR" "$SAVE_DIR" 2>/dev/null || true
    log "Files changed directly on the server ($(printf '%s\n' "$DIRTY" | wc -l) files) - saved to $SAVE_DIR, then put back to git's version:"
    printf '%s\n' "$DIRTY" | head -n 40
    git_ -c core.fileMode=false diff HEAD -- . ':(exclude)vendor' ':(exclude).env' > "$SAVE_DIR/changes.patch" || true
    printf '%s\n' "$DIRTY" | while IFS= read -r line; do
        f="${line:3}"; f="${f##* -> }"; f="${f#\"}"; f="${f%\"}"
        if [ -f "$f" ]; then mkdir -p "$SAVE_DIR/files/$(dirname "$f")"; cp -p "$f" "$SAVE_DIR/files/$f" || true; fi
    done
    git_ -c core.fileMode=false restore --source=HEAD --staged --worktree -- . ':(exclude)vendor' ':(exclude).env'
    if [ -n "$(git_ -c core.fileMode=false status --porcelain --untracked-files=no -- . ':(exclude)vendor' ':(exclude).env')" ]; then
        fail "Could not put the server files back to git's version (see the list above)."
    fi
    log "Server files are back to git's version; the deploy goes on."
fi

PRE_HEALTH=0
if [ -n "$HEALTH_URL" ]; then
    case "$(http_code)" in 2??|3??) PRE_HEALTH=1 ;; *) log "Note: the site was not answering OK before the deploy - health check will only warn." ;; esac
fi

git_ diff --quiet "$PREV" "$NEW" -- composer.lock || LOCK_CHANGED=1
find_pending_migrations
if [ -n "$PENDING" ]; then
    log "Pending migrations:"; echo "$PENDING" | sed 's/^/    /'
    check_pending_migrations
else
    log "No pending migrations - the database is not changed."
fi

if [ -n "$PENDING" ]; then
    if [ "$DB_BACKUP" = 1 ]; then backup_database; fi
    if [ "$MAINTENANCE" = 1 ]; then php artisan down --retry=30; MAINT=1; fi
fi

save_protected
if [ "$LOCK_CHANGED" = 1 ]; then cp -a vendor "$WORK/vendor.prev"; fi

STATE=switched
switch_code "$NEW"
restore_protected
log "Code switched to ${NEW:0:8}"

if [ "$LOCK_CHANGED" = 1 ]; then
    log "composer.lock changed - composer install"
    composer install --no-dev --prefer-dist --optimize-autoloader --no-progress --ignore-platform-req=php
else
    composer dump-autoload -o --no-interaction
fi

php artisan --version >/dev/null || fail "The app does not boot (error above)."

php artisan migrate --force
if [ -n "$PENDING" ]; then MIGRATED=1; fi

refresh_caches
fix_permissions

if [ "$MAINT" = 1 ]; then php artisan up; MAINT=0; fi

apply_code

if [ -n "$HEALTH_URL" ]; then
    if [ "$PRE_HEALTH" = 1 ]; then
        health_check
    else
        health_check || log "Health check failed, but the site was already failing before - not rolling back."
    fi
fi

STATE=done
record_deploy OK
log "=== Deploy OK: ${NEW:0:8} is live ==="
