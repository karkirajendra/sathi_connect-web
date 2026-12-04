# Development Progress

## Phase 0 — Environment and architecture audit · ✅ complete (2026-12-02)

**Completed**
- Read the full blueprint. Inspected consultancy-web (`/var/www/html/consultancy-web`: Laravel 12, Inertia 2, Vue 3.5, Vuetify 3, Tailwind 4, Reverb, Spatie Activitylog, custom RBAC, PHPUnit on SQLite) and consultancy-admin (`/var/www/html/Frontend/consultancy-admin`: Vue SPA, Vuetify 4, Pinia, axios + Bearer).
- Inspected the Apache vhosts (PHP-FPM, `.local` hosts convention) and recorded a baseline for the existing sites.
- Created the Laravel 13.45 project in `sathi_connect-web` (PHP ^8.4 per owner directive), with its own `.env`, APP_KEY and storage.
- Created dedicated MySQL databases `sathiconnect` and `sathiconnect_testing` and a least-privilege user. The consultancy credentials were used once, only to provision these, at the owner's instruction.
- Prepared the vhost config and a safe install script (`deploy/apache/`). **Not installed: needs sudo** (see Remaining issues).
- Documents: `architecture.md`, `reuse-register.md`, `local-development.md`, `virtual-hosts.md`, `frontend-components.md`.

**Decisions taken with the owner:** Laravel 13 / PHP 8.4; admin portal as a separate Vue SPA repo (session auth kept same-origin); reuse of consultancy DB credentials for provisioning.

## Phase 1 — Database and models · ✅ acceptance criteria met (2026-12-02)

| Blueprint acceptance criterion | Result |
|---|---|
| Clean MySQL migration and rollback | ✅ `MigrationCycleTest` + manual `migrate` / `migrate:reset` / `migrate:fresh --seed` |
| All FKs and unique constraints tested | ✅ `SchemaConstraintTest` (24 tests) + `EnumSchemaParityTest` (18) |
| Same email in both identities without being the same principal | ✅ `test_same_email_can_exist_once_per_identity_table_as_distinct_principals`, independent ID sequences test |
| No plaintext password/secret fields | ✅ hashed + encrypted casts verified at rest; schema column test |
| ERD reviewed | ✅ `erd.md` |
| Model relationships and demo fixtures work | ✅ `SeederAndRelationshipTest`, SQL invariant audit (all zero) |

**Files created** (in `sathi_connect-web`)
- `database/migrations/`: users (rewritten skeleton), cache/jobs (framework, unchanged) + 17 SathiConnect migrations (batches 1A–1F) = 20 files
- `app/Models/**`: 32 model/trait files (User, AdminUser, Rbac, Audit, Catalog, Matching, Activity, Ride, Social, Chat, Safety, Expense, Concerns)
- `app/Enums/**`: 17 backed enums
- `app/Support/Database/SchemaConstraints.php`, `app/Support/Rbac/AdminPermissions.php`
- `database/factories/**`: 13 factories + fictional name pool
- `database/seeders/`: `RbacSeeder`, `CatalogSeeder`, `MatchingSettingSeeder`, `DemoSeeder`, `DatabaseSeeder`
- `tests/Feature/Database/*`: 5 test classes; `tests/TestCase.php` (guarded)
- `deploy/apache/*`, `docs/*`

**Files modified from the skeleton:** `composer.json` (php ^8.4), `.env.example`, `phpunit.xml` (MySQL), `config/app.php` (display timezone, admin URL), `config/auth.php` (admin guard/provider/broker), `AppServiceProvider` (morph map, strict mode), README/CLAUDE.md/AGENTS.md.

**Reused from consultancy:** R1–R6 in `reuse-register.md` (AdminUser conventions with security fixes, RBAC schema/trait, test DB guard, multi-guard config).

**Database changes:** 43 tables (excluding `migrations`). See `database-design.md`.

**API endpoints implemented:** none (not in Phase 1 scope).

**Tests executed / actual results:** `php artisan test`: **74 passed, 0 failed, 779 assertions** on MySQL 8.0.46. Details in `testing-report.md`.

**Security considerations:**
- Fixed three insecure patterns found in the consultancy AdminUser: mass-assignable credentials, a plaintext visible MFA secret, and a legacy role bypass.
- Least-privilege DB user. Guarded test DB. No seeded admin or fixed password.
- New rule S12 (UTC conversion) for later phases.

**Deviations from the blueprint:** `architecture.md` D1–D5 and `database-design.md` (Deviations).

**Remaining issues**
1. Run `deploy/apache/install-local-vhosts.sh` (sudo) to activate the vhosts; it validates the config and re-checks the consultancy sites.
2. Get written reuse permission from the consultancy code owner and supervisor, plus the admin template licence (needed before Phase 8 frontend copying).
3. Recommended: rename `/var/www/html/sathi-connect ` to remove the trailing space.
4. No initial Git commit has been made yet (awaiting owner approval).

**Requirements for Phase 2:** vhosts installed; the admin SPA scaffold decision applied (same-origin routing); audit of the consultancy MFA/Authenticator services; choice of TOTP library (e.g. the one consultancy uses, after audit).

## Phase 2 — Authentication and security · ✅ backend complete (2026-12-02) · ⏳ auth screens

**Structure adopted (owner request):** Controller (thin) → FormRequest (`prepareForValidation` normalisation + `toDto()`) → `final readonly` DTO → Service (rules, transactions, audit) → Model → API Resource (explicit allowlist). The consultancy's extra Repository/Action/Query layers were not added (blueprint §2.3: no repository abstractions over ordinary Eloquent).

**Completed:** registration (user only), login with a server-side pending-MFA state, TOTP challenge, recovery codes, mandatory admin MFA enrollment, optional user MFA (enable/disable), step-up confirmation, password change/forgot/reset per broker, email verification and change, `auth_version` revocation, idle/absolute timeouts, portal-host binding, per-host cookies, Laravel 13 request-forgery protection, admin permission middleware, audit logger with redaction, rate limiters, security headers, request IDs, uniform JSON errors, first super-admin bootstrap CLI. Details: `authentication.md`; endpoints: `api-contract.md` (34 routes).

**Files created:** `config/sathi.php`; `app/Enums/Auth/{Portal,NextAction}`; `app/Exceptions/ApiException`; `app/Support/Http/{ApiExceptionRenderer,RequestId}`; `app/Support/Auth/PasswordRules`; `app/DTOs/Auth/*` (6); `app/Http/Requests/Auth/*` (10); `app/Services/Auth/{AuthSessionService,LoginService,MfaService,MfaEnrollmentFlow,ReauthService,PasswordService,EmailVerificationService}`, `app/Services/User/UserRegistrationService`, `app/Services/AdminUser/AdminProvisioningService`, `app/Services/Audit/AuditLogger`; `app/Http/Middleware/*` (8); `app/Http/Resources/Auth/*` (5); `app/Http/Controllers/Api/V1/Auth/*` (6), `app/Http/Controllers/Web/Auth/*` (2); `app/Notifications/Auth/*` (3); `app/Console/Commands/BootstrapSuperAdmin`; `routes/{auth,user,admin}.php`; 2 Blade link pages; `tests/Concerns/InteractsWithPortals`; `tests/Feature/Auth/*` (4 classes).

