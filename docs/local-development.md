# Local Development

## Prerequisites (verified on this machine)
PHP 8.4.28 CLI + PHP 8.4-FPM, Composer 2.9.2, MySQL 8.0.46, Apache 2.4.58, Node 24.18 (pnpm for frontend work from Phase 2).

## Databases
`sathiconnect` (development) and `sathiconnect_testing` (PHPUnit). Both are owned by the dedicated user `sathiconnect`@`127.0.0.1`, which has no rights on any other database. The credentials live only in the gitignored `.env`.

## Setup
```bash
cd "/var/www/html/sathi-connect /sathi_connect-web"   # quote: the parent folder name ends with a space
composer install
cp .env.example .env && php artisan key:generate        # new environment only; never regenerate over encrypted data
# set DB_PASSWORD in .env
php artisan migrate --seed                              # reference data + local demo fixtures
```

- Demo users share one password. Set `DEMO_USER_PASSWORD` in `.env` before seeding, or the seeder generates one and prints it once. No admin accounts are seeded (Phase 2 adds a protected CLI).
- Reset the dev database: `php artisan migrate:fresh --seed`. Use it **only** on `sathiconnect`; the app user cannot reach other databases anyway.
- Tests: `php artisan test` (uses `sathiconnect_testing`; refuses any other DB).
- Code style: `vendor/bin/pint`.

## Hosts and virtual hosts
See `virtual-hosts.md`.
