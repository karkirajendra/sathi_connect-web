# Code Reuse Register

Provenance of everything adapted from the consultancy codebases (blueprint §2.2). Both sources are **read-only references**; nothing in them was modified.

| Source | Repository | Commit inspected |
|---|---|---|
| Consultancy web (Laravel 12 + Inertia/Vue) | `/var/www/html/consultancy-web` (`github.com/anilshr25/consultancy-web`) | `26586243` |
| Consultancy admin (Vue 3 SPA, Vuetify) | `/var/www/html/Frontend/consultancy-admin` (`github.com/anilshr25/consultancy-admin`) | `bdc54de6` |

## Permission status

- **Neither repository contains a LICENSE file**, and both are owned by another GitHub account. Treat them as proprietary.
- Reuse is being done at the project owner's direction. **Written confirmation from the code owner and the supervisor is still required** (blueprint §2.2) before submission. Record it here when obtained.
- `consultancy-admin/src/core/*` (`VerticalNavLayout`, `TopNavbar`, …) appears to come from a commercial admin template. Its licence must be checked before any of it is copied (Phase 8). Nothing from it has been copied yet.
- Never copied: `.env` files, credentials, databases, client branding, logos, uploads or personal data.

## Phase 0–1 entries

| # | Source path | Destination | What was reused | Modifications | Verified by |
|---|---|---|---|---|---|
| R1 | `consultancy-web/app/Models/AdminUser/AdminUser.php` | `app/Models/AdminUser/AdminUser.php`, `app/Models/Concerns/HasAuthIdentity.php` | Namespace `App\Models\AdminUser`, identity column naming, full-name accessor, SoftDeletes + Notifiable conventions | **Security fixes:** `password`, `remember_token` and `mfa_secret_code` removed from `$fillable` (they were mass-assignable in the source). MFA secret is now `encrypted` and hidden (the source stored it plain and visible). Recovery codes use `encrypted:array`. Removed `old_id`, branch, bank, `access_type`/`user_type`, mailbox-access and persisted `mfa_authentication_image` columns, the three duplicate last-login columns, and all applicant/education/payment relations. Email/username normalisation added. | `IdentityModelSecurityTest` |
| R2 | `consultancy-web/database/migrations/2025_12_24_105256_create_admin_users_table.php` | `database/migrations/2026_12_02_100000_create_admin_users_table.php` | Table shape for `admin_users` | Rewritten to the blueprint §4.1/4.2 dictionary (explicit lengths, non-null names, `auth_version`, MFA fields, audit FKs with RESTRICT). The source's cascading `branch_id` FK was dropped. | `MigrationCycleTest`, `SchemaConstraintTest` |
| R3 | `consultancy-web/database/migrations/2026_07_02_000001_create_rbac_tables.php` | `database/migrations/2026_12_02_100100_create_admin_rbac_tables.php` | RBAC schema design: permissions with `module`, roles with `is_system`, two pivots | Renamed to the blueprint's admin-scoped tables (`roles`→`admin_roles`, `permissions`→`admin_permissions`, `role_permission`→`admin_permission_role`, `admin_user_role`→`admin_role_user`). Archiving uses `is_active` instead of soft deletes. Pivots got ids, timestamps and `assigned_by_admin_user_id`. The role FK on assignments is RESTRICT. | `SchemaConstraintTest::test_rbac_pivots_are_unique` |
| R4 | `consultancy-web/app/Models/Traits/HasRoles.php`, `app/Models/Rbac/Role.php` | `app/Models/Rbac/Concerns/HasAdminRoles.php`, `app/Models/Rbac/Role.php`, `app/Models/Rbac/Permission.php` | `roleNames()`/`permissionNames()`/`hasPermission()`/`isSuperAdmin()` API, `Role::SUPER_ADMIN` constant | **Removed the legacy `access_type`/`user_type` super-admin bypass.** Archived roles grant nothing. Module helpers dropped. The cross-request `PermissionCache` was not ported (to be added only with tested invalidation). | `IdentityModelSecurityTest::test_rbac_grants_follow_roles_and_archived_roles_grant_nothing` |
| R5 | `consultancy-web/tests/TestCase.php` | `tests/TestCase.php` | "Refuse to boot on an unsafe database" guard | Guard now requires MySQL and a database name ending `_testing` (the source required in-memory SQLite). Added `assertDatabaseRejects()`, which accepts only integrity errors. | Whole suite |
| R6 | `consultancy-web/config/auth.php` | `config/auth.php` | Separate `admin` session guard plus dedicated provider pattern | Provider renamed `admin_users`. Added the separate `admins` broker on `admin_password_reset_tokens` (30 min). Removed the `env()`-overridable model classes. | Phase 2 tests (pending) |

## Considered and deliberately not reused

| Source | Decision | Reason |
|---|---|---|
| Spatie `laravel-activitylog` (`LogsActivity`) | Not used; `audit_logs` table instead | Blueprint §4.3 forbids two audit systems for one event. Typed actor FKs (`actor_user_id` / `actor_admin_user_id`) are stricter than a morph causer. |
| `App\Services\Traits\UploadPathTrait` + `getImagePath()` helper | Deferred to Phase 3 (avatars) | The helper accepts caller-supplied file names and S3 branching. It will be re-audited against the avatar rules (server-generated name, re-encode, no SVG) before reuse. |
| `App\Services\Authenticator\Authenticator` (TOTP) | **Rejected** (Phase 2 audit) | Hand-written crypto (PHPGangsta copy, dead `mcrypt` branch). `verifyCode()` returns only a bool, so there is no replay protection. **`getQRCodeUrl()` sends the TOTP secret to `api.qrserver.com`**, a third-party disclosure. Replaced by `pragmarx/google2fa` 9.1 + local `bacon/bacon-qr-code` 3.1 (both MIT). |
| `App\Services\Auth\MfaChallengeService` | Ideas adapted, code not copied | Kept the principles: single-use, attempt-limited, expiring challenge. Its token "tickets" (for a Bearer SPA) and emailed OTP codes were dropped (blueprint: session state, no email second factor). |
| Consultancy admin `BaseAPIService` (axios + `Authorization: Bearer`, token in cookie/JWT service) | Will **not** be reused as is | Blueprint §12.1 requires session cookies and CSRF, with no tokens in browser storage. The admin SPA client will reuse the interceptor structure only. |
| Laravel Boost (skeleton bootstrap instructions) | Not installed | Extra dev dependency with no project requirement. |
