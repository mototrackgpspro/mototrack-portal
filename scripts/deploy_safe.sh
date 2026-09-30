#!/bin/bash
# MotoTrack - run this on the VPS AFTER every FTP upload.
# Usage:  bash /var/www/mototrack/scripts/deploy_safe.sh
set -e
APP=/var/www/mototrack
cd "$APP"

echo "[1/6] Fix Windows line endings on uploaded scripts"
sed -i 's/\r$//' scripts/*.sh 2>/dev/null || true

echo "[2/6] Rebuild class map (needed when new folders/classes are uploaded, e.g. staff/)"
composer dump-autoload -o

echo "[3/6] Check the app boots before restarting anything"
if ! php artisan --version >/dev/null 2>&1; then
    php artisan --version   # show the error
    echo "!!! App does not boot - fix the error above. Workers were NOT restarted."
    exit 1
fi

echo "[4/6] Migrations + caches"
php artisan migrate --force
php artisan config:clear
php artisan view:clear
php artisan route:clear
php artisan config:cache
# NOTE: no 'cache:clear' - with Redis it can wipe the tracker's position stack

echo "[5/6] Permissions (FTP uploads can leave wrong owner)"
chown -R www-data:www-data storage bootstrap/cache app Tobuli staff config resources routes 2>/dev/null || true

echo "[6/6] Restart web + workers"
service php8.*-fpm restart 2>/dev/null || service php-fpm restart 2>/dev/null || true
supervisorctl restart gpswox-insert 'mototrack-events:*'
sleep 5
supervisorctl status

if supervisorctl status | grep -E 'gpswox-insert|mototrack-events' | grep -qv RUNNING; then
    echo "!!! A worker is not running:"
    tail -n 20 storage/logs/insert.log
    exit 1
fi

TZ_SET=$(php artisan tinker --execute="echo config('app.timezone');" 2>/dev/null | tail -n 1)
if [ "$TZ_SET" != "UTC" ]; then
    echo "!!! WARNING: app timezone is '$TZ_SET' - must be UTC (config/app.php), or times will be wrong"
fi

echo "=== Deploy OK - tracking is running ==="
