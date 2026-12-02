# Testing Report

All results below are **actual outputs** from runs on 2026-12-02. Environment: PHP 8.4.28, Laravel 13.45.0, PHPUnit 12, MySQL 8.0.46 (`sathiconnect_testing`, user `sathiconnect` with privileges on the two SathiConnect databases only).

## Phase 1 — automated suite

Command: `php artisan test`

| Result | Tests | Assertions | Duration |
|---|---|---|---|
| **passed** | 74 / 74 | 779 | ≈ 64–68 s |

| Test class | What it proves |
|---|---|
| `MigrationCycleTest` | `migrate:fresh` → `migrate:reset` (no table left) → `migrate` → partial `rollback --step=2` → `migrate`, all on MySQL. No plaintext-secret or legacy role columns. |
| `SchemaConstraintTest` (24 tests) | Every unique key, FK, composite FK and CHECK listed in `database-design.md` rejects invalid data. Uses raw query-builder writes, so the database itself is what rejects them. Same email in `users` and `admin_users` is accepted as two principals. |
| `IdentityModelSecurityTest` (22 incl. data sets) | Secret fields never serialized for either identity. MFA secret and recovery codes are ciphertext at rest. Passwords are hashed. 16 credential/status fields are not mass-assignable. User #7001 and admin #7001 notifications don't collide. Audit/matching history is immutable. RBAC grants follow roles, and archived roles grant nothing. |
| `EnumSchemaParityTest` (18 data sets) | Each DB CHECK value list equals its PHP enum. |
| `SeederAndRelationshipTest` (6) | Blueprint fixture counts, cross-table invariants on seeded data, reference-seeder idempotency, weights summing to 1, relationship graph resolves. |

`assertDatabaseRejects()` accepts only SQLSTATE `23000` or MySQL error `3819`. Any other query error fails the test, so no constraint test can pass for the wrong reason. The suite refuses to boot unless the database name ends in `_testing`.

**Defects found and fixed during the run.** All five were test bugs; the schema was correct each time.
1. The CHECK-clause parser didn't unescape MySQL's `_utf8mb4\'x\'` rendering.
2. Four invalid-enum cases were stopped by the PHP enum cast before reaching MySQL. That is an extra defensive layer, but the tests were rewritten as raw writes so they prove the DB constraint.
3. The immutability test reused a model left dirty by the intentionally rejected save.

## Phase 1 — manual verification on the development database (`sathiconnect`)

- `php artisan migrate` → 20 migrations DONE. `migrate:reset` → 20 reverted, only the `migrations` table left. Re-migrate → 20 DONE.
- `php artisan migrate:fresh --seed` succeeded.
- Seeded counts: 30 users, 0 admins, 25 locations, 15 interests, 7 categories, 4 active matching configs, 3 roles, 11 permissions. Activities by kind: 15 rides (13 published, 2 draft), 10 trips (7 published, 2 completed, 1 draft), 5 walks, 10 other activities (published/draft/cancelled). 87 join requests (58 accepted / 22 pending / 7 rejected), 22 reservations, 16 connections, 2 blocks, 66 messages, 3 reports, 6 reviews, 79 availability windows.
- SQL invariant audit: **0** violations for each of over-capacity activities, host count ≠ 1, over-booked rides, ride capacity ≠ seats+1, pickup ≥ dropoff, confirmed passenger not a member, member without chat access, published activity without a conversation, accepted connection without direct chat, and suspended or non-adult participants. 4 rides are fully booked by design.
- Raw `users.password` starts with `$2y$` (bcrypt); `mfa_secret_code` is NULL for demo users.

## Phase 2 — authentication and security

`php artisan test` → **114 passed / 0 failed / 1,052 assertions** (the Phase 1 suite plus 40 auth tests), ≈ 75–96 s, MySQL 8.0.46.

| Test class | Covers |
|---|---|
| `RegistrationAndLoginTest` | Registration ignores client-set flags; profile + adult confirmation; validation (duplicate email in any case, adult, 12-char minimum, 72-byte maximum); no admin registration; generic failures for wrong password / unknown / inactive / soft-deleted; login throttling (429); logout |
| `MfaTest` | Password-only success is a pending state; TOTP success; **replay of the same code rejected**; recovery code single use; 5-attempt and 5-minute challenge death; challenge void after suspension; admin forced enrollment, locally rendered QR, secret encrypted at rest; admin cannot disable or re-enroll; user enroll/disable/regenerate need step-up |
| `PasswordAndEmailTest` | Neutral forgot response; same email in both identities never crosses brokers; correct portal link hosts; reset one-time, expires, revokes sessions, keeps MFA; change password needs current password + recent MFA and revokes other sessions; verification link only for the signed-in owner, tampered signature 403; email change flow + alert to old address |
| `SessionSecurityTest` | APIs only on their own host; per-host cookie; user never authenticated on admin API even with same email **and** same ID; pending session can't reach protected routes; stale `auth_version`; suspension/deletion; admin 20-min idle and 8-h absolute, user 120-min idle; RBAC middleware; CSRF (token/none/cross-site/same-site rejected, same-origin accepted); security headers + request ID; bootstrap CLI end-to-end; unverified admin denied; audit redaction |

