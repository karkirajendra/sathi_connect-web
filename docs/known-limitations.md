# Known Limitations

- **Location coordinates are approximate** public-landmark positions in the Kathmandu Valley. They are adequate for Haversine radius matching, but not survey-grade and not road distances.
- **Cross-row invariants are service-level, not database-level:** capacity, pickup-before-dropoff order, contiguous stop positions, availability non-overlap, and expense shares summing to the total. The DB provides backstops (composite FKs, uniques) but these rules depend on Phase 3–7 services with row locks.
- Demo users have no MFA and share one local password. They are fixtures for correctness only and say nothing about real demand, compatibility or safety (blueprint §1.3).
- The optional expense tables (1F) exist but no feature uses them yet. If Phase 7B is cut, remove the migration, models and docs, and do not count algorithm A6.
- The vhosts are prepared but not installed (needs sudo). Until then, run the app with `php artisan serve` if needed.
- No RBAC permission cache yet (consultancy had one); permission checks query the DB once per request per admin.
- **Recovery-code hashes are keyed with `APP_KEY`**, and MFA secrets are encrypted with it. Rotating the key without a migration procedure invalidates both. Never run `key:generate` on an existing environment.
- **Emails are queued** (`ShouldQueue`, after commit). Locally, run `php artisan queue:work`. `MAIL_MAILER=log` writes messages to `storage/logs` until SMTP is configured.
- **The rate-limit cache uses the default cache store** (`database` locally). With multiple app servers, use a shared store (Redis) so limits are global.
- **Folder name with a trailing space:** Apache + PHP-FPM cannot serve paths containing a space, because the path is URL-encoded and FPM reports "Primary script unknown". Local Apache therefore serves via the symlink `/var/www/html/sathiconnect`. Renaming the folder would remove the workaround.
- **Place search depends on an outside geocoder** (public OpenStreetMap Nominatim by default: at most 1 request per second for the whole site, best effort). When it is busy or down, map search still finds meeting points but not towns or landmarks. Heavy use needs a self-hosted Nominatim or a paid provider (`GEOCODER_URL`).
- **The map view on Explore shows the current page of results only** (12 activities), not every match.
- **Nepali covers the interface shell only:** navigation, layouts, settings tabs and shared controls. Page bodies are still English; anything without a Nepali entry falls back to English (`resources/js/i18n/ne.ts`).
- **Staff-set passwords are emailed in plain text** (that is the point of the feature). With `MAIL_MAILER=log` the email, including the temporary password, is written to `storage/logs`; clear local logs and configure SMTP before real use. The member is forced to change it at next sign-in.
- **The weekly email needs a working mailer and queue worker.** With `MAIL_MAILER=log` it is written to the log. Unsubscribe links are valid for 30 days; after that, members turn it off in settings.
