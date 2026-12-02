# Deployment

Status: **not started (Phase 9).** Production rules already in force: `DemoSeeder` refuses to run in production, no seeded admin passwords, and Eloquent strict mode is disabled only in production. Follow blueprint §29. Phase 6's portal TLS/WebSocket proxy and Reverb environment split are documented in [`realtime.md`](realtime.md); production process supervision and TLS deployment still need execution here.

## Production runbook (Phase 9, backend)

### 1. Environment (`.env`, never committed)
| Key | Production value |
|---|---|
| `APP_ENV` / `APP_DEBUG` | `production` / `false` (the JSON error renderer never leaks 5xx details anyway) |
| `APP_URL` / `ADMIN_URL` | `https://portal.<domain>` / `https://admin.<domain>`; email links are built from these, never from the request Host |
| `APP_KEY` | generated **once**; back it up separately (see §5) |
| `SESSION_DRIVER` / `SESSION_SECURE_COOKIE` | `database` / `true` (cookies are host-only, HttpOnly, SameSite=Lax) |
| `QUEUE_CONNECTION` | `database` (emails, notifications and broadcasts are queued after commit) |
| `BROADCAST_CONNECTION`, `REVERB_*` | `reverb`; `REVERB_ALLOWED_ORIGINS` = the portal host only (see `realtime.md` for the WSS proxy) |
| `MAIL_*` | a real SMTP transport (local uses `log`) |
| `DB_*` | a dedicated least-privilege MySQL user for this database only |
| `SEED_ADMIN_*`, `DEMO_USER_PASSWORD` | **unset**: those seeders refuse to run in production |

### 2. First install
```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan key:generate                      # new environment ONLY
php artisan migrate --force
php artisan db:seed --class=RbacSeeder --force
php artisan db:seed --class=CatalogSeeder --force
php artisan db:seed --class=MatchingSettingSeeder --force
php artisan sathi:admin:bootstrap you@domain --first-name=… --last-name=… --username=…   # invitation link, MFA enforced
php artisan storage:link
php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan event:cache
```

### 3. Long-running processes (systemd)
```ini
# /etc/systemd/system/sathiconnect-queue.service
[Unit]
Description=SathiConnect queue worker
After=network.target mysql.service
[Service]
User=www-data
WorkingDirectory=/srv/sathiconnect
ExecStart=/usr/bin/php artisan queue:work --sleep=3 --tries=3 --max-time=3600
Restart=always
[Install]
WantedBy=multi-user.target
```
```ini
# /etc/systemd/system/sathiconnect-reverb.service
[Unit]
Description=SathiConnect Reverb WebSocket server
After=network.target
[Service]
User=www-data
WorkingDirectory=/srv/sathiconnect
ExecStart=/usr/bin/php artisan reverb:start --host=127.0.0.1 --port=8080
Restart=always
[Install]
WantedBy=multi-user.target
```
Scheduler (cron, `www-data`): `* * * * * cd /srv/sathiconnect && php artisan schedule:run >> /dev/null 2>&1`. It runs reset-token purges (both brokers, hourly), stale-request cleanup (every 15 min) and failed-job pruning (daily). Reverb listens on loopback only; Apache terminates TLS and proxies `wss://` (see `realtime.md`).

### 4. Each deployment
```bash
php artisan down --render="errors::503"
git pull --ff-only
composer install --no-dev --optimize-autoloader
npm ci && npm run build
mysqldump --single-transaction sathiconnect > backup-$(date +%F-%H%M).sql   # BEFORE migrating
php artisan migrate --force                    # forward-only migrations after go-live
php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan event:cache
php artisan queue:restart && sudo systemctl restart sathiconnect-reverb
php artisan up
curl -fsS https://portal.<domain>/up
```

### 5. Backups and keys
- **Nightly:** `mysqldump --single-transaction --routines` to off-host storage; restore-test monthly into a scratch database, then run `php artisan migrate:status` and log in as a test account.
- **`APP_KEY` encrypts the MFA secrets and recovery-code data** (and keys the recovery-code HMAC). Store it apart from the database backups. Restoring a database without its matching key makes every MFA enrollment unusable.
- **Never run `key:generate` on an existing environment.** Key rotation needs Laravel's `APP_PREVIOUS_KEYS` plus a re-encryption plan (see `known-limitations.md`).

### 6. Post-deploy verification
- `/up` returns 200.
- A user login on the portal host and an admin login (with MFA) on the admin host both work.
- A user API path on the admin host returns 404.
- Two browsers exchange a chat message live (Reverb).
- An email link (password reset) points at the correct host.
- `php artisan schedule:list` shows the four maintenance tasks.

### 7. CI
`.github/workflows/ci.yml` runs on push and PR:
- **backend:** PHP 8.4 + MySQL 8.0 service, `pint --test`, `composer audit`, then the full `php artisan test` (including the multi-process seat races);
- **frontend:** Node 24, `npm ci`, `typecheck`, `build`, `npm audit --audit-level=high`.

Checked locally on 2026-12-02: Pint clean, no Composer or npm advisories, `vue-tsc` exit 0, full suite green.
