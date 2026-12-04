# Architecture

Status: Phase 1 complete (database layer). Later sections describe decisions already taken, so later phases stay consistent.

## Stack (pinned after inspection)

| Layer | Version / choice | Source of decision |
|---|---|---|
| PHP | 8.4.28 (composer `"php": "^8.4"`) | Project owner directive |
| Laravel | 13.45.0 | Project owner directive (the consultancy runs Laravel 12) |
| Database | MySQL 8.0.46, InnoDB, `utf8mb4_unicode_ci` | Blueprint §2.1 |
| Web server | Apache 2.4.58 + PHP 8.4-FPM (`proxy_fcgi`) | Existing machine convention |
| Node / package manager | Node 24.18, npm with `package-lock.json` | Local development setup |
| Frontend (user/public) | Vue 3 + TypeScript + Inertia 3 + Tailwind 4 in `sathi_connect-web` | Blueprint §2.1; current Laravel Vue stack |
| Frontend (admin) | **Separate Vue 3 SPA in `sathi_connect-admin`**, modelled on consultancy-admin | Project owner decision, 2026-12-02 (see Deviations) |
| Real-time | Laravel Reverb + Echo (consultancy already uses `laravel/reverb`) | Phase 6 |
| Tests | PHPUnit 12 on MySQL `sathiconnect_testing` | Blueprint §27 (MySQL is the acceptance engine) |

## Repositories and hosts

```
/var/www/html/sathi-connect /          ← note: directory name has a trailing space
├── SathiConnect_Project_Blueprint.md
├── sathi_connect-web/    Laravel 13 app: ALL backend logic, DB, APIs, public + user portal (Inertia)
└── sathi_connect-admin/  Admin Vue SPA (Phase 2+); no backend of its own
```

| Host | Serves |
|---|---|
| `sathiconnect.local` | Public website, user portal, `/api/v1/public`, `/api/v1/user`, user email links |
| `portal.sathiconnect.local` | Admin SPA (Phase 2+), `/api/v1/admin`, admin email links |
| `admin.sathiconnect.local` | Old admin hostname: permanent redirect to `portal.sathiconnect.local` |

There is one Laravel application and one database. The admin SPA calls `/api/v1/admin` **on its own origin**. Apache routes those paths to Laravel, so authentication remains a host-only session cookie with CSRF. There are no Bearer tokens and nothing in browser storage (blueprint §12.1). Each host gets its own cookie name.

## Modular monolith layout (implemented so far)

```
app/
  Enums/{Activity,Catalog,Chat,Expense,Matching,Ride,Safety,Social}/   backed enums (statuses, kinds)
  Models/
    User/{User,Profile,Availability}        guard `web`
    AdminUser/AdminUser                     guard `admin`
    Rbac/{Role,Permission,Concerns/HasAdminRoles}
    Audit/AuditLog                          append-only
    Catalog/{Location,Interest,ActivityCategory}
    Matching/MatchingSetting                immutable versions
    Activity/{Activity,ActivityMember,JoinRequest,ItineraryStop}
    Ride/{Ride,RideStop,RideReservation}
    Social/{Connection,Block}
    Chat/{Conversation,ConversationMember,Message}
    Safety/{Report,Review,ModerationAction}
    Expense/{Expense,ExpenseShare,Settlement}   optional (Phase 7B)
    Concerns/{HasAuthIdentity,AppendOnly}
  Support/Database/SchemaConstraints        CHECK-constraint helper for migrations
  Support/Rbac/AdminPermissions             fixed permission catalog + built-in roles
```

Services, controllers, requests, resources, policies and the matching algorithms arrive in Phases 2–5, following the blueprint §2.3 structure: thin controllers, services own transactions, policies own access, resources own exposed fields.

## Cross-cutting rules already in force

- **Two identities, never merged:** `users` and `admin_users` are separate tables, models, guards (`web`, `admin`), providers and brokers (`users`, `admins`). The two models share a code trait (`HasAuthIdentity`) but never a table.
- **Enforced morph map:** `user`, `admin`, `activity`, … are stored as aliases, never class names. User #1 and admin #1 never collide.
- **Strict Eloquent outside production:** lazy loading, silently discarded mass assignment and missing-attribute access all throw.
- **UTC everywhere** (`config('app.timezone') = UTC`). Display default `config('app.display_timezone') = Asia/Kathmandu`. Convert incoming instants with `->utc()` before saving (see security checklist S12).
- **Database-level integrity first:** see `database-design.md` for the invariants MySQL enforces versus those services must enforce.

## Deviations from the blueprint (recorded per §15)

| # | Deviation | Reason | Consequence / required tests |
|---|---|---|---|
| D1 | Laravel 13 / PHP ^8.4 rather than the consultancy's Laravel 12 | Project owner directive | Consultancy code is adapted, not copied verbatim. Laravel Reverb and Inertia 3 are installed and the Vue frontend builds on this stack. |
| D2 | Admin portal is a separate Vue SPA repo rather than Inertia pages in the same app | Project owner decision (mirrors consultancy-admin) | Same-origin routing must be configured in Apache (Phase 2). Admin auth stays session + CSRF, with no tokens. Tests: cross-host cookie isolation and CSRF on the admin host. |
| D3 | Separate portal and admin hostnames | Instruction §4 | Distinct host-only cookie names, and guard-specific URL generation for email links (Phase 2 tests). |
| D4 | `.local` domains | Existing `/etc/hosts` convention. nsswitch resolves `files` before mDNS. | If mDNS conflicts appear, switch to `.test` and update `virtual-hosts.md`. |
| D5 | Database-level schema additions | Stronger integrity (see `database-design.md` §Deviations) | Covered by `SchemaConstraintTest`. |
| D6 | Staff can set a member's password (owner request, 2026-12-04) | Support for members locked out without email access | Permission `users.password` (super admin only by default), fresh 2FA, a reason, and the `throttle:sensitive` limit. All the member's sessions are revoked. The new password is emailed only to the member (sent synchronously, never queued or logged) and is never returned to the admin. The member must change it at next sign-in (`password_must_change`). Audited without the secret. Tests: `MemberAccessTest`. Staff can also add member accounts (temporary password emailed the same way; the member confirms 18+ themselves), edit names/username/email/mobile, and close accounts with the same effects as self-closure (permission `users.manage`, reason, audited; closing needs fresh 2FA). Tests: `MemberAccountTest`. |
| D7 | Read-only "View as member" (owner request, 2026-12-04) | Support can see exactly what a member sees | Permission `users.impersonate`, fresh 2FA and a reason. A single-use 60-second link opens the member portal on its own host. The view lasts at most 30 minutes, is read-only (every write except Exit is refused), hides private conversations, and does not update `last_seen_at`. Issue, start and end are audited. Tests: `MemberAccessTest`. |
| D8 | Automatic completion 24 hours after a plan ends (owner request, 2026-12-04) | Hosts often forget to mark a plan completed, which kept members from leaving reviews | `sathi:activities:auto-complete` (every 15 minutes) completes published plans and rides whose end time is more than `ActivityLifecycleService::AUTO_COMPLETE_AFTER_HOURS` (24) in the past. Same transition as the host action (leftover requests closed), audited as `activity.auto_completed` with no actor; host and members are notified. The host can still complete earlier. The plan page shows when it will happen. Tests: `MaintenanceCommandsTest`. |
