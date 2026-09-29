# CMSV6 integration for MotoTrack

Self-contained module: everything lives in this `cmsv6/` folder. Existing MotoTrack code is **not modified**, except for two one-line registrations (step 1).

## What it does

| Feature | How |
|---|---|
| **Live GPS** | `cmsv6:sync` polls CMSV6 `getDeviceStatus` every 10 s and pushes positions into MotoTrack's normal queue (`PositionsStack` → `insert:run`), the same path `gpsdata_insert` uses. Map, history, alerts, reports and Socket.io work with no other changes. |
| **Live video (web)** | New page **`/cmsv6/videos`**: vehicle list, camera player, main/sub stream switch |
| **Recordings (web)** | "Recordings" tab on the same page: search a day, then play files |
| **Flutter API** | `/api/cmsv6/devices`, `/api/cmsv6/devices/{id}/live`, `/api/cmsv6/devices/{id}/recordings` (auth with `user_api_hash`) |
| **Security** | The CMSV6 password stays on the server. Users only see devices they can already see in MotoTrack; admin and supervisor see all. |

## Folder layout

```
cmsv6/
├── config/cmsv6.php              all settings (read from .env)
├── routes/web.php                /cmsv6/videos ...
├── routes/api.php                /api/cmsv6/...
├── resources/views/videos.blade.php
└── src/
    ├── Cmsv6ServiceProvider.php  registers config, routes, views, commands, schedule
    ├── Cmsv6Client.php           CMSV6 API calls + jsession caching / auto re-login
    ├── DeviceDirectory.php       CMSV6 devIdno <-> MotoTrack IMEI, per-user access
    ├── PositionMapper.php        CMSV6 status row -> MotoTrack position
    ├── VideoUrls.php             builds player / RTSP / RTMP / FLV / HLS URLs
    ├── Cmsv6Exception.php
    ├── Console/SyncCommand.php   php artisan cmsv6:sync [--once]
    ├── Console/TestCommand.php   php artisan cmsv6:test [--raw]
    └── Http/Controllers/VideoController.php
```

## Install

### 1. Register the module (the only edits to existing files)

**composer.json**: in `autoload.psr-4`, add one line:

```json
"CustomFacades\\" : "Facades",
"Cmsv6\\": "cmsv6/src/"
```

**config/app.php**: in `providers`, add one line after `\App\Providers\AuthManagerProvider::class,`:

```php
\Cmsv6\Cmsv6ServiceProvider::class,
```

### 2. Add to `.env`

```dotenv
CMSV6_ENABLED=false                  # keep false until cmsv6:test looks good
CMSV6_API_URL=http://CMS_IP:8080     # server -> CMSV6 API
CMSV6_PUBLIC_URL=https://video.mototrack24.com   # browser -> CMSV6 web player (must be https)
CMSV6_ACCOUNT=api_user
CMSV6_PASSWORD=secret
CMSV6_TIMEZONE=Asia/Dhaka            # timezone of CMSV6 GPS times
CMSV6_SYNC_INTERVAL=10
CMSV6_VIDEO_MODE=iframe              # iframe | flv | hls
CMSV6_MEDIA_PORT=6604
# CMSV6_MEDIA_HTTP=https://video.mototrack24.com:6604   # only for flv / hls modes
# CMSV6_DEVICE_MAP="100001:864000000000001"             # only if devIdno != IMEI
# CMSV6_ACC_BIT=1                                        # s1 bit for ignition; empty disables it
```

### 3. Load it

```bash
composer dump-autoload
php artisan config:clear
php artisan cmsv6:test          # login + device list + live positions (read-only)
php artisan cmsv6:test --raw    # also prints one raw status row, useful for checking fields
```

### 4. Add the devices in MotoTrack

For each CMSV6 device, create a MotoTrack device whose **IMEI = CMSV6 devIdno**, or use `CMSV6_DEVICE_MAP`. `cmsv6:test` shows which ones are missing.

### 5. Turn it on

```bash
# set CMSV6_ENABLED=true in .env, then
php artisan config:cache
php artisan cmsv6:sync --once   # push one round of positions now
```

After that, the existing Laravel scheduler (`schedule:run` cron) starts `cmsv6:sync` every minute automatically.

Open **https://mototrack24.com/cmsv6/videos**. To add it to the menu later, link to `route('cmsv6.videos')`. To open a specific vehicle directly, use `/cmsv6/videos?device={id}`.

## HTTPS for video (important)

The portal uses HTTPS, so browsers block an `http://` player or stream. Put CMSV6 behind HTTPS. One option is an nginx reverse proxy with a Certbot certificate on a DNS-only (not Cloudflare-proxied) subdomain:

```nginx
server {
    listen 443 ssl;
    server_name video.mototrack24.com;
    # ssl_certificate ... (certbot)
    location / {
        proxy_pass http://CMS_IP:8080;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "upgrade";
        proxy_set_header Host $host;
        proxy_buffering off;
    }
}
```

The CMSV6 player also connects to the media port (6604 by default), which needs HTTPS/WSS as well. Some CMSV6 versions have an SSL option for this in the server config. Check with your CMSV6 provider.

## Flutter usage

```
GET /api/cmsv6/devices?user_api_hash=XXX
GET /api/cmsv6/devices/{id}/live?channel=0&stream=1&user_api_hash=XXX
   -> channels[] each with rtsp / rtmp / flv / hls; play rtsp with media_kit or flutter_vlc_player
GET /api/cmsv6/devices/{id}/recordings?date=2026-09-29&location=1&user_api_hash=XXX
```

## Notes and limits

- The jsession inside a video URL belongs to the API account. Use a dedicated CMSV6 sub-account that only has the MotoTrack vehicles.
- URL formats differ slightly between CMSV6 versions. The templates in `config/cmsv6.php` can be overridden from `.env` (`CMSV6_PLAYER_TEMPLATE`, `CMSV6_FLV_TEMPLATE`, `CMSV6_HLS_TEMPLATE`) without code changes.
- Speed (`sp`, ÷10), lat/lng (÷1,000,000) and the ACC bit follow the standard CMSV6 API. Check them against `cmsv6:test --raw` on your server.
- Rollback: set `CMSV6_ENABLED=false` (sync stops and pages return 404), or remove the two registration lines.
