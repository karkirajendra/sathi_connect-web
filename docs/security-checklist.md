# Security Checklist

Status legend: ✅ done and tested · 🟡 partially in place · ⏳ planned phase

| # | Control | Status | Evidence / plan |
|---|---|---|---|
| S1 | Separate user/admin identity tables, models, guards, providers, brokers and reset tables | ✅ schema/config · ⏳ flows (2) | Migrations 1A, `config/auth.php`, `SchemaConstraintTest` |
| S2 | No plaintext passwords; `hashed` cast | ✅ | `IdentityModelSecurityTest::test_passwords_are_hashed_never_plaintext` |
| S3 | MFA secret + recovery codes encrypted at rest, never serialized | ✅ | `IdentityModelSecurityTest` |
| S4 | Credential/status/MFA fields not mass-assignable; strict mode throws on discarded attributes | ✅ | 16 data-provider cases |
| S5 | Typed actors; morph aliases prevent user/admin ID confusion | ✅ | Notification collision test |
| S6 | Append-only audit and moderation history | ✅ model guard · ⏳ audit service (2) | `AppendOnly` trait |
| S7 | Least-privilege DB account (app cannot touch other databases) | ✅ | `sathiconnect`@`127.0.0.1` has rights on 2 DBs only |
| S8 | Tests can never run against non-test databases | ✅ | `tests/TestCase.php` guard |
| S9 | No admin or fixed password in production seeding. Local-only `AdminUserSeeder` (owner request) throws in production; MFA is still forced on first login | ✅ (deviation recorded) | `DatabaseSeeder`, `AdminUserSeeder`, `DemoSeeder` |
| S10 | RBAC without the legacy bypass; archived roles grant nothing | ✅ | RBAC test |
| S11 | Message bodies hidden from default serialization | ✅ | Relationship test |
| S12 | **Convert every client-supplied instant to UTC before persistence.** Eloquent formats a Carbon in its own timezone, so a `+05:45` instant saved unconverted is stored 5h45m off. | ⏳ (3–4) | Normalise in Form Requests/services; add a regression test |
| S13 | Mandatory admin MFA, optional user MFA, pending challenge, TOTP replay counter, single-use recovery codes | ✅ | `MfaTest` |
| S14 | Session revocation via `auth_version`; guard-specific idle/absolute timeouts; distinct host-only cookie per host | ✅ | `SessionSecurityTest`, HTTP smoke test |
| S15 | Request forgery protection (Laravel 13 `PreventRequestForgery`, same-site NOT trusted); no Bearer tokens | ✅ backend · ⏳ admin SPA client | `test_csrf_is_enforced_on_state_changing_requests` |
| S16 | Rate limits: login, MFA, register, reset, verification, sensitive ✅ · search/messages/reports ⏳ (3–7) | 🟡 | `test_login_is_rate_limited` |
| S17 | Policies + Form Requests + API Resources on every endpoint (IDOR/BOLA) | ⏳ (3+) | |
| S18 | Final-seat concurrency: global lock order + re-check under lock + bounded deadlock retry | ✅ | `SeatConcurrencyTest` (multi-process), negative control fails without locks |
| S19 | Avatar: real image types only (no SVG), ≤ 2 MB, re-encoded to WebP 512² (strips EXIF/GPS), random name, old file deleted after commit | ✅ | `test_avatar_is_reencoded…` |
| S20 | Security headers (XFO, nosniff, Referrer-Policy, Permissions-Policy, COOP, API CSP + no-store, HSTS on HTTPS) | ✅ API · ⏳ page CSP (8) | `SecurityHeaders` middleware |
| S21 | Vhosts deny dotfiles and disable directory listing | ✅ config prepared · ⏳ install | `deploy/apache/sathiconnect.local.conf` |
| S22 | No account enumeration: generic login failure, equalised hashing time, neutral forgot-password | ✅ | `test_failed_login_is_generic…`, forgot test |
| S23 | Email/reset links built from configured portal origin, never the request Host header | ✅ | `test_reset_links_point_at_the_correct_portal` |
| S24 | Password policy 12+ chars, ≤72 bytes (bcrypt limit) | ✅ | registration validation test |
| S25 | Audit log redacts credential/secret/body keys | ✅ | `test_audit_log_never_stores_secrets` |
| S26 | Admin APIs only on admin host; user identity never satisfies admin auth or permissions | ✅ | `test_apis_only_exist_on_their_own_host`, same-id/email test |
| S27 | Discovery/profile projections never expose email, mobile, surname, budget, availability, timezone, or area without opt-in | ✅ | `SocialTest` |
| S28 | Blocks are never revealed (a blocked requester sees 404 as for a non-existent user); both directions excluded | ✅ | `SocialTest` |
| S29 | Connection objects hidden from non-endpoints (404) | ✅ | `SocialTest` |
| S30 | Draft activities/rides invisible to non-hosts (404); host-only operations 403/404; nested request IDs scoped to their activity | ✅ | `ActivityWorkflowTest`, `RideSharingTest` |
| S31 | Rides cannot bypass reservation logic through the generic join path; contribution forced to 0 (no payments) | ✅ | `RideSharingTest` |
| S32 | No blocked pair enters the same group at acceptance time | ✅ | `test_acceptance_refuses_a_requester_blocked_with_an_existing_member` |
| S33 | Report targets restricted to what the reporter could see (message: actual recipients only); reporters never see staff data | ✅ | `SafetyAndModerationTest` |
| S34 | Moderation evidence minimal (±5 messages) and every read audited; no general chat browsing. Staff password-set and "View as member" exist only as the owner-approved deviations D6/D7: super-admin permission, fresh 2FA, reason, audited; the password is emailed only to the member and must be changed; the staff view is read-only, time-limited and cannot open private conversations | ✅ | `test_moderator_case_workflow_with_audited_minimal_evidence`, `MemberAccessTest` |
| S35 | RBAC: no escalation, no self role change, last active super-admin protected under lock, super_admin role protected, step-up MFA for sensitive staff actions, sessions revoked on authority change | ✅ | `AccessAdministrationTest` |
| S36 | Real-time: user-only channel auth, own channel only, IDs-only payloads, WebSocket origin allow-list (foreign/no origin → 4009) | ✅ | `MessagingTest` + real Reverb end-to-end run |
