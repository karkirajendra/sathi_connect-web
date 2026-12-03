# Virtual Hosts

## Existing configuration (inspected, unchanged)
Apache 2.4.58 serves PHP through **PHP-FPM** (`conf-enabled/php8.4-fpm.conf`, `proxy_fcgi`). Sockets for 8.2, 8.3 and 8.4 exist. Enabled modules include `rewrite`, `proxy`, `proxy_http`, `proxy_wstunnel` (needed for Reverb later). `headers` and `ssl` are **not** enabled. Existing sites (consultancy, lionsclub, realestate, …) use `*.local`/`*.test` names in `/etc/hosts`, and nsswitch resolves `files` before mDNS, so `.local` is safe here.

Baseline before any SathiConnect change: `http://consultancy.local/` → 200. `http://portal.consultancy.local/` → 404, which is **pre-existing**: its `dist` build serves a 404 at `/`.

## Prepared configuration and installed predecessor
- `deploy/apache/sathiconnect.local.conf` defines three vhosts: `sathiconnect.local` (Laravel web + user portal + Reverb proxy), `portal.sathiconnect.local` (admin portal), `admin.sathiconnect.local` (redirect to the admin portal).
  - DocumentRoot is Laravel `public/`, with `-Indexes` and dotfiles denied.
  - PHP is pinned to the 8.4-FPM socket.
  - Each host has its own error and access log.
  - Portal `/app/` WebSocket upgrades proxy to the loopback Reverb listener.
- This host already has the older SathiConnect vhost installed. `install-local-vhosts.sh` recognizes that exact pre-Reverb version and can safely upgrade it; it still refuses to replace any other customized config. The proxy is not active until the installer is run with sudo and its Apache config test/reload succeeds.
- `deploy/apache/install-local-vhosts.sh` (run it yourself, it prompts for sudo):
  1. Refuses to overwrite a *different* existing file; the known pre-Reverb SathiConnect config is the only accepted upgrade.
  2. Adds one `/etc/hosts` line.
  3. Enables **only** `sathiconnect.local.conf`, then runs `apache2ctl configtest` **before** reloading.
  4. Gives `www-data` group write access to `storage/` and `bootstrap/cache` (no `chmod 777`).
  5. Curls `/up` on both new hosts and re-checks the existing consultancy hosts.

**Path caveat:** the project folder `/var/www/html/sathi-connect /` ends with a **space**. The configs quote it correctly, but it is fragile in scripts, Vite and cron. Renaming it to `/var/www/html/sathi-connect` is recommended (update the `Define` line afterwards).

## Phase 2 and Phase 6 additions
- The admin SPA build will be served on `portal.sathiconnect.local` alongside Laravel's `/api/v1/admin` and admin email-link routes, keeping same-origin session auth.
- The portal vhost proxies `/app/` WebSocket upgrades to Reverb on loopback port 8080. Laravel publishes broadcast events directly to that local listener; Reverb is not exposed as a separate public port.
- The checked-in local vhost config uses `ws://` because local Apache currently has no SSL module enabled. For production, terminate TLS at the portal vhost and proxy WSS to the same loopback Reverb listener; see `realtime.md`.
- Local HTTPS requires enabling Apache `ssl`; it is not required for this HTTP-only workstation smoke setup.

## Installed and verified (2026-12-02)
**Root cause of the first 404s:** the project folder `/var/www/html/sathi-connect ` ends with a **space**. `mod_proxy_fcgi` URL-encodes the space in `SCRIPT_FILENAME` (`sathi-connect%20/…`), so PHP-FPM cannot find `index.php` and the vhost error log shows `AH01071: Got error 'Primary script unknown'`. This was confirmed by talking to the FPM socket directly: the literal path returns 200, the `%20` path returns 404.

**Fix:** a space-free symlink, with the vhost pointed at it. The real folder is unchanged.
```bash
ln -s "/var/www/html/sathi-connect /sathi_connect-web" /var/www/html/sathiconnect
# deploy/apache/sathiconnect.local.conf: Define SATHI_PUBLIC "/var/www/html/sathiconnect/public"
```

**Verified through Apache:**
- `portal` and `admin` `/up` → 200;
- public API 200 on the portal host; user API on the admin host and admin API on the portal host → 404;
- `/.env` → 403, `../.env` → 400;
- security headers present; host-only cookies `sathiconnect_session` / `sathiconnect_admin_session`;
- WebSocket upgrades on `/app/` proxied to Reverb (fail until `php artisan reverb:start` is running); ordinary `/app/*` page requests reach Laravel;
- `consultancy.local` still 200.

Renaming the folder to drop the trailing space would remove this class of problem entirely (owner's decision).
