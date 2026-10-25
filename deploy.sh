#!/bin/bash
# Manual deploy on the VPS - same safe steps as the GitHub deploy (scripts/server-deploy.sh):
# checks, database backup before new migrations, automatic rollback if anything fails.
#
#   bash deploy.sh             -> latest main
#   bash deploy.sh <commit>    -> that commit of main (go back to an older version)
#
# First-time server setup: see DEPLOYMENT.md.
# (The old version of this script ran `php artisan cache:clear`, which wipes the tracker's Redis position stack.)

set -e
APP_DIR="${APP_DIR:-/var/www/mototrack}"
cd "$APP_DIR"
git -c safe.directory="$APP_DIR" fetch --quiet origin main
TARGET="${1:-origin/main}"
git -c safe.directory="$APP_DIR" show "$TARGET:scripts/server-deploy.sh" | tr -d '\r' > /tmp/mototrack-server-deploy.sh
APP_DIR="$APP_DIR" exec bash /tmp/mototrack-server-deploy.sh "$TARGET"
