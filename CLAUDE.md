# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

MotoTrack: a GPS fleet-tracking web platform. It is a customized GPS-Server (GPSWOX/"Tobuli") codebase on Laravel 8 (PHP 8.1 in CI), with MySQL, Redis, and a Node Socket.IO server. It is deployed to a Linux VPS at `/var/www/mototrack`. Repo: Codex-Software-BD/mototrac-gps-web; working branch `rokon`, main branch `main`.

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

- There is no linter. CI (`.github/workflows/ci.yml`) only runs `php -l` over `app/` and `Tobuli/`, and its failures are swallowed with `|| true`.
- Pushing to `main` triggers `.github/workflows/deploy.yml`: it rsyncs the repo to the VPS (excluding `.env`, `vendor`, `node_modules`) and then runs commands over SSH. `deploy.sh` is the manual deploy. `scripts/deploy_safe.sh` is the one to run on the VPS after every FTP upload: it does `composer dump-autoload -o`, checks the app boots, runs migrations, caches config, fixes ownership, and restarts the supervisor workers `gpswox-insert` and `mototrack-events:*`. `scripts/watchdog.sh` restarts those workers if they stop.
- **Never run `php artisan cache:clear` on production.** With the Redis cache driver it wipes the tracker's position stack (noted in `deploy_safe.sh`). After changing Blade views, `php artisan view:clear` is enough.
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
5. `app/Console/Kernel.php` is the scheduler. Note that new commands must also be listed in its `$commands` array. It also restarts supervisord hourly.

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
