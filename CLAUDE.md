# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

MotoTrack: a GPS fleet-tracking web platform. It is a customized GPS-Server (GPSWOX/"Tobuli") codebase on Laravel 8 (PHP 8.1 in CI), with MySQL, Redis, and a Node Socket.IO server. It is deployed to a Linux VPS at `/var/www/mototrack`. Repo: codingspider/mototrack-portal; working branch `rokon`, main branch `main`.

## Commands

```bash
composer install
php artisan migrate
php artisan serve                      # local web app
vendor/bin/phpunit                     # all tests (tests/Unit, tests/Feature)
vendor/bin/phpunit tests/Unit/DashboardCacheTest.php
vendor/bin/phpunit --filter test_name  # single test
php artisan insert:run                 # position-ingest worker (long-running)
php artisan queue:work redis --queue=tracker
php artisan cmsv6:sync [--once]        # CMSV6 poller (see cmsv6/README.md)
php artisan cmsv6:test                 # read-only check of the CMSV6 login, devices and live status
php artisan dgepay:reconcile
node socket/socket.js                  # Socket.IO server (deps: npm install --prefix socket)
npx gulp                               # front-end asset build (gulpfile.js, node-sass)
```

- There is no linter. CI (`.github/workflows/ci.yml`, PHP 8.5, uses the `vendor/` committed in git) runs: `.env`-not-committed, merge-marker and forbidden-command checks, a migration data guard, `composer dump-autoload` + app boot, `php -l` on all project PHP files, compiling every Blade view and linting the result, and `vendor/bin/phpunit` (`phpunit.xml`: tests/Unit without the two DB-dependent tests).
- Pushing to `main` triggers `.github/workflows/deploy.yml`: the CI checks first, then over SSH it runs `scripts/server-deploy.sh` from the deployed commit. That script works on the git checkout at `/var/www/mototrack`. It refuses if tracked files were edited on the server; runs only `migrate --force` (never seeders / fresh / refresh / rollback) and first checks every pending migration with `scripts/migration-guard.php`, which stops a deploy whose migrations would UPDATE / DELETE / DROP / rename / retype existing data unless the file has a `// deploy-allow-data-change: <why>` comment (or `ALLOW_DATA_MIGRATIONS=1` by hand); then it backs up the DB before migrations, switches code with `git reset --soft` + `git restore` excluding `.env` (git never writes the server `.env`; a commit containing `.env` is refused), `composer dump-autoload -o` (or `composer install` when composer.lock changed), a boot check, `migrate --force`, `view:clear` only (never config / route / app cache or optimize), a graceful php-fpm reload, then a health check, and rolls back to the previous commit on any failure. It never stops or restarts supervisor workers, sockets, cron, Traccar or other services and uses no maintenance mode (opt-in: `RESTART_WORKERS=1`, `MAINTENANCE=1`). `deploy.sh` is the manual wrapper for it. Setup and usage: `DEPLOYMENT.md`. `scripts/deploy_safe.sh` is the old FTP-upload procedure. `scripts/watchdog.sh` restarts the workers if they stop.
- **Never run `php artisan cache:clear`, `config:clear`, `config:cache`, `optimize` / `optimize:clear`, `migrate:fresh` / `refresh` / `reset` or anything that erases data on production.** With the Redis cache driver it wipes the tracker's position stack (noted in `deploy_safe.sh`). After changing Blade views, `php artisan view:clear` is enough.
- Config is read from `.env` (see `.env.example`). Several keys are unusual and lowercase, e.g. `web_database`, `traccar_database`, `server`, `key`, `admin_user`.

## Architecture

