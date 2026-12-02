# Virtual Hosts

## Existing configuration (inspected, unchanged)
Apache 2.4.58 serves PHP through **PHP-FPM** (`conf-enabled/php8.4-fpm.conf`, `proxy_fcgi`). Sockets for 8.2, 8.3 and 8.4 exist. Enabled modules include `rewrite`, `proxy`, `proxy_http`, `proxy_wstunnel` (needed for Reverb later). `headers` and `ssl` are **not** enabled. Existing sites (consultancy, lionsclub, realestate, …) use `*.local`/`*.test` names in `/etc/hosts`, and nsswitch resolves `files` before mDNS, so `.local` is safe here.

Baseline before any SathiConnect change: `http://consultancy.local/` → 200. `http://portal.consultancy.local/` → 404, which is **pre-existing**: its `dist` build serves a 404 at `/`.

## Prepared configuration (not yet installed — needs sudo)
- `deploy/apache/sathiconnect.local.conf` defines three vhosts: `sathiconnect.local` (redirect), `portal.sathiconnect.local`, `admin.sathiconnect.local`.
  - DocumentRoot is Laravel `public/`, with `-Indexes` and dotfiles denied.
  - PHP is pinned to the 8.4-FPM socket.
  - Each host has its own error and access log.
- `deploy/apache/install-local-vhosts.sh` (run it yourself, it prompts for sudo):
  1. Refuses to overwrite a *different* existing file.
  2. Adds one `/etc/hosts` line.
  3. Enables **only** `sathiconnect.local.conf`, then runs `apache2ctl configtest` **before** reloading.
  4. Gives `www-data` group write access to `storage/` and `bootstrap/cache` (no `chmod 777`).
  5. Curls `/up` on both new hosts and re-checks the existing consultancy hosts.

**Path caveat:** the project folder `/var/www/html/sathi-connect /` ends with a **space**. The configs quote it correctly, but it is fragile in scripts, Vite and cron. Renaming it to `/var/www/html/sathi-connect` is recommended (update the `Define` line afterwards).

## Phase 2 additions
The admin SPA build will be served on `admin.sathiconnect.local` alongside Laravel's `/api/v1/admin` and admin email-link routes, keeping same-origin session auth. Phase 2 also adds Reverb WebSocket proxying (`proxy_wstunnel`), distinct session cookie names per host, and local HTTPS (requires enabling `ssl`; optional, document with `mkcert`).
