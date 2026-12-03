# Real-time messaging and Reverb

Phase 6 uses same-origin session auth for channel authorization and an ID-only event on each recipient's private user channel. Message bodies are fetched from `/api/v1/user/conversations/{id}/messages` after the server rechecks current membership and block state.

## Local Apache and Reverb

The prepared user-portal vhost proxies browser WebSocket upgrade requests (only) from `/app/` to Reverb on `127.0.0.1:8080`. Laravel's broadcaster also targets that loopback listener directly, so the Reverb port is not exposed publicly. The local example environment separates these values:

```dotenv
BROADCAST_CONNECTION=reverb
REVERB_HOST=127.0.0.1
REVERB_PORT=8080
REVERB_SCHEME=http
REVERB_SERVER_HOST=127.0.0.1
REVERB_SERVER_PORT=8080
REVERB_ALLOWED_ORIGINS=sathiconnect.local
VITE_REVERB_HOST=sathiconnect.local
VITE_REVERB_PORT=80
VITE_REVERB_SCHEME=http
```

Set the Reverb app ID, key and secret in `.env`; use `php artisan reverb:install` to generate local credentials when needed. Rebuild the Vite bundle after changing any `VITE_REVERB_*` value. The workspace vhost config is in `deploy/apache/sathiconnect.local.conf`; this host has the older vhost installed, so run the safe upgrade script with sudo before the proxy path is active.

Run the long-lived processes in separate terminals:

```bash
php artisan reverb:start --host=127.0.0.1 --port=8080
php artisan queue:work --sleep=1 --tries=3 --timeout=90
```

## Production WSS reverse proxy

Terminate TLS on the public portal vhost and keep Reverb bound to loopback. Enable Apache `ssl`, `proxy`, `proxy_http`, and `proxy_wstunnel`. Add these directives inside the existing `portal.example.com:443` virtual host, preserving its certificate, PHP-FPM, and document-root settings:

```apache
ProxyPreserveHost On
RewriteEngine On
RewriteCond %{HTTP:Upgrade} =websocket [NC]
RewriteRule "^/app/(.*)$" "ws://127.0.0.1:8080/app/$1" [P,L]
```

Only WebSocket upgrades are proxied. Reverb's Pusher path `/app/{key}` shares the `/app/` prefix with the user portal pages (`/app/dashboard`, …); a plain `ProxyPass "/app/"` would send every portal page to Reverb (503). This also needs `rewrite`.

The browser negotiates WSS with the TLS vhost; Apache forwards the upgraded connection to Reverb over loopback. PHP broadcasts directly to the same local Reverb listener, so `/apps/` does not need a public proxy. Do not expose port 8080 outside the application host.

Production environment values use the internal Reverb address for PHP and the public TLS origin for the browser bundle:

```dotenv
BROADCAST_CONNECTION=reverb
REVERB_HOST=127.0.0.1
REVERB_PORT=8080
REVERB_SCHEME=http
REVERB_SERVER_HOST=127.0.0.1
REVERB_SERVER_PORT=8080
REVERB_ALLOWED_ORIGINS=portal.example.com
VITE_REVERB_HOST=portal.example.com
VITE_REVERB_PORT=443
VITE_REVERB_SCHEME=https
```

Set the real app credentials from the secret manager. Build assets after setting Vite variables. Run both `queue:work` and `reverb:start` under Supervisor or systemd with automatic restart and log capture; restart them after deploys. Keep TLS certificate renewal, Apache validation/reload, and worker restart in the production deployment procedure.

## Phase 6 browser acceptance

- Open `/chat` in two verified, adult-confirmed user sessions with an accepted direct connection or active activity membership.
- Confirm each message appears without reload; stop one browser's network briefly, restore it, and confirm history catches up without duplicates.
- Stop Reverb and confirm the client shows polling status and still receives authorized messages through HTTP refresh.
- Remove a group member or block the direct peer and confirm history/send authorization changes immediately; a stale socket must not deliver message bodies.
- Verify a user and admin with the same numeric ID cannot share channel authorization. Broadcast auth is installed only under the user portal middleware/guard.