**Real HTTP smoke test** (`php -S` + curl, not the test client):
1. First GET sets `XSRF-TOKEN` + host-only `sathiconnect_session` (HttpOnly, SameSite=Lax).
2. POST without token → 419 `CSRF_TOKEN_MISMATCH`.
3. Register with token → 201.
4. `me` → 200 (initially **failed** with `SESSION_REVOKED`; bug fixed, see progress).
5. The same cookie jar on the admin host → 401, with a separate `sathiconnect_admin_session` cookie.
6. User API on the admin host → 404.
7. Logout → 204, then `me` → 401.

## Phase 3 — profile, discovery and social

`php artisan test` → **131 passed / 0 failed / 1,241 assertions**.

| Test class | Covers |
|---|---|
| `CatalogAndProfileTest` (10) | Active-only catalogs; pagination cap; aggregate-only platform response; public API absent on the admin host; verified-session gate; partial PATCH ignoring email/activation/MFA/privacy/id; FK, radius and timezone validation; username uniqueness; active-only interest sync; adult gate; avatar re-encode / random name / old file removed / SVG and oversized rejected; availability UTC conversion, overlap rejection without partial writes, past/too-many rejected; account closure |
| `SocialTest` (7) | Discovery excludes non-opted-in, inactive, unverified, minor and blocked (both directions) users and never leaks private fields; profile visibility rules; full connection lifecycle incl. reciprocal-request conflict, single canonical row, direct chat open/close and new access window on reconnect; role-restricted reject/cancel; outsiders 404; block never revealed; block ends connection and closes chat, idempotent, unblock doesn't reconnect; dashboard counts |

Real HTTP smoke test: public catalogs and platform → register (201) → profile gated `EMAIL_NOT_VERIFIED` → seeded admin login `mfa_enroll` → enrollment returns a local SVG QR.

## Phase 4 — activities, trips, rides and concurrency

`php artisan test` → **168 passed / 0 failed** (1,620+ assertions), ≈ 160 s including the multi-process races.

| Test class | Covers |
|---|---|
| `ActivityWorkflowTest` (16) | Create (UTC storage, server-set host/status, host membership); validation; draft invisibility; publish → group chat; discovery filters and blocked-host hiding; join/accept → member + chat; double accept 409; capacity incl. host and full rejection; forged nested request 404; role restrictions; cancel/resubmit; experience (unknown fails); blocked pair refused at acceptance; leave/remove release capacity and chat, removed can't re-request; material-field lock; cancel cascade + notification + audit; complete after end; itinerary validation; account-closure cascade |
| `RideSharingTest` (8) | Derived bounds/capacity; free-only, ordered times, distinct stops; search B→D matches, D→B / outside window / insufficient seats / own ride excluded; seat request wrong direction / window / foreign stop; accept confirms seat + member + chat; generic join path refused; full ride and seat release on leave; route lock after reservations; seats ≥ confirmed; cancellation cancels seats; draft ride hidden |
| `SeatConcurrencyTest` (3) | **Two OS processes**, independent MySQL connections, shared start instant, 300 ms in-lock delay: final seat → exactly one winner + `ACTIVITY_FULL`; same request twice → one winner + `REQUEST_NOT_PENDING`, no duplicates; local last spot. Serialization evidence: last finish ≥ 1.8 × delay after start. **Negative control:** with `ActivityLocks` locking removed, the final-seat test fails (here MySQL reported a deadlock between the unlocked inserts). |
| `RouteMatcherTest` (10, unit) | A4: forward, first hop, reverse, same stop, missing pickup/dropoff, outside window, inclusive boundary, inverted window, exact stop identities |

## Phases 5–7B and Phase 9 (backend)

Latest full run: **`php artisan test` → all passed** (counts below), MySQL 8.0.46, ≈ 260 s.

| Phase | Suites | Highlights |
|---|---|---|
| 5 Matching | `InterestSimilarityTest`, `GeoDistanceTest`, `TimeOverlapTest`, `CompatibilityScorerTest`, `RouteMatcherTest` (unit); `RecommendationTest`, `RecommendationScaleTest` | blueprint worked examples (Jaccard 0.6, hike 94.0); London→Paris 343.56 km; strict eligibility; config activation; 500 candidates in ≈ 230–380 ms with 13 queries |
| 6 Real-time | `MessagingTest` (12) + **real Reverb end-to-end** | IDs-only socket payloads, reconnect catch-up, idempotent retries, block filtering, membership-window history, user-only channel auth; origin allow-list verified via the first WebSocket frame (4009 for foreign/no origin) |
| 7A Admin/safety | `SafetyAndModerationTest` (8), `AccessAdministrationTest` (10) | received-only message reports, audited evidence, suspension cascade, report scoping, no escalation, last super-admin, protected role, step-up MFA, catalog/matching admin |
| 7B Expenses | `DebtSettlementTest` (6 unit), `ExpenseSharingTest` (4) | blueprint Ram/Sita/Hari/Gita example; over-settlement incl. pending; freeze; receiver-only confirmation; exact shares and rounding |
| 9 Maintenance | `MaintenanceCommandsTest` (2) | stale request cleanup; schedule registered |

**Real defects found by these suites and fixed:**
- Laravel 13 `value()` returns cast enums (group chats looked read-only).
- A resource with its own `data` key loses the response envelope (notifications).
- `MatchingSetting` was missing from the enforced morph map.
- An empty JSON object arrived as `null` (matching thresholds).

## Not yet tested (later phases)

Browser end-to-end (Vue pages by the frontend workstream), production WSS, concurrency (final-seat race), algorithms, real-time and frontend. See `development-progress.md`.