### Code layout (non-standard PSR-4 roots, see `composer.json`)
- `app/`: standard Laravel layer: Http controllers (`Admin`, `Api`, `Auth`, `Frontend`), Console commands, Jobs, Events and Listeners.
- `Tobuli/`: the core domain library (`Tobuli\`): `Entities` (Eloquent models), `Repositories`, `Services`, `Validation`, `Reports`, `History`, `Protocols`, `Sensors`, `Helpers`, and `Views` (Blade templates for the main UI). Business logic lives here far more than in controllers.
- `Facades/` (`CustomFacades\`) and `ModalHelpers/`: facade wrappers, e.g. `CustomFacades\Repositories\DeviceRepo`. Code often reaches repositories through these facades.
- `Tobuli/Helpers/*.php` files (Helper, FormHelper, etc.) are autoloaded as global functions via composer `files`. After adding or moving classes, run `composer dump-autoload`.
- Self-contained add-on modules, each with its own service provider registered in `config/app.php`. Each has its own README, so read it before changing the module:
  - `staff/` (`Staff\`): Regional Head and Sales roles with a restricted panel.
  - `cmsv6/` (`Cmsv6\`): CMSV6 live GPS and video integration. Its web page (`cmsv6/resources/views/videos.blade.php`) extends `Admin.Layouts.default` and scopes all its CSS under `.cmsv6-video`.
  - `dgepay/`: DGePay payment gateway demo and docs. The live integration and the `dgepay:reconcile` command are in `app/`.
- `resources/lang` vs `resources/original_lang`: translations. `ServerTranslationsCommand` manages them.
- `Claude outputs/`, `mototrack/`, `socket/socket copy.js`, `alert_push_test.php`, `device_check.php` and similar root-level files are scratch or one-off artifacts, not app code.

### Navigation
The admin top menu is built in `getNavigation()` (`Tobuli/Helpers/NavigationHelper.php`). The Resources menu is addressed by the fixed index `$items[3]` in many places, so never insert a menu item into the middle of `$items` early in the function. Splice it in later by route, as the Videos item does after Devices. The left rail is `Tobuli/Views/Admin/Layouts/partials/rail_menu.blade.php`.

### Data flow
1. A tracker server (a Traccar-derived Java service in `/opt/traccar`, controlled by `Tobuli\Helpers\Tracker`) receives device data. It uses a second DB connection, `traccar_mysql`.
2. Positions go onto a Redis stack (`App\Console\PositionsStack`). `insert:run` (`InsertCommand`, run under supervisor) drains it via `PositionsWriter` into per-device position tables. The CMSV6 sync feeds the same stack.
3. Events and alerts are processed through the Redis `tracker` queue (`queue:work redis --queue=tracker`, scheduled every minute).
4. `socket/socket.js` (Socket.IO, default port 9002, config from `../.env`) subscribes to Redis and pushes live updates to browser rooms.
5. `app/Console/Kernel.php` is the scheduler. Note that new commands must also be listed in its `$commands` array.

### Several servers (load balancer)
No job may run twice. Every scheduled job is `onOneServer()` with lock names that don't depend on the PHP path (`app/Console/Scheduling/`), `ProcessManager` only checks `/proc` for workers of its own host, and two `.env` switches decide what a server runs: `SCHEDULE_SENDING_JOBS=false` skips the customer SMS / email / payment jobs (`Kernel::SENDING_JOBS`), and `WORKERS_ENABLED=false` makes `scripts/watchdog.sh` leave Traccar and the insert / events workers stopped. Both default to true. New scheduled jobs that message customers or call a payment gateway must be added to `Kernel::SENDING_JOBS`. See `DEPLOYMENT.md`.

Per-device position tables are created and altered dynamically (see `AlterPositionTablesCommand`, `SplitDevicesCommand`), so don't assume a single positions table.

### CMSV6 video
- The browser and app get stream URLs from `/cmsv6/videos/{id}/live` (web) and `/api/cmsv6/devices/{id}/live` (mobile). `{id}` is MotoTrack's internal device id, not the IMEI. The device list entries also carry `model`, `sim`, `plate_number` and `users` (owner email and phone, limited to users the viewer may see).
- The CMSV6 web player is loaded in an iframe from `CMSV6_PUBLIC_URL`, which must be HTTPS. The player then opens its own `wss://` connections to the media server (ports 16604 and 16605), and the address it uses is chosen by CMSV6, not by this app. If that certificate does not match the hostname the browser blocks it (`ERR_CERT_COMMON_NAME_INVALID`) and the video stays black. Fix it on the CMSV6 server, not in this codebase.

### Roles
Admin, manager, regular user, plus Regional Head and Sales (staff module). Permissions go through `$user->perm('module', 'view'|...)`. The staff role is blocked from every page except its own panel by middleware.

## Misc
- Some vendor-supplied files (e.g. `Tobuli/Helpers/Tracker.php`) are obfuscated with hex-escaped strings. Treat them as read-only unless necessary.
- `API_DOCUMENTATION.md` documents the mobile API (`user_api_hash` auth); a Flutter app consumes `/api/*`.
- `CHANGELOG.md` is stale (last entry 2019), so don't treat it as current.
- Tests are sparse (about 7 files), so verify behavior manually for changes outside those areas.
