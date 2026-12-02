# Authentication (Phase 2 — backend implemented)

## Identities, guards, brokers
| Portal | Host | Model / table | Guard | Broker / reset table | Session cookie |
|---|---|---|---|---|---|
| user | `portal.sathiconnect.local` | `App\Models\User\User` / `users` | `web` | `users` / `password_reset_tokens` (60 min) | `sathiconnect_session` |
| admin | `admin.sathiconnect.local` | `App\Models\AdminUser\AdminUser` / `admin_users` | `admin` | `admins` / `admin_password_reset_tokens` (30 min) | `sathiconnect_admin_session` |

- `portal:{user|admin}` binds each route group to one portal **and its hostname**; the other host returns 404.
- Cookies are host-only, HttpOnly, SameSite=Lax (Secure in production via `SESSION_SECURE_COOKIE`).
- Remember-me is disabled in both portals.

## Login state machine
```
POST auth/login ─► credentials wrong / inactive / deleted / (admin) unverified ─► 422 AUTH_FAILED (generic)
        │
        ├─ MFA enabled ───────────────► pending{challenge} ─► POST auth/mfa/challenge (TOTP | recovery code)
        ├─ admin without MFA ─────────► pending{enroll}    ─► POST auth/mfa/enroll → POST auth/mfa/confirm
        └─ user without MFA ──────────► full login ─► next_action: authenticated | verify_email
```

**Pending state**
- It is **not** a guard login. It is a server-side session entry holding portal, identity ID, `auth_version`, stage, a 5-minute expiry and an attempt count (maximum 5).
- It is re-validated on every use: the account must be active and the `auth_version` unchanged.
- It is cleared on success, on cancel, or when the limit or expiry is reached.

**Full login**
- Regenerates the session ID and pins `auth_version` in the session.
- Records `last_login_at`, which is never written on password-only success.
- Writes the `{portal}.login` audit event.

**Every protected request (`portal.auth`) re-checks, from the current database state:**
- the identity class and that it is active and not soft-deleted;
- the session `auth_version` against the database value;
- admin MFA enabled;
- the idle timeout (admin 20 min, user 120 min) and the admin absolute lifetime (8 h).

`last_seen_at` is written at most every 5 minutes.

## MFA
- TOTP comes from `pragmarx/google2fa`, with ±1 time step allowed for clock skew. The consultancy's hand-written Authenticator was rejected (see the reuse register).
- The QR code is rendered **locally** as an SVG data URI by `bacon/bacon-qr-code`. Enrollment responses are `no-store`, and the candidate secret is held encrypted in the session until confirmed.
- **Replay protection:** the accepted time step is stored in `last_mfa_counter`, and verification happens under a row lock (`SELECT … FOR UPDATE`). The library returns `true` instead of the step when no previous counter exists, so the code always passes `last_mfa_counter ?? 0`.
- **Recovery codes:** 8 codes, shown once, stored as HMAC-SHA256 (keyed with `APP_KEY`) inside the encrypted column. Each is consumed atomically under the row lock.
- **Admins:** MFA is mandatory, there is no self-disable route, and re-enrollment is refused. Resetting another admin's MFA is a Phase 7 super-admin endpoint.
- **Users:** MFA is optional. Enrolling requires a recent password confirmation. Disabling or regenerating recovery codes requires a recent password **and** a recent MFA confirmation.

## Step-up ("recent") confirmation — 15 minutes
- `POST auth/confirm-password` and `POST auth/confirm-mfa` set per-portal markers in the session.
- Changing password or email requires the password in the request body plus recent MFA if the account has MFA (always true for admins).

## Passwords
- **Policy:** at least 12 characters, passphrases allowed, at most **72 bytes** (the bcrypt limit is enforced explicitly), and confirmation required. The HaveIBeenPwned check is off because it calls an external service; enabling it needs supervisor approval.
- **Forgot password:** the response is always neutral. Only active accounts get a link. Throttled at 3 per 15 minutes per email and 15 per 15 minutes per IP.
- **Reset:**
  - uses the correct broker only; a token from one portal is rejected on the other;
  - tokens are one-time and expire;
  - all sessions are revoked;
  - MFA is **not** disabled;
  - a security alert email is sent.
- **Change password:** current password plus recent MFA where enabled. It revokes all *other* sessions (`auth_version`++, remember token rotated) and renews the current session on a fresh ID.

## Email verification
- **Link:** an expiring (60 min) signed link over the **relative** path, on the portal's configured origin. It is never built from the request `Host` header.
- **Who it verifies:** only the identity signed in on the same portal. Another account's link, or a tampered signature, does nothing.
- **Changing email:** requires the password and recent MFA where enabled. It clears `email_verified_at`, revokes other sessions, sends a link to the new address and an alert to the old one.
- **Meaning:** verification proves mailbox control only, never identity.

## Administrator provisioning
`php artisan sathi:admin:bootstrap you@domain --first-name= --last-name= --username=`
- Creates the **first** super-admin only; it refuses when an active super-admin exists.
- No password is set or shown: the account gets an unusable random password and an **invitation** (admin-broker reset link). Outside production the link is also printed to the console.
- Setting a password through that link marks the email verified (trusted mailbox proof).
- The first sign-in forces MFA enrollment.
- Further staff are provisioned via the Phase 7 admin API.

## Request forgery (CSRF) — Laravel 13
Laravel 13 replaced `ValidateCsrfToken` with `PreventRequestForgery`. A state-changing request passes if the CSRF token matches (`X-XSRF-TOKEN` header from the `XSRF-TOKEN` cookie) **or** the browser sends `Sec-Fetch-Site: same-origin`. **`allowSameSite` stays off**: the portal and admin hosts are the same *site* but different *origins*, so one portal cannot forge requests to the other. This is tested.

## Rate limits (initial, configurable in `config/sathi.php`)
| Limiter | Limit |
|---|---|
| login | 5/min per portal + email + IP; 20/min per IP |
| mfa | 5/min per session + IP; plus 5 attempts per pending challenge |
| register | 10/hour per IP |
| password-reset | 3/15 min per portal + email; 15/15 min per IP |
| verification | 3/15 min per identity |
| sensitive | 10/min per session |
