# Deployment (GitHub CI/CD → VPS)

```
push to any branch / pull request ──► CI checks (.github/workflows/ci.yml)
merge / push to main ──► CI checks ──► all green? ──► deploy on the VPS (scripts/server-deploy.sh)
                                          │                      │
                                          └ red: nothing deployed └ any step fails: previous version is put back
```

## Your server .env and running services are never touched

- **`.env`:** the server's `.env` is never replaced, changed or deleted.
  - Every code switch leaves it out, so git never writes it.
  - A commit that still contains `.env` is refused.
  - After each switch the deploy checks that `.env` is byte-for-byte the same.
- **Services:** supervisor and its workers (`gpswox-insert`, `mototrack-events`), the Socket.IO server, cron and the scheduler, Traccar, Redis, MySQL and nginx are **not stopped or restarted**. There is no maintenance mode.
  - php-fpm only gets a *graceful reload*: running requests finish, the site never goes down, and new requests use the new code.
  - The workers keep running and pick up new code at their next restart. Your scheduler already restarts supervisord every hour.
  - To restart the workers right after a deploy, run `RESTART_WORKERS=1 bash deploy.sh` on the server.
- If a deploy fails, the previous code is put back the same way, again without stopping anything.

## Your data is never touched

- The deploy runs only `php artisan migrate --force`. It **never** runs seeders (`db:seed`), `migrate:fresh`, `refresh`, `reset` or `rollback`.
- Before anything changes, every migration that has not run yet on the server is checked by `scripts/migration-guard.php`:
  - **Allowed:** new tables, new columns, new indexes, new rows.
  - **Stops the deploy:** anything that would UPDATE, DELETE, TRUNCATE, DROP, rename or change the type of existing data. It also stops for migrations that write to the tracker (GPS history) database or run a seeder. Nothing is changed, the old version keeps running, and the run shows which file stopped it and what it would change.
  - **To approve a reviewed data change:**
    - for every deploy: add the comment `// deploy-allow-data-change: <why>` to the migration file, commit and push;
    - or once, on the server: `ALLOW_DATA_MIGRATIONS=1 bash deploy.sh`.
- The deploy stops if the database has no migrations table or the table is empty, which means a wrong or empty database.
- The web database is backed up to `/var/backups/mototrack` before any migration runs. The tracker database (GPS history) is not part of that backup.
- With no pending migrations, the database is not touched at all: only the code changes.

**CI checks** (PHP 8.5, the same `vendor/` that is in git):
- `.env` is not committed, and there are no merge conflict markers
- migrations added in the push or pull request don't change existing data (same guard)
- `composer dump-autoload` and the app boots
- PHP syntax of every project file
- every Blade view compiles to valid PHP (the error names the source view)
- unit tests (`phpunit.xml`)

**Deploy on the VPS** (`scripts/server-deploy.sh`):
1. Stops if files were edited directly on the server, so they are never overwritten.
2. Checks pending migrations with the data guard (see above). When migrations will run, it backs up the web database to `/var/backups/mototrack` (the last 10 are kept).
3. Switches the code, rebuilds autoload (`composer install` runs only when `composer.lock` changed), checks the app boots and runs the migrations.
4. Clears the compiled Blade views only (`view:clear`). It never clears the app, config or route cache and never runs `optimize`, so the Redis position stack and the config stay safe.
5. Fixes permissions on `storage` and `bootstrap/cache`, gracefully reloads php-fpm and checks that the site answers. Nothing is stopped.
6. If anything fails, it puts the previous code back and the GitHub run turns red.

`.env`, uploads, logs and other files that are not in git are never touched. The log is at `storage/logs/deploy.log`.

---

## One-time setup

### 1. Clean the repository (on your PC)

`.env` is committed to git. CI refuses to run until it is removed. It must also go before the server is connected to git: otherwise a reset would replace the server's `.env` with your local one.

```bash
git checkout main
git pull
git merge rokon                 # main must contain everything that runs on the server today
git rm --cached .env            # keeps your local file, only stops tracking it
git commit -m "Stop tracking .env; add CI/CD"
git push origin main            # the deploy fails harmlessly until steps 2 and 3 are done
```

`.env` is still in the old git history on GitHub. Change any real password or key that was in it: database, mail, SMS, payment gateways, the Amar Team webhook secret.

### 2. Connect the server folder to git (on the VPS, as root)

```bash
cd /var/www/mototrack
cp -a .env /root/mototrack.env.backup
tar czf /root/mototrack-before-git-$(date +%F).tgz --exclude=./storage/logs --exclude=./node_modules .

# read-only key so the server can pull from GitHub
ssh-keygen -t ed25519 -N "" -f /root/.ssh/mototrack_github -C "mototrack-vps"
printf 'Host github.com\n  IdentityFile /root/.ssh/mototrack_github\n  IdentitiesOnly yes\n' >> /root/.ssh/config
cat /root/.ssh/mototrack_github.pub
#  -> GitHub repo > Settings > Deploy keys > Add deploy key (leave "Allow write access" OFF)
ssh -T git@github.com           # answer "yes"; it should greet the repo

git config --global --add safe.directory /var/www/mototrack
```

If the folder is **not** a git checkout yet (there is no `.git` folder):
```bash
git init -q
git remote add origin git@github.com:codingspider/mototrack-portal.git
git config core.fileMode false
git fetch origin main
git symbolic-ref HEAD refs/heads/main
git reset -q origin/main        # only links the folder to git, no file is changed yet
git branch -u origin/main
```
If it **is** already a git checkout:
```bash
git remote set-url origin git@github.com:codingspider/mototrack-portal.git
git config core.fileMode false
git fetch origin main
git reset -q origin/main
```