**Files modified:** `bootstrap/app.php` (API route groups, middleware, error rendering), `routes/web.php`, `AppServiceProvider` (rate limiters), `User`/`AdminUser` (portal-specific notification URLs), `composer.json` (+`pragmarx/google2fa` ^9.0, `bacon/bacon-qr-code` ^3.0).

**Reuse:** consultancy multi-guard pattern (R6). The consultancy TOTP `Authenticator` was **rejected**: it leaks the secret to a third-party QR API and has no replay protection. Only the ideas from `MfaChallengeService` were adapted (reuse register).

**Tests:** `php artisan test` → **114 passed, 0 failed, 1,052 assertions** (MySQL). Plus a real-HTTP smoke test (PHP built-in server, curl cookie jar) covering per-host cookies, CSRF rejection, register → me, admin-host isolation and logout. **The smoke test found a bug the unit tests missed:** a freshly registered session was revoked on its next request because `auth_version` wasn't loaded. Fixed in `completeLogin()`, and a regression assertion was added.

**Blueprint Phase 2 acceptance:**
| Criterion | Status |
|---|---|
| Registration, verification, login, admin provisioning, mandatory admin MFA, optional user MFA, recovery, password change/reset, logout pass feature tests | ✅ |
| Cross-guard requests, same-email reset confusion, inactive users, missing MFA, forged CSRF, expired/replayed tokens, stale sessions fail safely | ✅ |

**Deviations:**
- Laravel 13 request forgery is origin-or-token, documented.
- `moderation_actions` is unchanged.
- Admin email is verified through invitation acceptance (the blueprint allows "trusted provisioning").

**Remaining / next:**
1. Auth **screens**: the user portal pages (Inertia) and the admin SPA (`sathi_connect-admin`) login/MFA/reset screens. The backend is ready for both.
2. Admin-host Apache routing for the SPA (serve `dist/`, route `/api/v1/admin` and `/admin/*` links to Laravel).
3. Queue worker needed locally for emails (`php artisan queue:work`). Mail uses the `log` driver until SMTP is configured.
4. Phase 7 admin endpoints: staff provisioning, role assignment, MFA reset for other admins, last-super-admin protection.

### Addendum — local development admin (owner request, 2026-12-02)
- `Database\Seeders\AdminUserSeeder` creates the super-admin `admin@sathiconnect.com` with the password `Forgot911!`.
- It runs from `DatabaseSeeder` **only in local/testing** and throws in production. Defaults can be overridden with `SEED_ADMIN_EMAIL` / `SEED_ADMIN_PASSWORD`.
- MFA is not pre-enrolled, so the first sign-in still forces enrollment.
- **Deviation:** blueprint §4.2 says "no default passwords in seeders". It is accepted for local development at the owner's request; production uses `sathi:admin:bootstrap`.
- The known password lives in the repository. Change it after first login if the dev database is reachable by anyone else.

## Phase 3 — API foundation and social discovery · ✅ complete (2026-12-02)

**Completed:**
- Public catalogs and platform aggregates.
- Own profile with partial update, avatar (re-encoded), interests, categories, privacy opt-in, private availability (UTC, non-overlapping, atomic) and account closure.
- Adult-confirmation gate.
- Preliminary people discovery with a strict eligibility filter and public projection.
- Connections (canonical pair, locked transitions, reciprocal ≠ consent, resubmission reuses the row, direct chat open/close with fresh access windows).
- Blocks (idempotent, end connection, close chat, never revealed, no auto-reconnect).
- Dashboard with real counts.
- In-app connection notifications (database channel, minimal payload).

**Structure:** same layering. New services:
- `Catalog\CatalogService`;
- `User\{ProfileService, AvailabilityService, AccountClosureService, DashboardService}`;
- `Social\{ConnectionService, BlockService, PeopleDiscoveryService, BlockGuard, UserLocks, UserEligibility}`;
- `Chat\DirectConversationService`.

**Concurrency:** the user rows (ascending ID) → connection → conversation lock order is implemented in `UserLocks`, used by connection, block and closure flows. A true multi-process race test is planned with the Phase 4 seat-reservation concurrency suite.

**Tests:** `php artisan test` → **131 passed / 0 failed / 1,241 assertions** (17 new Phase 3 tests). Real-HTTP smoke test: public catalogs, register, the verification gate on profile, seeded admin login → `mfa_enroll` → local QR.

**Blueprint Phase 3 acceptance:**
| Criterion | Status |
|---|---|
| Catalogs, profiles, privacy, availability, block/connection operations and preliminary people discovery work through JSON | ✅ |
| Hidden user fields never appear (email, mobile, surname, budget, availability, area unless opted in) | ✅ |
| Duplicate pairs and non-owner updates fail | ✅ |

**Deferred by design:**
- `GET recommendations/people` (Phase 5, ranked matching).
- Closure/suspension effects on hosted activities and reservations (Phase 4 services).
- Notification read APIs (Phase 6).

**Requirements for Phase 4:** activity/ride services must reuse `UserLocks`, `BlockGuard` and `UserEligibility`, and extend `AccountClosureService` to cancel future hosted activities and reservations.

## Phase 4 — Activities and ride sharing · ✅ complete (2026-12-02)

**Completed:**
- Local/trip activities: draft, partial update with material-field locking, itinerary, publish, cancel, complete.
- Discovery and "mine".
- Join requests: request, accept, reject, cancel, resubmit.
- Leave and remove (with a reason).
- Planned rides as one atomic aggregate (activity + ride + ordered stops, bounds and capacity derived from the route, free only).
- Ride search with A4 ordered route matching.
- Seat requests with route-order and pickup-window validation.
- Host reservation lists and "my reservations".
- Group chat membership synced on publish, accept, leave, remove and cancel.
- In-app notifications.
- Account closure now cancels hosted future activities and withdraws memberships, seats and pending requests.

**Concurrency design (blueprint §16.2):**
- `ActivityLocks` enforces users (ascending) → activity → ride; then request/reservation/member rows; then the conversation.
- Every capacity-affecting path takes the same activity lock and re-checks state under it.
- `App\Support\Database\Tx` retries deadlocks up to 3 times.

