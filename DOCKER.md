# MotoTrack with Docker (local development only)

Not for live servers. Live deploys stay as in `DEPLOYMENT.md`.

## First start
Run from the project folder. Docker Desktop must be running, and `vendor/` must exist.

1. Create `.env.docker` **before** starting (without it, Docker makes a folder with that name and the app fails).
   Windows PowerShell:

       $k = -join ((48..57) + (65..90) + (97..122) | Get-Random -Count 32 | ForEach-Object { [char]$_ })
       (Get-Content docker/env.docker.example) -replace '^APP_KEY=$', "APP_KEY=$k" | Set-Content .env.docker

   On Mac / Linux, copy the file and set `APP_KEY` to any random 32 characters. Never copy your live `.env`.
2. Start: `docker compose up -d --build`
3. Import copies of both databases (the web pages will not work with empty databases).
   Keep the dump files private and delete them afterwards:

       docker compose cp web.sql mysql:/tmp/web.sql
       docker compose cp traccar.sql mysql:/tmp/traccar.sql
       docker compose exec mysql sh -c "mysql -uroot -plocalsecret mototrack_portal < /tmp/web.sql"
       docker compose exec mysql sh -c "mysql -uroot -plocalsecret mototrack_traccar < /tmp/traccar.sql"
       docker compose exec mysql rm /tmp/web.sql /tmp/traccar.sql

4. Open http://localhost:8080
5. Optional workers: `docker compose --profile workers up -d`

After changing `socket/socket.js`, rebuild it: `docker compose up -d --build socket`.
Start containers with `docker compose`, not with the Run button on a single image.

## Daily use
| Task | Command |
|---|---|
| Status | `docker compose --profile workers ps` |
| Logs | `docker compose logs -f app web` |
| Artisan | `docker compose exec app php artisan <command>` |
| Stop | `docker compose --profile workers down` |

`docker compose down -v` also DELETES the local database and Redis data.

## No internet inside the app (on purpose)
The app, workers, database, Redis and socket are on a network without internet access, so a database copy
with real SMS / payment / push settings cannot contact anyone. Because of this, features that call outside
services (address lookup, SMS, push, payments, CMSV6) fail locally. Your browser can still load map tiles.

Removing `internal: true` from `docker-compose.yml` turns internet access on. Do that only after every live
credential and notification token has been removed from the local database.

## Not included
- Traccar (live tracker data). Its controls in the web panel use host commands and do not work here.
- MySQL and Redis ports are not opened to your computer. Use `docker compose exec mysql mysql -uroot -plocalsecret`.

## Settings
- `PHP_VERSION=8.2 docker compose build` builds another PHP version (default 8.5; match the live server).
  In PowerShell: `$env:PHP_VERSION="8.2"; docker compose build`
- Port 8080 busy: set `WEB_PORT`, and the same port in `APP_URL` in `.env.docker`.
- Linux hosts only: if Laravel cannot write, give the container user write access to `storage/` and `bootstrap/cache/`.