See what differs between the server and GitHub `main`:
```bash
git status --short -- . ':(exclude)vendor'
git diff --ignore-cr-at-eol --stat -- . ':(exclude)vendor'     # real changes; Windows line endings ignored
```
If a file listed there has a change that exists only on the server and you still need it, copy it to your PC, commit it to `main`, push, run `git fetch origin main && git reset -q origin/main`, and check again. When nothing important is left:

```bash
git cat-file -e origin/main:.env 2>/dev/null && echo "STOP: .env is still in git - do step 1 first"
git restore --source=origin/main --staged --worktree -- . ':(exclude).env'   # updates the code, never touches .env
cmp .env /root/mototrack.env.backup && echo ".env OK"     # must print ".env OK"
bash scripts/server-deploy.sh
```

### 3. Let GitHub log in to the server

On the VPS:
```bash
ssh-keygen -t ed25519 -N "" -f /root/.ssh/github_actions -C "github-actions-deploy"
cat /root/.ssh/github_actions.pub >> /root/.ssh/authorized_keys
cat /root/.ssh/github_actions        # the whole private key -> secret VPS_SSH_KEY
```
On your PC, run `ssh-keyscan -p 22 YOUR_SERVER_IP` and copy the output to the secret `VPS_KNOWN_HOSTS`.

GitHub repo > Settings > Secrets and variables > Actions > New repository secret:

| Secret | Value |
|---|---|
| `VPS_HOST` | server IP |
| `VPS_USER` | `root` (another user needs passwordless sudo for chown, systemctl and supervisorctl) |
| `VPS_SSH_KEY` | private key from above |
| `VPS_PORT` | only if SSH is not on port 22 |
| `VPS_PATH` | only if the project is not in `/var/www/mototrack` |
| `VPS_KNOWN_HOSTS` | output of `ssh-keyscan` (recommended) |

Optional settings in GitHub:
- **Manual approval before each deploy:** Settings > Environments > `production` > Required reviewers.
- **No merge into main while checks are red:** Settings > Branches > add a rule for `main` > Require status checks > `CI / Checks`.

---

## Every day

1. Work on your branch (`rokon`) and push. CI checks it, and you see the result in the Actions tab.
2. Open a pull request into `main`, wait for it to turn green, then merge. The deploy starts by itself.
3. Do not edit files on the server or upload by FTP any more. The next deploy stops if tracked files were changed on the server.

**Go back to an older version:**
- In GitHub, open an older successful "Deploy to VPS" run and click **Re-run all jobs**.
- Or on the VPS, run `bash deploy.sh <commit>`.

Migrations are not undone. Database backups are in `/var/backups/mototrack`.

**Deploy main again:** Actions > Deploy to VPS > Run workflow.

**Settings for the deploy script** can be changed as environment variables. The defaults are at the top of `scripts/server-deploy.sh`: `RESTART_WORKERS=1`, `WORKERS`, `RELOAD_PHP_FPM=0`, `MAINTENANCE=1`, `HEALTH_URL`, `HEALTH_HOST`, `BACKUP_DIR`, `KEEP_BACKUPS`, `DB_BACKUP=0` to skip the backup.

If the VPS is not on PHP 8.5 (check with `php -v`), change `PHP_VERSION` in `.github/workflows/ci.yml`.

---

## Several servers: nothing may run twice

The same code runs on every web server. What each server runs is set in its own `.env` and supervisor, never in git.

| `.env` line | Meaning | Not set |
|---|---|---|
| `SCHEDULE_SENDING_JOBS=false` | The scheduler skips the jobs that SMS / email / call customers or talk to DGePay (list: `SENDING_JOBS` in `app/Console/Kernel.php`). Use it on a test server while another server is live for the same customers. | they run |
| `AUTO_REPAIR_ENABLED=false` | This server never sends the auto-repair SMS to trackers (`devices:auto_repair`), not by the scheduler and not by hand (`--dry-run` still works). Keep it on Server 2. | it runs |
| `TRACCAR_ENABLED=false` | Traccar runs on another server: the watchdog never starts it here and Server Status does not report it as down. Keep it on Server 2. | checked / restarted here |
| `WORKERS_ENABLED=false` | `scripts/watchdog.sh` leaves Traccar, `gpswox-insert` and `mototrack-events` stopped on this server. Use it on a server where another server does that work. | watchdog restarts them |

Built in, no setting needed:
- Every scheduled job runs on one server only (`onOneServer`) when the servers share the Redis cache. The lock names are the same on every server even if their PHP paths differ.
- Insert / events workers on different servers no longer remove each other's locks (`ProcessManager` keeps the host name).

**Test phase** (Server 3 live with its own DB, Server 2 + Server 1 being tested): on Server 2 set `SCHEDULE_SENDING_JOBS=false`. Before the first start of `mototrack-events` on a copied database, empty its `send_queue` table, or it sends the alerts that were still waiting on the old server again.

**After cutover** (all servers on Server 1's DB and Redis): one server runs the scheduler, `gpswox-insert` and `mototrack-events`; the other servers have `WORKERS_ENABLED=false` and those supervisor programs stopped (`autostart=false`). Set `SCHEDULE_SENDING_JOBS=true` (or remove the line) on the server that runs the scheduler. All servers need the same `CACHE_DRIVER=redis` and Redis cache settings.