**Tests:** `php artisan test` → **168 passed / 0 failed** (158 feature/integration + 10 new A4 unit tests).
- `ActivityWorkflowTest` (16) and `RideSharingTest` (8).
- **`SeatConcurrencyTest` (3), with real multi-process MySQL races:** two passengers racing for the final seat (exactly one wins, the other gets `ACTIVITY_FULL`, 1 confirmed seat); a double accept of the same request (no duplicate member or seat); a local activity's last spot. Timing evidence shows the accepts were serialized by the row lock.
- **Negative control:** with the locks removed, the same test fails.

**Blueprint Phase 4 acceptance:**
| Criterion | Status |
|---|---|
| Host can create/publish trip or ride; an eligible person requests; host accepts; membership/reservation/chat records agree | ✅ |
| Two requests for one remaining seat cannot both succeed in concurrent MySQL tests | ✅ (multi-process; negative control fails as expected) |
| Cancellation and leaving release capacity | ✅ |
| Reverse routes, full groups, forged IDs and stale requests fail correctly | ✅ |

**Bugs found by the tests and fixed:**
- In Laravel 13, `profile()->value('experience_level')` returns the already-cast enum; it was handled as a string.
- Two test bugs: a PHP array-union order in the search helper, and status-code expectations.

**Decisions / deviations:**
- Route edits are allowed only while a ride has **no** reservation rows. Confirmed pickup/dropoff rows are never altered in place, and rejected/cancelled rows still reference stops. Otherwise: cancel and repost.
- A removed member cannot re-request the same activity.
- The `testing`-only delay hook `sathi.testing.accept_delay_ms` in `MembershipService::accept` is inert unless `APP_ENV=testing`.

**Requirements for Phase 5:** reuse `RouteMatcher` (done), `UserEligibility` and `BlockGuard`. Recommendation endpoints: `recommendations/people`, `recommendations/activities`, `recommendations/rides`.

## Phase 5 — Matching algorithms · ✅ complete (2026-12-02)

**Completed:**
- A1–A3 and A5 as pure services (A4 from Phase 4).
- `MatchingConfigService`: immutable versions, validation, locked activation.
- `RecommendationService` with strict eligibility, neutral unknowns, coverage, privacy-safe explanations, deterministic ranking and a bounded pool with a truncation flag.
- 3 recommendation endpoints.
- `sathi:matching:evaluate` baseline/runtime command.

**Tests:** **203 passed / 0 failed** (35 algorithm unit tests + 9 recommendation integration tests + 1 scale test, plus all earlier suites).

**Bugs found by tests and fixed:** `MatchingSetting` was missing from the enforced morph map, so audit-logging an activation failed (the strict morph map caught it). Explanation lists now sort names alphabetically.

**Blueprint Phase 5 acceptance:**
| Criterion | Status |
|---|---|
| Unit tests: identical/disjoint/empty interests, known distance fixtures, time boundaries, invalid/reverse routes, score normalisation, stable ties | ✅ |
| Integration: eligibility filters, blocks, full rides, unknown values, config activation | ✅ |
| Compare ranked results to a baseline filter | ✅ fixture test + measured agreement on demo data (`algorithm-evaluation.md`) |
| Document formulas vs heuristics vs algorithms | ✅ |

**Open item for the supervisor:** the algorithm count. A1–A5 are implemented (five methods); A6 only if Phase 7B is built (blueprint §32).

## Phase 6 — Real-time communication · 🔄 backend in progress

**Already implemented in the project:**
- User-only private broadcast authorization at `/api/v1/user/broadcasting/auth`, with session/CSRF, portal, active-session, verified-email checks and a strict `User` identity channel callback.
- Conversation list/detail, authorized history with per-conversation cursors and reconnect catch-up, idempotent message send, monotonic read pointer, and own-message tombstones.
- Per-user event fan-out with IDs only; history rechecks membership, join time, blocks and current account/connection state on every request.
- Own notification list/read/read-all APIs and after-commit notification broadcasting.
- `tests/Feature/Chat/MessagingTest.php` covers message access, retries, channel isolation, recipient filtering and notification events (existing suite; not rerun during this continuation).

**Completed in this continuation:**
- Idempotent message retries now recheck current writable access before returning the stored message. This prevents a revoked/removed sender from using a retry as a stale message read.
- New messages now create minimal, queued, after-commit in-app notifications for current unblocked recipients. Notification payload contains only conversation/message IDs; message content remains behind the chat history authorization checks.
- Replaced the temporary Blade/vanilla client with Vue 3 + TypeScript + Inertia 3, Tailwind 4, and Remix Icon Vue components. Chat API calls, realtime subscriptions, and page state live in typed services and a composable.
- Added the protected Inertia `/chat` page with conversation list, history, read receipts, sending/deleting messages, private Echo subscriptions, reconnect catch-up, and HTTP polling fallback. The client sends same-origin CSRF-protected requests.
- Added the user notification center with unread counts, mark-read/read-all, periodic refresh fallback, and deep links from message notifications to their conversation.
- Added the Laravel Inertia adapter and locked frontend dependencies. Removed the build-time remote Bunny font fetch so production asset builds work offline with the existing system font fallback.
- `npm run typecheck`, `npm run build`, PHP syntax checks, and the protected route listing succeed. No feature tests were run during this continuation.

**Still needed before Phase 6 acceptance:**
1. Exercise two authenticated browser sessions against Reverb, including reconnect catch-up and polling fallback.
2. Install/enable the prepared local Apache proxy vhost and exercise Reverb plus the database queue worker.
3. Run the Chat feature suite and full MySQL suite after these changes.

**Reverb configuration:** local loopback/WebSocket proxy and production WSS settings are documented in `realtime.md`. The installer safely handles the exact older vhost currently installed. Applying it remains pending because this session cannot provide the interactive sudo password required for the Apache reload.

**Acceptance evidence added (backend + real sockets, 2026-12-02):**
- **Full MySQL suite after all of the above changes: 215 passed / 0 failed / 1,883 assertions** (`php artisan test`), including `MessagingTest` (12 tests, 117 assertions).
- `MessagingTest` found and fixed two real defects:
  - In Laravel 13, `activity()->value('status')` returns the cast enum, so every group chat looked read-only.
  - `NotificationResource` had its own `data` key, so Laravel skipped the `{"data": …}` envelope on single-notification responses. The field is now `payload`.
- **Real Reverb end-to-end run** (Reverb 1.14 server, app over HTTP, Node 24 WebSocket client using the Pusher protocol, real session login and `/api/v1/user/broadcasting/auth`), with the production origin setting:
  - own channel auth 200, other user's channel 403;
  - live `message.created` received ≈ 160 ms after the HTTP send, without reload;
  - socket payload is IDs only (`type, conversation_id, message_id`), with no body text; the body was then fetched over HTTP with the matching ID;
  - **network interruption:** the client disconnected, two messages were sent while offline, then it reconnected, re-authorized and caught up on exactly those two with `after_id`;
  - retry with the same `client_message_id` → 200 and **one** live event only;
  - the `notification.created` signal from `NewMessageNotification` arrives on the same private channel with IDs only.
