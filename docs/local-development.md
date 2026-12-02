# Local Development

## Prerequisites (verified on this machine)
PHP 8.4.28 CLI + PHP 8.4-FPM, Composer 2.9.2, MySQL 8.0.46, Apache 2.4.58, Node 24.18, and npm.

## Databases
`sathiconnect` (development) and `sathiconnect_testing` (PHPUnit). Both are owned by the dedicated user `sathiconnect`@`127.0.0.1`, which has no rights on any other database. The credentials live only in the gitignored `.env`.

## Setup
```bash
cd "/var/www/html/sathi-connect /sathi_connect-web"   # quote: the parent folder name ends with a space
composer install
cp .env.example .env && php artisan key:generate        # new environment only; never regenerate over encrypted data
# set DB_PASSWORD in .env
php artisan migrate --seed                              # reference data + local demo fixtures
npm ci && npm run build                                  # Vite assets (includes /chat)
```

- Demo users share one password. Set `DEMO_USER_PASSWORD` in `.env` before seeding, or the seeder generates one and prints it once. No admin accounts are seeded (Phase 2 adds a protected CLI).
- Reset the dev database: `php artisan migrate:fresh --seed`. Use it **only** on `sathiconnect`; the app user cannot reach other databases anyway.
- Tests: `php artisan test` (uses `sathiconnect_testing`; refuses any other DB).
- Code style: `vendor/bin/pint`.

## Messaging workers (Phase 6)
The API persists messages and queues database notifications after commit. The Laravel broadcaster connects to Reverb at `127.0.0.1:8080`; the browser reaches it through Apache's same-origin WebSocket proxy at `ws://sathiconnect.local:80/app/`. Keep `VITE_REVERB_*` values aligned with the portal host and rebuild Vite assets after changing them. Generate app credentials with `php artisan reverb:install` if the environment does not have them. Run these in separate terminals:

```bash
php artisan reverb:start
php artisan queue:work
```

Open `/chat` on the user portal after signing in and completing verification/adult confirmation. The page subscribes through `/api/v1/user/broadcasting/auth` using its same-origin session and CSRF token. Events carry IDs only; the page fetches message content from the conversation messages endpoint. If Reverb is unavailable, it falls back to HTTP polling and refreshes history/unread counts on reconnect; it does not bypass authorization.

## Hosts and virtual hosts
See `virtual-hosts.md`.
