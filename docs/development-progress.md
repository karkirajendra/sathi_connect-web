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

## Phase 6 — Real-time communication · ⏳ not started