- **WebSocket origin enforcement** (`allowed_origins` = portal host), checked by reading the first frame, because Reverb always completes the HTTP 101 upgrade:
  - `http://portal.sathiconnect.local` → `pusher:connection_established`;
  - `http://evil.example` → `pusher:error` 4009;
  - no Origin header → 4009.

**Remaining for Phase 6 acceptance:**
1. Two *browser* sessions through the new Vue `/chat` page. The API-level run above covers the same server path, but not the Vue client.
2. Production WSS behind the Apache proxy (needs the sudo vhost install).

## Phase 7A — Safety, administration, reviews and moderation · ✅ backend complete (2026-12-02)

**User safety (`/api/v1/user`):**
- `POST reports`: exactly one target, checked by both the request and a DB CHECK. The target must be visible to the reporter: messages only by people who actually **received** them (not the sender, not outsiders), others' drafts are 404, no self-reports. Rate limit 5/hour.
- `GET reports` and `GET reports/{id}`: own cases only, with the safe projection (status and outcome; no assignee or staff notes).
- `POST activities/{id}/reviews`: completed activities only, both people active participants, one per pair, 1–5.
- `GET people/{id}/reviews`: visible reviews, and only when that profile is visible to the viewer.

**Admin API (`/api/v1/admin`, admin host, mandatory MFA, per-route permission), 60 routes:**
- dashboard (permission-scoped) and analytics (real aggregates);
- own profile/avatar;
- users list/detail/suspend/restore;
- activities and rides list/detail/cancel;
- report cases: list/detail/assign/start-review/**audited evidence**/resolve/dismiss;
- reviews hide/restore and moderation-action history;
- catalogs (categories/interests/locations) list/create/edit/archive/restore, with **no DELETE**;
- matching versions list/detail/create/activate;
- staff list/provision (invitation only)/edit/suspend/restore/reset-MFA/roles;
- roles list/create/edit/archive/restore, permission catalog;
- audit log (filterable, redacted, typed actors);
- own admin notifications.

**Guarantees, each covered by tests:**
- Suspension and activity cancellation use the **same domain services** as users (sessions revoked, future hosting cancelled, seats/memberships withdrawn, participants notified). Restoration resurrects nothing.
- Every moderation action is an append-only `moderation_actions` row plus an `audit_logs` entry naming the admin. Report evidence is minimal (the reported message ±5 messages of context) and **every read is audited**. There is no general chat browsing, impersonation or user-password reset.
- **Report scoping:** super-admins and admin managers see all cases. Moderators see unassigned cases and their own, and can assign only to themselves.
- **No privilege escalation:** nobody grants a role or permission they don't hold, nobody changes their own roles, and only a super-admin grants super-admin or resets another admin's MFA.
- **Last active super-admin** can be neither suspended nor demoted; checked under a lock on all super-admin rows.
- Role, permission, MFA and suspension changes revoke the affected admins' sessions (`auth_version`). Sensitive staff operations need a **recent MFA** step-up.
- The built-in `super_admin` role cannot be renamed, re-permissioned or archived.
- A category's kind is locked once used. A location used by upcoming activities or rides cannot be moved. Archived catalog rows disappear from public catalogs.

**Tests:** **233 passed / 0 failed / 2,128 assertions** (`SafetyAndModerationTest` 8, `AccessAdministrationTest` 10, plus all earlier suites).

**Fixed during the phase:**
- An empty `thresholds` object arrived as `null` and caused a 500; it now defaults to `[]`.
- A test-helper seeding-order bug (the RBAC catalog is now always seeded).
- The shared avatar pipeline was extracted to `App\Support\Media\AvatarProcessor`, used by user and staff avatars.

**Blueprint Phase 7A acceptance:**
| Criterion | Status |
|---|---|
| Reporter submits a case, moderator sees permitted details, authorized admin suspends or cancels, affected users lose access and get safe notifications, audit identifies the correct admin | ✅ |
| Unauthorized report/evidence/role actions and last-super-admin removal fail | ✅ |

**Deviations:**
- `GET /admin/users` search includes email (support need, `users.view` only).
- Moderator case visibility = unassigned + own (blueprint: "assigned/authorized cases").

## Phase 7B — Optional expense sharing · ✅ backend complete (2026-12-02)

**Completed:**
- A6 `App\Services\Expense\DebtSettlement`:
  - greedy largest-debtor/largest-creditor using max-heaps, O(n log n);
  - deterministic id tie-break and integer paisa only;
  - at most n − 1 transfers (a valid settlement, **not** claimed to be minimal);
  - equal split with the remainder given one paisa at a time in ascending id.
- `ExpenseService` + 8 endpoints:
  - ledger, record (custom or equal shares, explicit consent), void (creator only), A6 suggestions;
  - settlements propose / confirm (receiver only) / cancel (pending only).
- **Scope (MVP):** retained members of published or completed **trip** groups only.
- **Ledger rules:** it freezes once any settlement is proposed or confirmed. Proposals cannot exceed outstanding debt or credit, *including* pending proposals. Confirmation re-validates under the activity lock. Confirmed records are never reversed.

**Tests:** **243 passed / 0 failed / 2,205 assertions**.
- `DebtSettlementTest` (6 unit): the blueprint example (Hari and Gita each pay Ram 500 NPR), all balances cleared, ≤ n − 1 transfers, deterministic ties, unbalanced input rejected, remainder distribution.
- `ExpenseSharingTest` (4): balances sum to 0, suggestions, over-settlement incl. pending, freezing, receiver-only confirmation, no double confirmation or reversal, exact shares, members only, 1001/3 rounding, trip-only, creator-only void.

**Blueprint Phase 7B acceptance:**
| Criterion | Status |
|---|---|
| Balance sums zero, shares match the exact expense total | ✅ |
| No unauthorized participant expenses | ✅ |
| No duplicate or over-confirmed transfers | ✅ sequential double confirmation → 409; serialized by the same activity-row lock proven multi-process in `SeatConcurrencyTest`. No separate multi-process settlement race was run. |
| No actual money movement | ✅ records and suggestions only |

The project can now present **six** computational methods (A1–A6); confirm the counting with the supervisor (blueprint §32).

## Phase 9 — Testing and deployment · 🔄 backend done, release items pending

**Done (2026-12-02):**
- **Full MySQL suite: 245 passed / 0 failed / 2,214 assertions.**
- Maintenance scheduler: reset-token purge for both brokers, stale-request cleanup, failed-job pruning.
- CI workflow (`.github/workflows/ci.yml`). All of its gates pass locally: Pint clean, `composer audit` and `npm audit` clean, `vue-tsc` exit 0.
- Production runbook in `deployment.md`: env table, first install, systemd units for queue and Reverb, cron, deploy steps, backups/key custody, post-deploy checks.
- Algorithm evaluation with measured numbers (`algorithm-evaluation.md`).

**Remaining before the final demo:**
1. Phase 8 UI completion and browser end-to-end checks (frontend workstream: `/chat`, notifications, remaining portal and admin screens).
2. Apache vhost and WSS proxy install (needs sudo).
3. A real-user pilot for relevance judgments (precision@5 / nDCG), if the supervisor wants effectiveness claims.
4. Supervisor decisions: algorithm count (six now implemented) and message/audit retention periods.
5. First CI run on GitHub after the next push.

## Phase 8 — Admin portal · ✅ first complete version (2026-12-02)

- `sathi_connect-admin`: Vue 3 + TS + Vuetify 4 SPA. The shell is ported from the consultancy admin (owner's choice; reuse register R7–R10), with all business screens written new against `/api/v1/admin`.
- **Screens:**
  - sign-in → mandatory two-factor (challenge, first-time enrollment with QR, recovery codes shown once);
  - dashboard (permission-scoped real counts);
  - users (search/filter, detail, suspend/restore with reason);
  - activities and rides (filters, detail, route timeline, moderator cancel);
  - report cases (assign, start review, **audited evidence**, resolve/dismiss with a reporter-safe outcome, suspend linked to the case);
  - reviews (hide/restore), moderation history;
  - catalogs (create/edit/archive/restore, no delete);
  - matching versions (live sum-to-1 validation, activate);
  - staff (invitation-only provisioning, roles, MFA reset, suspend; step-up MFA dialog);
  - roles (permission checkboxes, protected super-admin);
  - audit log (filters), analytics, account security (profile, password change, recovery-code regeneration).
- **Serving:** Laravel `Route::domain(admin host)` returns the built `index.html` (no-store, strict CSP), and `public/admin-spa` symlinks the build. No Apache change was needed and the portal host is unaffected.
- **Checks:** `vue-tsc` 0 errors, build OK, `npm audit` 0, real sign-in flow via Apache verified up to the MFA gate.
- **Not yet done:** automated browser tests of these screens; the portal home page (frontend workstream).


## Local hostnames aligned with the consultancy flow (2026-12-02)

At the project owner's request the hosts now mirror consultancy-web / consultancy-admin:

| Host | Serves | `npm run dev` |
|---|---|---|
| `sathiconnect.local` | Laravel: public website, user portal, `/api/v1/{public,user}`, Reverb `/app/` | `sathi_connect-web`: Vite asset server only (`public/hot`); keep browsing `sathiconnect.local` |
| `portal.sathiconnect.local` | Admin portal: built SPA + `/api/v1/admin` | `sathi_connect-admin`: Vite at `http://portal.sathiconnect.local:5180`, `/api` proxied to Apache |
| `admin.sathiconnect.local` | Permanent redirect to `portal.sathiconnect.local` | — |

- Changed: `APP_URL`/`ADMIN_URL`/`REVERB_HOST` (`.env`, `.env.example`), config defaults, test host helpers, the Apache vhost and its installer (replaces only the known previous vhost by checksum, keeps a `.previous` copy).
- Admin Vite `base` is `/` in dev and `/admin-spa/` for builds.
- Verified: 245 tests pass; admin shell 200 on `portal.sathiconnect.local`; through the dev proxy a wrong password returns `AUTH_FAILED` (CSRF accepted) and a request without the XSRF token returns 419; the dev page renders in headless Chromium.
- Cookies stay host-only, so `sathiconnect.local` cookies are not sent to `portal.sathiconnect.local` and vice versa.


## Phase 8 — Public website and user portal · ✅ first complete version (2026-12-03)

Inertia 3 + Vue 3 + TypeScript + Tailwind 4, written new for SathiConnect. No consultancy frontend code was copied.

- **Pages as thin shells.** Each Inertia page only receives route ids. Data loads client-side from the existing `/api/v1/{public,user}` endpoints, so the API stays the single authorization boundary.
- **`page:{any|guest|auth|verified|member}` middleware** (`PortalPageAccess`) only steers the browser:
  - guests go to `/login?redirect=…`;
  - unverified users go to `/email/verify`;
  - users without the 18+ declaration go to `/app/onboarding`;
  - signed-in users are sent away from the login and registration pages.
- **Domain scoping.** All user pages are scoped to the user-portal host, so they cannot shadow the admin SPA route.
- **Shared props.** Only the safe `currentUser` fields are shared (id, display name, username, avatar, verified/adult flags). No email or credentials.
- **Public pages:** home (live platform counts and categories), about, safety guide, privacy, terms.
- **Auth pages:** login with the two-factor challenge, register, forgot and reset password, verify-email notice, link status.
- **Tampered or expired links.** A bad e-mail link on the user host now shows the "Link not valid" page (still HTTP 403) instead of a bare error.
- **Member pages:**
  - onboarding (4 steps);
  - dashboard (counts, recommendations with match explanations, coming-up list);
  - activities: explore, create, show, edit (changed fields only; material fields lock after the first accepted member), manage (join-request queue, roster, removal with reason), mine, shared trip expenses (ledger, balances, greedy settlement suggestions, payment records);
  - rides: search by pickup/drop-off, offer, show, edit (route lock), manage, mine;
  - people: Find Sathi, public profile, connections, requests, notifications, own reports, messages;
  - settings: profile and avatar, availability, security (two-step verification enrollment, recovery codes, password and email change with re-authentication), privacy (visibility, block list, account closure).
- **Code splitting.** Pages load lazily (`import.meta.glob` without `eager`): the entry chunk is 216 kB, down from 585 kB.
- **Apache fix.** The user-portal vhost proxied every `/app/` request to Reverb, which made all portal pages return 503. Now only WebSocket upgrades (`Upgrade: websocket`) are proxied. **The updated vhost must be re-installed with `deploy/apache/install-local-vhosts.sh`** (sudo). The installer recognises the previously installed version by checksum.
- **Checks:**
  - `vue-tsc` 0 errors; `vite build` OK.
  - **256 PHPUnit tests pass** (+11 in `tests/Feature/User/PortalPagesTest.php`: guest/member/verified/adult redirects, Inertia components and integer route props, no user pages on the admin host, admin session doesn't open user pages, Inertia reset and invalid-link pages).
  - Headless Chromium, signed in as a temporary member, rendered all 20 portal pages with no JS exceptions, console errors or failed API calls. (Done through `php artisan serve` until the vhost is re-installed.) Public and auth pages were also checked through Apache.
- **Not yet done:**
  - interactive end-to-end flows in a browser (join → accept → chat, ride booking, expenses);
  - a two-browser realtime chat check;
  - mobile layout review on a real device.

### Phase 8 follow-up (2026-12-03)

- **Activity types are now visible in the portal.**
  - Explore (renamed "Activities & trips" in the sidebar) has a category chip bar: Morning Walk, Running, Cycling, Sports, Coffee & Social, Hiking, Trip Sharing, plus a Rides shortcut.
  - The bar supports `?category=<slug>` deep links. Home-page category cards now link to those filtered views.
- **New category: Running** (local). The catalog now has 8 categories, the blueprint's upper bound. Tours and sightseeing belong to *Trip Sharing*. Admins can add or archive categories in the admin catalog screen without code changes.
- **Login redirect keeps the query string**, so `?category=hiking` survives sign-in.
- **Admin portal shell fixes:**
  - `<RouterTab>` (a consultancy tab plugin that was never installed) replaced by the layout slot. Page content after sign-in did not render.
  - The missing `<ThemeStyle>` widget replaced by a light/dark toggle.

## Identity verification (owner request, 2026-12-03) · ✅ implemented

Members upload ID documents, family details and an emergency contact. Staff approve before the member can host, join, share rides, connect or message. Details are in `docs/identity-verification.md`, including the scope change from blueprint §1.2.

- **Backend:**
  - migration `2026_12_03_100000` (`users.identity_verified_at`, `identity_verifications`, `identity_verification_files`);
  - encrypted fields and encrypted images on a private, never-served disk;
  - `IdentityVerificationService`, `user.identity` middleware, `UserEligibility` updated;
  - `identity.review` permission (admin manager and super-admin);
  - queued email and database notifications to reviewers and to the member;
  - verified legal names locked after approval;
  - mobile required at registration.
- **Web portal:**
  - `/app/verification` (form with previews and the new `DatePicker`; status and submitted-details view);
  - a site-wide banner, a sidebar badge, and a global dialog when the API answers `IDENTITY_VERIFICATION_REQUIRED`;
  - mobile on the register and profile forms;
  - identity notifications.
- **Admin portal:**
  - Identity verification queue (filters, search, **server-side sort and pagination**) and a case page (details, documents with zoom, approve/reject);
  - an identity section on user detail;
  - a staff notification bell;
  - `usePaged` now supports server-side sorting.
- **New web component** `components/ui/DatePicker.vue` (flatpickr, same engine as the consultancy `AppDatePicker`).
- **Tests:** 265 passing, including `IdentityVerificationTest` (gating, discovery exclusion, encryption at rest, reviewer notification, owner/staff file access with audit, reject → resubmit → approve, name lock, sort allowlist).
- **Local data:** existing fictional `@example.test` demo users were marked verified, matching what a fresh `DemoSeeder` now produces.

## Website settings, maps, CMS, date pickers and sorting (owner request, 2026-12-03) · ✅ implemented

**Site settings** (`settings.manage`, super-admin only):
- single-row `site_settings` (migration `2026_12_03_110000`): name, tagline, contact, social links, logo/footer logo/favicon (re-encoded PNG), SEO, cookie notice, announcement bar, registration open/closed, map tiles and default view, "near me" switch and radius;
- secrets are never stored there;
- cached public view shared with every Inertia page; `REGISTRATION_CLOSED` is enforced server-side;
- admin screen with tabs and a map picker.

**Maps and location** (OpenStreetMap + Leaflet):
- `MapView` and "Pick on map" in every location picker (activities, rides, profile);
- route maps on activity and ride detail pages and in the ride form;
- tile hosts are allow-listed (`MAP_TILE_HOSTS`), so the admin CSP and the tile-URL validation agree.
- **Near me** is one-time browser geolocation, rounded to about 100 m and kept only in memory. Only public meeting-point ids within the radius are sent (`location_ids[]`); coordinates never reach the server or its logs. `Permissions-Policy: geolocation=(self)` applies to portal pages only.
- Explore has "Near me" and a sort (soonest, newest, lowest/highest cost; unknown cost last).

**Website CMS** (`cms.manage`; module set modelled on the consultancy CMS, schema and code rewritten — reuse register R12):
- migration `2026_12_03_120000`: pages, categories (blog/FAQ), posts (blog/news), FAQs, notices, sliders, testimonials, popups, menus + items, media library, contact enquiries;
- one registry (`App\Support\Cms\CmsModule`) drives the generic request, DTO, service, resource and controller for the eight list/form modules; menus, media and enquiries have dedicated services;
- **security:** rich text sanitised on write with HTMLPurifier (no scripts, handlers, styles, iframes or external images; `rel=noopener` on links); images re-encoded to WebP; button and menu links limited to site paths or `https://`; enquiry form throttled (5/hour/IP) with a honeypot; enquiry personal data kept out of audit entries, which list field names only;
- notices and popups respect audience (everyone / visitors / members) and date windows; posts publish on their date; public reads are cached with a version bump on every write;
- **portal:**
  - `/pages/{slug}`, `/blog`, `/news`, `/faqs`, `/notices`, `/contact`;
  - header and footer menus from the CMS (built-in links as fallback);
  - home-page sliders, testimonials and latest posts;
  - a popup host on the website and in the member area;
  - a notices card on the dashboard;
  - About/Safety/Privacy/Terms are replaced by an active CMS page with that slug;
- **admin:**
  - config-driven list and editor for every module (search, filters, sort, pagination, quick activate, image upload, SEO tab);
  - Tiptap rich-text editor with media-library insert;
  - menu builder, media library, enquiry inbox (read, reply by email, archive);
- seeded starter menus, FAQs and a welcome notice (`CmsSeeder`, idempotent).

**Date pickers:**
- Admin uses the consultancy `AppDatePicker` (R11) for audit filters and all CMS dates.
- Portal uses `components/ui/DatePicker.vue` for every date and time field: activity/ride forms, itinerary, availability, ride search, seat search, Explore filters and date of birth.
- No native `type="date"` or `type="datetime-local"` inputs remain.

**Pagination and sorting:**
- Every admin list now uses server-side pagination with allow-listed `sort` + `direction` (`App\Support\Http\Sorting`): users, staff, activities, rides, reports, reviews, moderation history, audit log, catalog, identity verification, all CMS modules, media and enquiries. Unknown columns get a 422.
- The audit log's date-only filters now cover the whole day in Nepal time.

**Verification:**
- Full PHPUnit suite run in isolation: **289 tests** (288 passed on that run). The one failure was the migration-cycle test, which still assumed the older migration order; it was updated and passes. The affected groups (CMS, admin, database, portal pages: 129 tests) were re-run and pass.
- New tests: `CmsContentTest` (9), `AdminSortingTest`, discovery `location_ids`/sort, and portal page routes.
- Pint clean; `vue-tsc` 0 errors and `vite build` OK for both apps.
- Headless-browser smoke:
  - all public CMS pages as a guest;
  - member dashboard, Explore and the forms with date pickers;
  - all 11 admin CMS screens, audit, users and catalog, with no console or API errors;
  - the Tiptap editor and the CMS date picker.
- Temporary smoke accounts were retired afterwards.

**Not done / notes:**
- The admin `eslint` binary is not installed, so ESLint was not run.
- Deleting a media-library image breaks content that embeds it (the UI warns).
- The local queue worker must be restarted to pick up the new notification classes (enquiry received and reply).

## Performance, map place search and polish (owner request, 2026-12-03) · ✅ implemented

**Faster processing (measured on the demo data set):**
- New `tests/Feature/Performance/QueryBudgetTest.php`: seeds the demo data, calls 23 member and 14 admin endpoints, and fails if any endpoint goes over its query budget (25 member, 20 admin), so N+1 regressions are caught. `PERF_REPORT=1` prints counts and timings.
- Fixed N+1 queries it found:

  | Endpoint | Queries before → after |
  |---|---|
  | Admin activity list | 53 → 15 (join-request, report and reservation counts now three grouped queries per page) |
  | Admin ride list | 59 → 17 |
  | Ride detail (member) | 41 → 16 (the activity was loaded three times; ride stops were eager-loaded twice) |
  | Conversation list | 42 → 18 (latest message and unread count in one aggregate per conversation; latest messages in one query; eligibility checked once; eager-loaded activity/connection reused) |

- The same rules still apply: unread counts and previews use the same visibility filter (join time, blocks) as message history.

**Faster interaction (portal):**
- Leaflet (156 kB) is now a separate chunk, loaded only when a map is shown. Forms with a meeting-point picker no longer download it up front.
- Sidebar and header links prefetch the next page on hover (Inertia `prefetch`). The progress bar appears only for visits slower than 200 ms.
- Explore applies typed filters (search text, dates, budget) automatically after a short pause; on phones the secondary filters fold behind a **Filters** button with an active-filter count.

**Map place search:**
- `GET /api/v1/user/geo/places?q=` and `GET /api/v1/admin/geo/places?q=` (`catalog.view`): the server queries a Nominatim-compatible geocoder (`config('sathi.maps.geocoder')`), so members' IP addresses never reach it.
  - results biased to the site's default map area, de-duplicated, cleaned (plain text, valid coordinates);
  - cached for 7 days under a hash of the normalised text; the search text is not stored or logged;
  - global limit of 1 request/second (public Nominatim policy) plus 20/minute per user; when busy or down the API answers `available: false` and the map still works;
  - members can use it only while **Place search on member maps** is on (new site setting `place_search_enabled`, migration `2026_12_03_130000`).
- Portal `MapView` has a search box (keyboard and screen-reader friendly combobox): meeting points match instantly on the device; places come from the API. A place only moves the map — members still pick a public meeting point.
- "Pick on map" lists the five nearest meeting points to a searched place.
- Explore has a **List / Map** toggle; tapping a meeting point on the map filters the list to it.
- Admin `MapPicker` has a place search; the catalog's meeting-place dialog now has a map (search or click to set coordinates; the place name fills an empty name field). Site settings use the same search for the default map centre.

**Polish and fixes:**
- `LocationSelect` used `OptionSelect` without importing it; added the import.
- Sidebar active-link highlight restored (lost in the redesign).
- Map scroll-zoom turns on only after the member clicks the map, so page scrolling is not captured.

**Verification:**
- Full suite in isolation: **296 passed / 0 failed / 3,106 assertions**, including the new `PlaceSearchTest` (4) and `QueryBudgetTest` (2).
- Pint clean; `vue-tsc` 0 errors and `vite build` OK for both apps.
- Headless Chromium as a temporary member, desktop (1366×900) and phone (390×844), 11 portal pages: no JS errors, failed requests or horizontal overflow. The Explore map search and the picker's place search → nearest meeting points were run against the live geocoder.
- Admin map search: type-checked and built, not clicked through in a browser (needs an MFA admin session).

## Public website content, member footer, admin speed (owner request, 2026-12-03) · ✅ implemented

**Why CMS content did not show:**
1. Popups, sliders, testimonials, posts and media were empty. New `CmsStarterContentSeeder` (in `DatabaseSeeder`) adds:
   - 3 home slides, a welcome popup for visitors and one for members, 2 more notices, 3 blog guides and 2 news posts, and 6 gallery images;
   - images are generated mountain illustrations in the brand colours (no photos of real people);
   - each module is filled only when empty, so staff edits are never overwritten;
   - sample testimonials (labelled "sample testimonial") are added outside production only.
2. `public/storage` was never linked, so every uploaded logo, slider, post and media image returned 404. Run `php artisan storage:link` on every install (now in the checklist below).
3. Public-disk URLs were absolute (`APP_URL/storage/...`). The admin's CSP blocked them, and the rich-text sanitiser stripped them as external images. They are now site-relative (`/storage/...`, `PUBLIC_STORAGE_URL`), so they work on every host and inside sanitised content.

**New on the public website:**
- `/gallery`: images staff mark **Show in public gallery** in the media library (migration `2026_12_03_140000`: `cms_media.in_gallery`, `gallery_position`). Grid with a keyboard-friendly lightbox (arrow keys, Escape, focus return). The API is `GET /api/v1/public/cms/gallery`, cached and refreshed on every media change.
- Home page: notice board, gallery preview, FAQ preview (accordion), and a two-column activity-type grid on phones.
- Footer: a **Latest notices** column (new shared Inertia prop `footerNotices`, cached, audience-aware). The column layout adapts when no contact details are set.
- Default menus now include Gallery and Contact. Existing local menus were updated once.

**Member portal:** new footer with the latest notices (members also see member-only ones), help links from the CMS footer menu, a safety reminder, and legal links. It is hidden on Messages, which uses the full height.

**Admin speed and fixes:**
- Opening the admin at `/` showed a blank page: two route groups both matched `/` and the empty sign-in layout won. Now `/` redirects to the dashboard.
- Every server-paginated list fetched its data twice: once on mount and again from the table's first `update:options` event. `usePaged` now reuses an identical in-flight request and cancels superseded ones.
- Measured in Chromium, signed in: each admin page is ready in 90–440 ms with one API call.
- The duplicate, clipped app title next to the sidebar logo was removed.
- The media library has a per-image gallery switch and gallery order.
- Local `.env`: `CACHE_STORE=redis`; Redis is already running. This saves about 10 ms per request. Sessions stay in the database because session revocation relies on the `sessions` table.

**Install checklist additions:** `php artisan storage:link`; `php artisan db:seed --class=CmsStarterContentSeeder` for starter content.

**Tests:** new `CmsGalleryAndNoticesTest` (4 tests):
- gallery visibility, order and relative URLs;
- staff toggle and cache refresh;
- footer notices per audience;
- starter content is idempotent and never overwrites edits.

## Trips, plan extras, digest, accessibility, frontend tests, Nepali (owner request, 2026-12-03) · ✅ implemented

**Rides:**
- **Recurring rides** (`RideSeriesService`, hourly `sathi:rides:generate-series`): weekday bitmask; rides generated 14 days ahead; maximum 90-day span and 5 active series per host.
- **Trip status without GPS** (`RideStatusService`): leaving, running late (5–60 min), at stop, finished; from 2 h before departure to 2 h after arrival.
- **Share my trip**: a hashed token link that expires 6 h after the trip; public page `/trip/{token}` with `noindex`.
- **Offer the return trip / Find a ride back.**
- **Driver trust signals** (`HostStats`): completed trips, average rating, member since.

**Plans:**
- **Date polls** (`PollService`): the host can move the plan to the winning date, keeping its length.
- **Photos after a plan** (`PhotoService`): private disk; GD re-encode to WebP, which strips EXIF; streamed only to members.
- **Repeat this plan** (`PlanRepeatService`): every 1, 2 or 4 weeks, up to 8 times.

**Notifications:**
- Per-category channel (off, in-app, in-app + phone).
- Quiet hours, which may span midnight.
- Essential notices always get through.
- **Opt-in weekly email** (`sathi:digest:weekly`, Sundays 08:00 Nepal time):
  - claimed with a conditional update, so it is sent once a week at most;
  - skipped when there is nothing to report;
  - a signed one-click unsubscribe link plus a `List-Unsubscribe` header.

**Accessibility:**
- An axe-core audit of 13 pages in light and dark themes now reports 0 violations. Fixes:
  - contrast (light `stone-500` darkened, `stone-400` text removed);
  - nested `<main>`;
  - duplicate banner (the modal header);
  - star ratings get `role="img"`;
  - select names include the visible value;
  - dark primary-button text.
- Skip links in both layouts.
- Dialogs trap focus and return it on close.

**Frontend tests:**
- Vitest 5 + Vue Test Utils + happy-dom (`npm test`): 26 tests covering format and time-zone utilities, notification text, calendar links, Modal focus, OptionSelect labelling, poll voting logic, and i18n.
- Added to CI after the typecheck.

**Language:**
- English / नेपाली switch in the public header and the member menu (`resources/js/i18n`).
- The shell is translated; missing phrases fall back to English.

**Docs:** `docs/viva-guide.md` (architecture, algorithms with worked examples, likely questions, demo script).

**Migrations** (all additive):
- `2026_12_03_180000` (series, status, notification preferences);
- `190000` (trip shares);
- `200000` (polls, photos, plan repeats);
- `210000` (weekly digest columns).

**Tests:**
- PHP: 335 / 335 (3,770 assertions). New: `TripFeaturesTest`, `PlanExtrasTest`, `WeeklyDigestTest`, plus preference tests in `PushNotificationTest`.
- Frontend: 26 / 26.

## Admin member tools and portal polish (2026-12-04)

**Owner request:** staff can change a member's password (emailed to the member), "login as" a member, see the full member profile, plus a more polished admin portal with more data.

**Change password (D6):**
- `POST /admin/api/v1/users/{id}/password`: type a password or generate one (16 characters).
- Needs `users.password`, fresh 2FA and a reason.
- Revokes the member's sessions, emails the password only to the member and audits without it.
- The member must change it before using the portal.

**View as member (D7):**
- `POST /admin/api/v1/users/{id}/impersonate` returns a single-use 60-second link to `/impersonate/{token}` on the member host.
- 30-minute, read-only session with an amber staff banner and an Exit button.
- Private conversations are blocked and `last_seen_at` is untouched.

**Member page:**
- Hero header with photo, status chips and actions, and a stats strip.
- Tabs: profile (bio, interests, free time, preferences), plans & rides, trust & safety (reviews, signals, moderation), identity, account.

**Member list:**
- Clickable summary cards (all, active, suspended, ID verified, ID waiting, new this week).
- Avatars, area, identity column and filter, joined date.

**Dashboard:** member activity tiles (plans in the next 7 days, live trip shares, open polls, photos, waitlist, saved alerts, push devices, digest subscribers, messages 24 h) and ID and last-24 h member figures.

**Migration** (additive): `2026_12_04_090000_add_password_must_change_to_users`.

**Tests:** `MemberAccessTest` (5 tests, 138 assertions). Admin `vue-tsc` and build pass. Web vue-tsc and Vitest 26/26 pass.

### Follow-up (2026-12-04)

- **Admin add / edit / delete member** (`users.manage`):
  - `POST /users` creates a member and emails a temporary password; the member must change it and confirm 18+ at first sign-in.
  - `PATCH /users/{id}` edits names, username, email and mobile. Changing the email resets verification and sends a new verification email.
  - `DELETE /users/{id}` closes the account with fresh 2FA, using the same steps as self-closure (shared `AccountClosureService::shutDown`).
  - All three are audited with field names and reasons, never values.
- **Admin UI:**
  - "Add member" on the list, plus a "Login as member" quick action on each row.
  - "Login as member", Edit and Delete on the member page.
- **Profile photo crop:** members drag and zoom to choose the square before upload (`AvatarCropper.vue`), instead of the server keeping only the centre. Originals up to 15 MB are accepted, because only the 512×512 crop is uploaded.
- **Fixes:**
  - Admin activity list returned 500 when a host had closed their account. The host is now loaded including closed accounts.
  - Recommendations returned 500 when filtered by category (query-string id not cast to an integer).
  - Admin dashboard and member page counts were folded into single queries to stay within the query budget.
- **Tests:** `MemberAccountTest` (3 tests); regression tests in `SafetyAndModerationTest` and `RecommendationTest`.

## 2026-12-04 — Ended plans and automatic completion

- Plans and rides show Upcoming / Happening now / Ended from their dates (`utils/planPhase.ts`). After the end time the host gets a "Mark as completed" prompt on the plan or ride page; members see when it will complete.
- Deviation D8: plans the host has not completed are completed automatically 24 hours after they end (`sathi:activities:auto-complete`, every 15 minutes), audited as `activity.auto_completed`, with host and members notified.
- Admin map picker: tiles now send the origin as Referer, so OpenStreetMap no longer answers "403 Access blocked".
