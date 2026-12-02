# SathiConnect — Complete Development Blueprint

**Academic title:** SathiConnect: A Web-Based Social Activity and Planned Ride-Sharing Platform Using Multi-Criteria Matching Algorithms  
**Target:** TU BCA, eighth-semester Project III (subject to supervisor approval)  
**Stack:** Laravel, Vue 3, Inertia, MySQL, Tailwind CSS, Laravel Reverb and Echo  
**Document type:** Requirements, database design, security, API contract, portal design and phased implementation plan  
**Status:** Proposed specification; not an implemented or tested application.

---

## 1. Product definition

SathiConnect connects adults who want to do an activity or travel somewhere but need a companion. One user can host a hike, offer a planned carpool, join a morning walk, discover friends with similar interests and communicate with accepted companions. These are different use cases of the same platform, not separate applications.

### 1.1 Core modules

| Module | Example | Output |
|---|---|---|
| Find Sathi | Find people interested in photography and hiking | Ranked public profiles; mutual connection requests |
| Local activities | Morning walk at 6 AM, cycling, coffee, sports | Ranked activities and approved group membership |
| Trip sharing | Weekend hike or sightseeing trip | Trip group, itinerary and private coordination |
| Planned ride sharing | Offer two seats from Koteshwor to Baneshwor | Compatible ride offers and approved seat reservations |
| Communication | Discuss a meeting point after approval | Private direct and activity group chat |
| Safety and administration | Report an account or misleading activity | Moderation, suspension and audit history |
| Shared expenses (secondary) | Split a group outing's transport cost | Recorded balances and suggested settlements, not payments |

### 1.2 Scope decisions

- Start in Kathmandu Valley with administrator-maintained public meeting locations and common destinations. No need to import all Nepal road data.
- Adult users only (18+ by self-declaration); email verification is not identity verification. Public profiles do not reveal exact addresses, dates of birth, phone numbers or private availability schedules.
- Ride-sharing means prearranged carpool coordination, not on-demand taxis. Start with free rides; any optional expense contribution for a pilot requires regulatory/supervisor review. No commissions or online payments.
- The initial ride model reserves a seat for the entire ride even when a passenger boards at an intermediate stop. This deliberately sacrifices some utilization to simplify concurrency and booking. Segment reuse can be a later extension, not an MVP promise.
- Walks use dated activities; a repeated walk can be duplicated into a new activity, not an unlimited recurring group with ambiguous membership.
- Travel activities can have multiple itinerary stops; neither matching nor an itinerary guarantees trail safety, actual road distance or transport availability.
- No live GPS, emergency dispatch, identity-document uploads, biometric checks, AI chatbots, payment gateways, video calls, native apps or unrestricted public chat in the MVP.
- A user can be a host, driver, passenger, participant or friend without a separate permanent account type. Administrators are a distinct identity class and cannot participate using their admin account.

### 1.3 Reality check

The database starts small, but useful matching depends on people posting real activities in overlapping areas and times. A successful demonstration with seeded accounts does not prove demand, friendship compatibility, trustworthiness or safety. Test a small consenting campus community before claiming practical effectiveness. No scientific validation of the proposed compatibility weights is assumed. The platform must never imply that a compatibility score or email verification is a safety guarantee. For a real ride-sharing launch, verify applicable Nepal/provincial transport, privacy and other legal requirements; this blueprint is not a legal review.

## 2. Architecture and reuse of the consultancy codebase

### 2.1 Technical decisions

| Layer | Decision |
|---|---|
| Backend | One Laravel application, modular services and policies |
| Frontend | Vue 3 + Inertia + Vite; public/user and admin layouts separated |
| JSON endpoints | Versioned, same-origin `/api/v1/...` routes using Laravel session and CSRF middleware |
| Authentication | Distinct session guards `web` and `admin`, separate providers and password brokers |
| Database | MySQL 8+ / InnoDB, UTF-8 (`utf8mb4`), transactions, foreign keys |
| Real-time | Reverb + Echo, private channels, database queue initially |
| UI | Reuse authorized consultancy Vue components; adapt Tailwind tokens and layouts |
| Testing | Pest or PHPUnit (follow consultancy conventions), MySQL integration tests; Vue component/E2E tests |
| Time | Persist UTC; display Asia/Kathmandu by default |
| Deployment | One origin and one app for the MVP, HTTPS, managed queue/Reverb processes |

Pin Laravel/PHP/Node/Vue versions **after inspecting** the consultancy repositories' `composer.json`, lockfiles and `package.json`; do not blindly upgrade them. A clean app using the supported versions is preferred over copying all consultancy tables and business logic. The Laravel Vue starter kit is a fallback if the existing code cannot be reused. The design below assumes same-origin Inertia and session cookies, not JWT stored in localStorage, not a standalone mobile API, and not a mixed Sanctum guard that accepts either account class.

```mermaid
flowchart TD
  P[Public Vue pages] --> L[Laravel web routes]
  U[User Vue portal] --> W[web guard + CSRF + user policies]
  A[Admin Vue portal] --> G[admin guard + MFA + permissions]
  W --> S[Domain services]
  G --> S
  L --> S
  S --> D[(MySQL)]
  S --> Q[Queue jobs / after-commit events]
  Q --> R[Reverb private channels]
  R --> U
```

### 2.2 Consultancy reuse protocol — do this before writing migrations

The provided `App\Models\AdminUser\AdminUser` excerpt shows an established Eloquent model, custom role trait, soft deletes, upload helper, notification identity, casts and Spatie activity logging. It also contains consultancy-specific fields and relationships. **Only the excerpt was supplied; the full consultancy web/admin repositories, authentication controllers, templates and migrations were not available for inspection.** The developer implementing this blueprint must locate and inspect both authorized codebases before copying. This document does not assert that their MFA, password reset or authorization code is correct or compatible.

| Existing area to locate | Reuse plan | Mandatory changes / verification |
|---|---|---|
| `app/Models/AdminUser/AdminUser.php` | Preserve namespace, model conventions, activity log approach, name accessor | Remove branch, bank, applicant, consultancy relationships; hide MFA secrets; use one login timestamp |
| Public `User` model and migrations | Adapt identity conventions | Separate `users` from `admin_users`; no `user_type=admin` escape hatch |
| `config/auth.php`, route groups, middleware | Adapt separate guards, providers and password brokers | Inspect guard names, CSRF, session handling, permission guards and cross-portal leakage |
| Login, logout, MFA controllers/services | Reuse if secure and version-compatible | Guard-specific challenge, pending state, secret encryption, replay limits, mandatory admin MFA |
| Forgot/reset/change password | Reuse validation, broker, email templates | Separate reset tables, URL names, expiry, credential revocation; test same email in both identities |
| Email verification and notifications | Reuse email layout, queue infrastructure | Explicit recipient identity and guard; distinct signed routes |
| Admin roles/permissions and `HasRoles` | Reuse one audited RBAC implementation | No duplicate role systems; restrict permissions by guard; test escalation |
| `UploadPathTrait`, image utilities | Reuse naming/storage conventions if safe | Server-generated path; avatar-only MVP; image validation; no public private-files path |
| `LogsActivity`, audit templates | Reuse safe allowlists | Never log credentials, recovery codes, reset tokens, message bodies or unnecessary private data |
| Admin sidebar, tables, forms, filters, modals, toasts | Copy authorized Vue components, styles and layouts | Change menu, routes, permission gates, branding; remove consultancy API assumptions |
| Public web layouts, auth forms, settings, profile | Copy authorized templates and base components | New activity cards, trip/ride forms, chat and matching explanations |
| Tests, linting, response helpers, pagination | Reuse standards if compatible | Rewrite fixtures for SathiConnect; test all critical authorization paths |

Do not copy production databases, `.env`, secrets, API keys, personal information, client branding or proprietary assets without permission. Obtain code-owner and supervisor approval; retain required notices and record provenance and original work in `docs/reuse-register.md` (source repo/path, commit, destination, license/permission, changes, tests). If reuse is forbidden, recreate the interface/behavior from requirements using the official starter kit; do not copy restricted code.

### 2.3 Suggested project structure

Adapt casing and conventions to the actual consultancy project once inspected. The following is a reference structure, not a claim about existing files.

```text
app/
  Models/
    AdminUser/AdminUser.php
    User/User.php
    User/Profile.php
    User/Availability.php
    Catalog/{Location,Interest,ActivityCategory}.php
    Activity/{Activity,ActivityMember,JoinRequest,ItineraryStop}.php
    Ride/{Ride,RideStop,RideReservation}.php
    Social/{Connection,Block}.php
    Chat/{Conversation,ConversationMember,Message}.php
    Safety/{Report,ModerationAction,Review}.php
    Expense/{Expense,ExpenseShare,Settlement}.php
  Http/
    Controllers/
      Web/                           # Inertia page controllers
      Api/V1/Public/
      Api/V1/User/{Auth,Profile,Activity,Ride,Social,Chat,Safety,Expense}/
      Api/V1/Admin/{Auth,Dashboard,Catalog,User,Moderation,Access}/
    Requests/{User,Admin}/            # Form Requests
    Resources/{User,Admin}/           # Explicit response allowlists
    Middleware/                     # active, MFA, guard/version checks
  Services/
    Auth/{UserAuthService,AdminAuthService,MfaService}.php
    Activity/{ActivityService,MembershipService}.php
    Ride/{RideService,ReservationService}.php
    Matching/{InterestSimilarity,GeoDistance,TimeOverlap,RouteMatcher,CompatibilityScorer,RecommendationService}.php
    Chat/ChatService.php
    Safety/ModerationService.php
    Expense/DebtSettlementService.php
  Policies/
  Events/
  Jobs/
  Notifications/
  Providers/
config/{auth,session,matching,broadcasting}.php
routes/
  web.php                            # public and portal page routes
  user.php                           # user JSON routes loaded under web middleware
  admin.php                          # admin JSON routes loaded under web middleware
  channels.php
  console.php
resources/js/
  Layouts/{PublicLayout,UserLayout,AdminLayout,AuthLayout}.vue
  Pages/{Public,User,Admin}/
  Components/{Shared,Forms,Activity,Ride,Chat,Admin}/
  Composables/{useApi,useAuth,useMatching,useChat}.ts
  types/
  lib/
database/{migrations,factories,seeders}/
tests/{Unit,Feature,Integration}/
docs/{reuse-register,api-contract,erd,algorithm-evaluation,security-checklist}.md
```

Controllers should parse requests and invoke services; services own business rules and transactions; policies enforce resource access; API resources decide which fields are returned. Algorithms are pure PHP components with deterministic tests, not embedded in Vue. Vue owns presentation only. Avoid unnecessary repository abstractions for ordinary Eloquent operations.

---

# Phase 1 — Database schema, migrations, models and seeders (first implementation phase)

**Goal:** Establish the entire target relational model before feature development. Build core migrations now in dependency order; the optional expense module is isolated in its own final migration batch and may be omitted explicitly if cut from scope. Later phases use these tables, adding forward-only migrations for actual changes. Do not develop portal screens before identity, relationships and migration tests are stable.

## 3. Database conventions

Notation used throughout:

- `id`: `BIGINT UNSIGNED` primary key, auto-increment, unless stated otherwise. Every exposed ID still requires a policy; it is not a secret.
- `fk(table)`: `BIGINT UNSIGNED` foreign key, not null unless marked `?`; `?` means nullable. `UQ` = unique constraint; `IDX` = index.
- `str(n)` = `VARCHAR(n)`; `text` = `TEXT`; `enc` = `TEXT` or `LONGTEXT` with application encryption; `bool` = non-null boolean; `dt` = UTC datetime; `date` = calendar date; `uint` = unsigned integer; `money` = integer minor units (paisa, `BIGINT` signed or unsigned as noted). Never use floating-point money.
- Unless explicitly excepted, all domain tables below contain `id`, `created_at` and `updated_at`. Set timestamps server-side; use Laravel `timestamps()`; do not accept them from clients.
- `deleted_at` soft deletes only on specified records. Do not soft-delete pivots merely to preserve history: use explicit state and timestamps. `is_active` is a boolean for accounts/catalogs where meaningful, not an arbitrary column on every record. A cancelled activity, blocked relationship or rejected request is represented by its own status, not a generic `is_active`.
- Defaults: booleans explicitly specified, status strings validated via backed PHP enums and DB checks when practical; time intervals have `end > start`; capacity and prices are nonnegative. Keep one authoritative source for each fact.
- Normalize emails and usernames before persistence (trim and lowercase); store unique normalized values per identity table. Emails may be the same across tables, but never across two active or soft-deleted rows of the same table. No automatic account reuse on soft deletion.
- Foreign key deletion policy: restrict deletion of identities and referenced historical records; cascade pure disposable pivots only on explicitly authorized hard deletion; use nullable FK + `SET NULL` when the reference is nonessential. Archive rather than hard-delete active business records. Account erasure/anonymization is a separate reviewed retention process.
- Keep `created_by_admin_user_id`, `updated_by_admin_user_id` only on catalog/config entities when useful; nullable for seeds. For user-owned activities `host_user_id` is the source of ownership. For audit events use typed actor references, not ambiguous numeric `user_id`.
- Apply unique and composite indexes in migrations, not merely Form Requests. Document rules requiring transactional services (capacity, canonical pairs, cross-table membership, route ordering).
- Example definitions below use shorthand; create real Laravel migration classes with `up()`/`down()`, types and explicit foreign keys. MySQL is the acceptance environment, not SQLite alone.

## 4. Migration group 1A — separate identity and security tables

### 4.1 `users` — public/user portal identity

| Column | Type / default | Notes |
|---|---|---|
| id | PK | Public account identifier |
| first_name | str(80) | Required |
| middle_name | str(80)? | Optional |
| last_name | str(80) | Required |
| username | str(50), UQ | Normalized public handle |
| email | str(254), UQ | Private login identifier |
| email_verified_at | dt? | Laravel verification |
| mobile | str(32)? | Optional and private; not verified by default |
| password | str(255) | Hash only |
| image | str(255)? | Storage path, never external URL supplied by client |
| is_active | bool = true | Suspended or closed accounts cannot authenticate |
| is_mfa_enabled | bool = false | True only after TOTP confirmation |
| mfa_secret_code | enc? | Encrypted TOTP secret, never returned |
| mfa_recovery_codes | enc? | Encrypted serialized recovery-code data, one-use |
| mfa_confirmed_at | dt? | MFA enrollment completed |
| last_mfa_counter | unsigned BIGINT? | Last accepted TOTP step; prevent replay |
| password_changed_at | dt? | Credential change timestamp |
| auth_version | uint = 1 | Session revocation counter |
| last_login_at | dt? | Fully authenticated successful login |
| last_seen_at | dt? | Throttle writes (e.g. every 5 min) |
| remember_token | str(100)? | Laravel token; remember-me optional for users |
| created_at / updated_at | dt | Standard timestamps |
| deleted_at | dt? | SoftDeletes |

`IDX(is_active, deleted_at)`; no `role=admin`, no `user_type` accepted from user registration. Do not store public verification badges based on an email or a mobile number alone.

### 4.2 `admin_users` — administrator identity (separate table/model)

Use the same identity/security columns and defaults as `users` above, **except**:

| Column / rule | Definition |
|---|---|
| id | Independent PK sequence; admin #1 is not user #1 |
| is_active | bool = true; only explicitly provisioned staff |
| is_mfa_enabled | bool = false at provisioning; admin portal access requires true after enrollment |
| remember_token | nullable for model compatibility; disable admin remember-me |
| created_by_admin_user_id | fk(admin_users)?; null for initial super-admin |
| updated_by_admin_user_id | fk(admin_users)? |
| mobile | optional private staff contact |
| permissions | via RBAC tables, not a client-supplied `access_type` |

Admin registration is disabled publicly. Bootstrap the first super-admin with a protected CLI command; no default passwords in seeders. Admins set a password through a short-lived invitation/reset link and enroll MFA before accessing privileged routes. An initial admin's email is explicitly verified by trusted provisioning or signed verification flow.

Remove consultancy-only fields (`old_id`, branch and banking fields, applicant/education/payment relationships, email mailbox access) unless a documented requirement arises. Use `last_login_at` instead of duplicate `last_logged_in`, `last_login`, `last_login_at`. Do **not** persist `mfa_authentication_image`; generate an enrollment QR on demand in an authenticated no-cache response. `is_email_authentication_enabled` and email OTP are not included by default; email verification is not a second factor. Add email authentication only if explicitly required and safely designed, not copied blindly.

### 4.3 Supporting security tables

| Table | Columns beyond shared id/timestamps | Constraints / purpose |
|---|---|---|
| `password_reset_tokens` | `email str(254) PK`, `token str(255)`, `created_at dt?` | Framework shape; no id or updated_at; public broker only; hashed token |
| `admin_password_reset_tokens` | Same as public reset table | Independent admin broker, even if same email |
| `sessions` | `id str(255) PK`, `user_id unsigned BIGINT?`, `ip_address str(45)?`, `user_agent text?`, `payload longtext`, `last_activity uint` | Framework session shape; no domain timestamps; `IDX(user_id)`, `IDX(last_activity)`; user_id is diagnostic only, not an admin FK or revocation mechanism |
| `admin_roles` | `name str(80) UQ`, `description str(255)?`, `is_active bool=true` | Role catalog; use package-native names instead if approved reuse maps them |
| `admin_permissions` | `name str(100) UQ`, `description str(255)?` | Server-defined capabilities |
| `admin_role_user` | `admin_user_id fk(admin_users)`, `admin_role_id fk(admin_roles)`, `assigned_by_admin_user_id fk(admin_users)?` | `UQ(admin_user_id,admin_role_id)` |
| `admin_permission_role` | `admin_role_id fk(admin_roles)`, `admin_permission_id fk(admin_permissions)` | `UQ(admin_role_id,admin_permission_id)` |
| `audit_logs` | `actor_user_id fk(users)?`, `actor_admin_user_id fk(admin_users)?`, `action str(100)`, `subject_type str(80)?`, `subject_id unsigned BIGINT?`, `safe_changes json?`, `request_id str(64)?`, `occurred_at dt` | At most one actor (both null for system); IDX actor/time and action/time; append-only; no sensitive data |

RBAC design is a reference alternative: if the consultancy uses Spatie Permission or an existing custom role implementation, use that one schema with admin guard isolation and document the exact table-name mapping rather than maintaining the four proposed RBAC tables alongside it. Similarly, use either Spatie Activitylog's existing `activity_log` with safe morph aliases (`admin`, `user`) and explicit actor identity or `audit_logs`, not both for the same event. Framework/package migrations use their native shapes. Add cache/jobs/failed_jobs/job_batches as required using migrations provided by the chosen Laravel version; do not duplicate generated migrations.

### 4.4 Example admin migration and auth model pattern

The snippet illustrates the proposed core columns. Use the complete field dictionary above to implement the migrations; it is not a ready-to-run complete migration set.

```php
Schema::create('admin_users', function (Blueprint $table) {
    $table->id();
    $table->string('first_name', 80);
    $table->string('middle_name', 80)->nullable();
    $table->string('last_name', 80);
    $table->string('username', 50)->unique();
    $table->string('email', 254)->unique();
    $table->timestamp('email_verified_at')->nullable();
    $table->string('mobile', 32)->nullable();
    $table->string('password');
    $table->string('image')->nullable();
    $table->boolean('is_active')->default(true);
    $table->boolean('is_mfa_enabled')->default(false);
    $table->text('mfa_secret_code')->nullable();
    $table->text('mfa_recovery_codes')->nullable();
    $table->timestamp('mfa_confirmed_at')->nullable();
    $table->unsignedBigInteger('last_mfa_counter')->nullable();
    $table->timestamp('password_changed_at')->nullable();
    $table->unsignedInteger('auth_version')->default(1);
    $table->timestamp('last_login_at')->nullable();
    $table->timestamp('last_seen_at')->nullable();
    $table->rememberToken();
    $table->foreignId('created_by_admin_user_id')->nullable()
        ->constrained('admin_users')->restrictOnDelete();
    $table->foreignId('updated_by_admin_user_id')->nullable()
        ->constrained('admin_users')->restrictOnDelete();
    $table->timestamps();
    $table->softDeletes();
    $table->index(['is_active', 'deleted_at']);
});
```

For the public `users` migration use the same identity fields without the two admin audit FKs. Never create an extra default `users` migration on top of this one. Adapt the following model pattern for each identity; use the actual existing namespace and traits only after inspection.

```php
namespace App\Models\AdminUser;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class AdminUser extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, SoftDeletes, Notifiable;

    protected $table = 'admin_users';

    // Never accept password, activation, MFA, permissions or auth_version
    // from generic profile update payloads. Auth services set them explicitly.
    protected $fillable = ['first_name', 'middle_name', 'last_name', 'username', 'mobile', 'image'];

    protected $hidden = [
        'password', 'remember_token', 'mfa_secret_code', 'mfa_recovery_codes',
        'last_mfa_counter', 'auth_version',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_mfa_enabled' => 'boolean',
        'password' => 'hashed',
        'mfa_secret_code' => 'encrypted',
        'mfa_recovery_codes' => 'encrypted:array',
        'email_verified_at' => 'datetime',
        'mfa_confirmed_at' => 'datetime',
        'password_changed_at' => 'datetime',
        'last_login_at' => 'datetime',
        'last_seen_at' => 'datetime',
    ];

    public function getFullNameAttribute(): string
    {
        return implode(' ', array_filter([$this->first_name, $this->middle_name, $this->last_name]));
    }
}
```

`password` must go through the designated auth service and Laravel hashing; confirm `hashed` cast availability for the pinned version. Use model setters with explicit field assignments, not `forceFill($request->all())`. If the existing project uses Fortify column conventions (`two_factor_secret`, etc.), either map those names deliberately in schema and service or use the above custom naming; never create two competing MFA states. Override notification URLs for each guard. `$hidden` is defense in depth, not a substitute for explicit API Resources. Add the audited roles and activity logging traits from the consultancy only when configured and tested. If MFA is handled by a compatible existing package, use its native encryption and state format rather than double-encrypting secrets.

## 5. Migration group 1B — catalog and user profile

| Table | Columns beyond shared id/timestamps | Constraints / indexes |
|---|---|---|
| `locations` | `name str(120)`, `slug str(150)`, `district str(100)`, `latitude DECIMAL(9,6)`, `longitude DECIMAL(9,6)`, `is_active bool=true`, `created_by_admin_user_id fk(admin_users)?`, `updated_by_admin_user_id fk(admin_users)?` | UQ slug; IDX active/district; lat [-90,90], lon [-180,180]; public places only |
| `interests` | `name str(80)`, `slug str(100)`, `is_active bool=true`, `created_by_admin_user_id fk(admin_users)?`, `updated_by_admin_user_id fk(admin_users)?` | UQ slug |
| `activity_categories` | `name str(80)`, `slug str(100)`, `kind str(20)` (`local`, `trip`, `ride`), `is_active bool=true`, `created_by_admin_user_id fk(admin_users)?`, `updated_by_admin_user_id fk(admin_users)?` | UQ slug; IDX kind/active; kind immutable once used |
| `profiles` | `user_id fk(users)`, `bio str(500)?`, `location_id fk(locations)?`, `timezone str(64)='Asia/Kathmandu'`, `adult_confirmed_at dt?`, `experience_level str(20)?` (beginner/intermediate/advanced), `discovery_enabled bool=false`, `show_area bool=false`, `preferred_radius_km DECIMAL(5,2)=3`, `budget_max_minor money?`, `currency str(3)='NPR'` | UQ user; IDX location/discovery; radius >0 and <=50; adult confirmation required for participation |
| `user_interests` | `user_id fk(users)`, `interest_id fk(interests)` | UQ user/interest; reverse IDX interest/user |
| `user_category_preferences` | `user_id fk(users)`, `activity_category_id fk(activity_categories)` | UQ user/category; reverse IDX category/user |
| `availabilities` | `user_id fk(users)`, `starts_at dt`, `ends_at dt` | IDX user/start/end; no overlaps per user; absolute intervals for MVP; private |
| `matching_settings` | `version uint`, `mode str(20)` (friend/local/trip/ride), `weights json`, `thresholds json`, `is_active bool=false`, `created_by_admin_user_id fk(admin_users)?` | UQ mode/version; one current version per mode enforced by locked activation transaction; immutable after creation except activation |

Set `discovery_enabled=false` by default and ask users to opt in; enabling is separate from public activity publication. Match preference dates are explicit UTC intervals, displayed in local time; support creating multiple intervals at once for a week's schedule without recurrence complexity. Validate non-overlap by locking the owner and checking intervals. Missing preferences are unknown, not fabricated matches. Do not publish raw availability or budget preference fields in public profile responses.

## 6. Migration group 1C — activity and ride tables

| Table | Columns beyond shared id/timestamps | Constraints / indexes |
|---|---|---|
| `activities` | `host_user_id fk(users)`, `activity_category_id fk(activity_categories)`, `title str(150)`, `description text`, `meeting_location_id fk(locations)`, `destination_location_id fk(locations)?`, `starts_at dt`, `ends_at dt`, `capacity uint`, `estimated_cost_minor money?`, `currency str(3)='NPR'`, `experience_required str(20)?`, `status str(20)='draft'`, `published_at dt?`, `cancelled_at dt?`, `completed_at dt?`, `deleted_at dt?` | IDX status/category/start; IDX host/status; capacity counts host + accepted members; valid states below |
| `activity_interests` | `activity_id fk(activities)`, `interest_id fk(interests)` | UQ activity/interest; reverse IDX interest/activity |
| `itinerary_stops` | `activity_id fk(activities)`, `location_id fk(locations)`, `position uint`, `planned_at dt?`, `notes str(500)?` | UQ activity/position; only local/trip if useful; not ride route |
| `join_requests` | `activity_id fk(activities)`, `requester_user_id fk(users)`, `status str(20)='pending'`, `message str(300)?`, `decided_by_user_id fk(users)?`, `decided_at dt?` | UQ activity/requester; IDX activity/status; cancelled/rejected requests may be resubmitted before start under throttling |
| `activity_members` | `activity_id fk(activities)`, `user_id fk(users)`, `role str(16)` (`host`,`participant`), `status str(16)='active'`, `joined_at dt`, `left_at dt?` | UQ activity/user; IDX activity/status; IDX user/status; exactly one host enforced in create service |
| `rides` | `activity_id fk(activities)`, `vehicle_type str(20)` (car/van; restrict as appropriate), `passenger_seats uint`, `contribution_minor money=0`, `notes str(300)?` | UQ activity (1:1); capacity=passenger_seats+1; seats exclude driver; no full plate/ID document storage |
| `ride_stops` | `ride_id fk(rides)`, `location_id fk(locations)`, `position uint`, `estimated_at dt` | UQ ride/position and ride/location for MVP; IDX location/ride; position contiguous from 0, times increasing, first/last match activity endpoints |
| `ride_reservations` | `ride_id fk(rides)`, `join_request_id fk(join_requests)`, `passenger_user_id fk(users)`, `pickup_ride_stop_id fk(ride_stops)`, `dropoff_ride_stop_id fk(ride_stops)`, `requested_pickup_from dt`, `requested_pickup_to dt`, `status str(20)='pending'`, `confirmed_at dt?`, `cancelled_at dt?` | UQ join_request; UQ ride/passenger; IDX ride/status; both stops belong to ride, pickup position < dropoff, requested_pickup_to >= requested_pickup_from; one seat/request |

**Ride-specific source of truth:** `activities` contains general ownership, dates and status. For ride categories, `rides` and ordered `ride_stops` are required before publication. Seat occupancy is the number of confirmed `ride_reservations`; `activity_members` mirrors accepted participants for chat and group features. Approve/cancel all corresponding records in the same transaction. A ride must not use the generic activity acceptance path without the reservation logic. Ride stop times are provider estimates, not GPS predictions. Limit rides to 2–10 stops and 1–6 passenger seats for the MVP; do not alter confirmed pickup/dropoff rows in place.

**Lifecycle:** `draft -> published -> completed` or `cancelled`; `published -> cancelled` allowed; `draft -> cancelled` allowed. Full groups remain published with computed availability=0; do not maintain a separate `is_full` flag. Only owners can publish, update or cancel. After the first acceptance, lock category, times, route, capacity reductions and material eligibility changes; cancel and repost if essential changes are needed. Completion only after end time; after completion, roster frozen. Members can leave before start, with appropriate notifications. A member's departure does not delete historical messages. Enforce start time and limits in services, not just UI.

Join request states `pending`, `accepted`, `rejected`, `cancelled`; approved departure changes request to cancelled and membership to left before start. Group membership states `active`, `left`, `removed`; an owner cannot leave their own activity. To resubmit a rejected/cancelled request, reset same row after validation, preserve audit event history; no duplicates. Confirmed rides never exceed passenger seats. Host approval is not a payment or transport guarantee.

## 7. Migration group 1D — social, messaging and notification data

| Table | Columns beyond shared id/timestamps | Constraints / indexes |
|---|---|---|
| `connections` | `user_low_id fk(users)`, `user_high_id fk(users)`, `requested_by_user_id fk(users)`, `status str(20)='pending'`, `responded_at dt?` | UQ low/high; low<high; requester one endpoint; IDX high/status and low/status; states pending/accepted/rejected/cancelled/disconnected |
| `blocks` | `blocker_user_id fk(users)`, `blocked_user_id fk(users)` | UQ blocker/blocked; reverse IDX; no self-block; delete row on unblock, audit event retained |
| `conversations` | `kind str(16)` (`direct`,`activity`), `connection_id fk(connections)?`, `activity_id fk(activities)?`, `last_message_at dt?`, `closed_at dt?` | UQ connection, UQ activity; exactly one parent based on kind |
| `conversation_members` | `conversation_id fk(conversations)`, `user_id fk(users)`, `joined_at dt`, `left_at dt?`, `last_read_message_id fk(messages)?` | UQ conversation/user; IDX user/left; add last_read FK after messages migration; pointer must belong to same conversation |
| `messages` | `conversation_id fk(conversations)`, `sender_user_id fk(users)`, `client_message_id CHAR(36)`, `body text`, `deleted_at dt?` | UQ sender/client_message_id; IDX conversation/id; plain text, max 2000 chars; no attachments in MVP |
| `notifications` | Laravel native: UUID PK, `type str`, `notifiable_type str`, `notifiable_id unsigned BIGINT`, `data text`, `read_at dt?`, `created_at`, `updated_at` | Use stable morph aliases `user` and `admin`; IDX morph pair/read; never confuse identical integer IDs |

Direct conversation only when connection accepted; no self-connection. On acceptance, create/reopen one conversation and membership for both. Group conversation created when activity is published; host is member; accepted participants added transactionally. New/rejoining members see messages from their latest `joined_at` onward; members who leave lose access immediately. Completed group chat read-only for retained members; cancelled group chat closed. Direct conversations close on disconnect/block; reopening requires a new mutual acceptance and updates membership access window. Messages remain for authorized moderation/retention, not indefinitely public.

Block policy: exclude both sides from recommendations, deny new direct messages, requests and joining any group containing the blocked pair at acceptance time. Blocking during a shared active group does not secretly remove another user: hide blocked authors' message bodies from each other via server-filtered delivery and history, prevent direct contact, offer leave/report actions. Host/participant conflict may require moderation. Never rely on client hiding alone. Use per-recipient private channels for message events (see Phase 6), not a single raw-message group broadcast that would leak across blocks.

## 8. Migration group 1E — moderation, reviews and safety

| Table | Columns beyond shared id/timestamps | Constraints / indexes |
|---|---|---|
| `reports` | `reporter_user_id fk(users)`, `reported_user_id fk(users)?`, `activity_id fk(activities)?`, `message_id fk(messages)?`, `reason_code str(40)`, `details str(1000)?`, `status str(20)='open'`, `assigned_admin_user_id fk(admin_users)?`, `resolved_at dt?` | Exactly one target; IDX status/created_at, assignee/status; restrict message reports to authorized recipients at report time |
| `moderation_actions` | `report_id fk(reports)?`, `admin_user_id fk(admin_users)`, `target_user_id fk(users)?`, `target_activity_id fk(activities)?`, `action str(40)`, `reason str(500)`, `previous_state str(40)?`, `new_state str(40)?`, `occurred_at dt` | Exactly one affected target; append-only; IDX target/time; actions audited |
| `reviews` | `activity_id fk(activities)`, `reviewer_user_id fk(users)`, `reviewee_user_id fk(users)`, `rating TINYINT UNSIGNED`, `comment str(500)?`, `status str(20)='visible'`, `moderated_by_admin_user_id fk(admin_users)?` | UQ activity/reviewer/reviewee; rating 1–5; no self-review; IDX reviewee/status; both completed participants |

Reviews represent participant feedback, not verified safety or friendship quality; never incorporate them into eligibility or label a user as safe. Allow one review per reviewer/reviewee/activity. Hide reviews through moderation with an audit trail. Reports are private to authorized admins and reporter status only; reported users cannot retrieve reporter identity or confidential details. Admin access to reported message context must be narrowly scoped and logged; no general-purpose private chat browsing.

## 9. Migration group 1F — optional expense module

| Table | Columns beyond shared id/timestamps | Constraints / indexes |
|---|---|---|
| `expenses` | `activity_id fk(activities)`, `paid_by_user_id fk(users)`, `created_by_user_id fk(users)`, `title str(120)`, `amount_minor money`, `currency str(3)='NPR'`, `incurred_at dt`, `status str(16)='active'`, `voided_at dt?` | IDX activity/status; positive amount; payer and creator eligible members |
| `expense_shares` | `expense_id fk(expenses)`, `user_id fk(users)`, `amount_minor money` | UQ expense/user; sum = expense amount; nonnegative; transactionally enforced |
| `settlements` | `activity_id fk(activities)`, `from_user_id fk(users)`, `to_user_id fk(users)`, `amount_minor money`, `status str(16)='proposed'`, `confirmed_at dt?`, `cancelled_at dt?` | IDX activity/status; no self-payment; positive amount; payer proposes, receiver confirms; confirmed amount counted once |

No payment processing. Shared costs are records and suggestions only. Use integer paisa, single currency and deterministic remainder distribution. Do not record expenses for a blocked or departed user without consent; MVP only retained members of completed/active trip groups may participate. To keep accounting stable, freeze the expense ledger once a settlement is proposed; only confirmed settlements affect balances. Cancel a proposal before generating a new settlement if needed. If expenses are cut from scope, omit these tables/endpoints/pages and do not count the settlement method as implemented.

## 10. Relationships / ERD

```mermaid
erDiagram
    ADMIN_USERS ||--o{ ADMIN_ROLE_USER : receives
    ADMIN_ROLES ||--o{ ADMIN_ROLE_USER : assigned
    ADMIN_ROLES ||--o{ ADMIN_PERMISSION_ROLE : includes
    ADMIN_PERMISSIONS ||--o{ ADMIN_PERMISSION_ROLE : grants
    USERS ||--o| PROFILES : owns
    LOCATIONS ||--o{ PROFILES : area
    USERS ||--o{ USER_INTERESTS : selects
    INTERESTS ||--o{ USER_INTERESTS : selected
    USERS ||--o{ USER_CATEGORY_PREFERENCES : prefers
    ACTIVITY_CATEGORIES ||--o{ USER_CATEGORY_PREFERENCES : preferred
    USERS ||--o{ AVAILABILITIES : sets
    USERS ||--o{ ACTIVITIES : hosts
    ACTIVITY_CATEGORIES ||--o{ ACTIVITIES : categorizes
    LOCATIONS ||--o{ ACTIVITIES : meeting_area
    ACTIVITIES ||--o{ ACTIVITY_INTERESTS : tagged
    INTERESTS ||--o{ ACTIVITY_INTERESTS : tag
    ACTIVITIES ||--o{ ITINERARY_STOPS : plans
    LOCATIONS ||--o{ ITINERARY_STOPS : stop
    ACTIVITIES ||--o{ JOIN_REQUESTS : receives
    USERS ||--o{ JOIN_REQUESTS : requests
    ACTIVITIES ||--o{ ACTIVITY_MEMBERS : includes
    USERS ||--o{ ACTIVITY_MEMBERS : joins
    ACTIVITIES ||--o| RIDES : extends
    RIDES ||--o{ RIDE_STOPS : orders
    LOCATIONS ||--o{ RIDE_STOPS : locates
    RIDES ||--o{ RIDE_RESERVATIONS : reserves
    JOIN_REQUESTS ||--o| RIDE_RESERVATIONS : extends
    USERS ||--o{ RIDE_RESERVATIONS : passenger
    RIDE_STOPS ||--o{ RIDE_RESERVATIONS : pickup
    RIDE_STOPS ||--o{ RIDE_RESERVATIONS : dropoff
    USERS ||--o{ CONNECTIONS : endpoint
    USERS ||--o{ BLOCKS : endpoint
    CONNECTIONS ||--o| CONVERSATIONS : direct
    ACTIVITIES ||--o| CONVERSATIONS : group
    CONVERSATIONS ||--o{ CONVERSATION_MEMBERS : authorizes
    USERS ||--o{ CONVERSATION_MEMBERS : joins
    CONVERSATIONS ||--o{ MESSAGES : contains
    USERS ||--o{ MESSAGES : sends
    USERS ||--o{ REPORTS : files
    ADMIN_USERS ||--o{ REPORTS : handles
    ADMIN_USERS ||--o{ MODERATION_ACTIONS : performs
    ACTIVITIES ||--o{ REVIEWS : context
    USERS ||--o{ REVIEWS : writes
    ACTIVITIES ||--o{ EXPENSES : records
    EXPENSES ||--o{ EXPENSE_SHARES : splits
    USERS ||--o{ EXPENSE_SHARES : owes
    ACTIVITIES ||--o{ SETTLEMENTS : settles
```

The diagram omits some secondary actor/target relationships for readability. The table dictionary is authoritative. `users` and `admin_users` are never interchangeable, even if both have numeric ID 1. For Eloquent use `hasOne`, `hasMany`, `belongsTo` and `belongsToMany` with explicit foreign keys; canonical connection endpoints and role-based actor associations use named relationships. Seed framework morph mappings before using notifications/audit logs. Never use a generic `User::find($adminId)`.

## 11. Migration order and initial data

| Batch | Order | Deliverable |
|---|---|---|
| 1A | users, admin_users, reset tables, sessions, RBAC, audit, framework infra | Authentication foundation |
| 1B | locations, interests, categories, profiles, interest/preference pivots, availabilities, matching_settings | User discovery foundation |
| 1C | activities, tags, itinerary, requests, members, rides, stops, reservations | Activity and ride domain |
| 1D | connections, blocks, conversations, conversation_members, messages, read-pointer FK, notifications | Communication foundation |
| 1E | reports, moderation_actions, reviews | Safety foundation |
| 1F | expenses, shares, settlements (optional) | Expense tracking |

For development: `php artisan migrate:fresh --seed` against a dedicated local/test DB only; never use it in production. Test `migrate`, rollback, fresh migration, seeded constraints and backup restoration. Run seeders in dependency order. Production migrations must be additive/forward-only after deployment; review destructive changes and take a tested backup.

Seed 6–8 categories (walk, hike, trip, cycling, sport, coffee/social, ride), 15 interests, 20–25 public locations, 4 versioned matching configurations, roles and permissions. Local-only demo factories: 30 fictional adults, 15 planned rides, 10 trip activities, 5 walks, 10 miscellaneous activities and representative accepted/rejected/blocked cases. Do not use real personal data. Separate demo seeders from production seeders; create the real super-admin by CLI, not a fixed seeded password.

**Phase 1 acceptance:** Clean MySQL migration and rollback succeed; all FKs and unique constraints tested; two identities can have the same email without being the same principal; no plaintext password/secret fields; ERD reviewed; model relationships and demo fixtures work. No frontend requirement in Phase 1 beyond local environment verification.

---
# Phase 2 — Backend foundation, authentication, MFA and security

**Goal:** Establish secure portal identity boundaries and working authentication flows before introducing social features. Reuse the consultancy's audited auth components where possible. Tables used: migration group 1A plus `profiles`, `notifications`.

## 12. Guard, provider and password broker configuration

Merge these keys into `config/auth.php` (not a complete replacement file):

```php
'defaults' => ['guard' => 'web', 'passwords' => 'users'],
'guards' => [
    'web' => ['driver' => 'session', 'provider' => 'users'],
    'admin' => ['driver' => 'session', 'provider' => 'admin_users'],
],
'providers' => [
    'users' => ['driver' => 'eloquent', 'model' => App\Models\User\User::class],
    'admin_users' => ['driver' => 'eloquent', 'model' => App\Models\AdminUser\AdminUser::class],
],
'passwords' => [
    'users' => [
        'provider' => 'users', 'table' => 'password_reset_tokens',
        'expire' => 60, 'throttle' => 60,
    ],
    'admins' => [
        'provider' => 'admin_users', 'table' => 'admin_password_reset_tokens',
        'expire' => 30, 'throttle' => 60,
    ],
],
```

Use explicit `Auth::guard('web')`, `Auth::guard('admin')`, `Password::broker('users')` and `Password::broker('admins')`. For endpoints below use dedicated middleware groups and ensure route model binding and policies receive the correct authenticated identity class. Do not just check `auth()->check()` or accept a role supplied in a request. If the consultancy uses a package built around a single guard (including Fortify default configuration), inspect its routes, actions and service bindings; customize or use separate audited controllers for the second guard. Do not assume duplicating route prefixes makes the package multi-guard safe.

### 12.1 Session strategy

- Same-origin deployment, single session cookie, **one authenticated portal identity at a time per browser session**. Admin and public sessions are mutually exclusive in this MVP; switch by explicitly logging out. Use separate browser profiles for simultaneous testing.
- On successful login or transition from guest into MFA pending, regenerate session ID, clear stale portal/challenge data; never carry an authenticated identity from another guard. Reject attempts to switch while the other guard is authenticated. On logout clear both guards and pending MFA state, invalidate the session and regenerate CSRF token.
- Cookies: Secure in production, HttpOnly session cookie, SameSite=Lax, host-only, HTTPS. CSRF protects all state-changing session requests. Store browser auth in cookies, not localStorage. No CORS wildcard with credentials. No personal access tokens for the MVP.
- On fully authenticated login store the guard-specific `auth_version` in session. Every protected request validates active, not deleted, matching identity class, matching version and MFA state. Password change/reset, suspension, MFA reset and sensitive permission changes increment the counter, rotate remember token and invalidate all older sessions logically. Current session is either terminated or explicitly renewed after reauthentication according to endpoint contract. Never rely on `sessions.user_id` alone to revoke admins because IDs overlap.
- User remember-me, if enabled, must still enforce a fresh MFA challenge on a remembered login for MFA-enabled users. Simplest implementation: disable remember-me in both portals until this is tested.
- Admin inactivity timeout target 20 minutes and absolute session lifetime target 8 hours; public inactivity target 120 minutes. Implement guard-specific timestamp checks, not only one shared session lifetime. Do not update last seen for every polling request.

### 12.2 MFA and password rules

Use the authorized consultancy MFA service if it passes these checks; otherwise use supported TOTP implementation and reviewed library/package, not a hand-written crypto algorithm.

1. Registration creates only a public user, hashes the password, creates a profile, and queues an email verification link. Require adult confirmation and verified email before access to matching, posting or chat. Email address verification changes are guard-specific.
2. Password login checks credentials with framework hashing, throttles attempts, and denies inactive/deleted accounts. Return a generic failure; do not reveal registered emails. Admin MFA mandatory; public MFA optional.
3. For MFA-enabled account create a short-lived server-side pending challenge (guard, account ID, auth version, expiry, attempts). Do not establish full guard authentication before second factor is accepted. Challenge expires in five minutes, attempt limit five, rate-limit by account/IP. Invalidate on cancellation or success.
4. For a newly provisioned admin with no MFA, only permit enrollment or logout using the pending first-factor session. Generate a random secret server-side; show QR once as a no-store response; require valid TOTP to confirm enrollment. For normal user enrollment require recent password confirmation. Encrypt secrets at rest and never put them in application logs, URLs or normal JSON responses.
5. TOTP verification uses a small clock-skew window (e.g. ±1 period) and stores last accepted counter atomically; reject replay. Generate recovery codes using a cryptographically secure library, store encrypted/hashed values according to the chosen service, consume each code atomically once. Display fresh recovery codes only once in a protected response; regeneration requires recent password + MFA. Admin MFA cannot be disabled by self-service. Admin reset of another account requires high permission, reauthentication and reason; never expose existing secret. Invalidate old sessions on reset.
6. After final MFA success set guard session, record `last_login_at`, regenerate session ID, and issue normal response. MFA endpoints return no full identity data while pending. `last_login_at` is not the timestamp of password-only success.
7. Password policy: 12+ characters (allow passphrases), max consistent with hashing algorithm; if bcrypt is used enforce its byte limit explicitly or choose supported Argon2id. No plaintext storage or logging. Use confirmation field, reject common passwords if an approved mechanism is available, permit password manager paste.
8. Change password requires current password and recent MFA for admins/MFA-enabled users; rotate auth version and remember token. Forgot password returns neutral success whether account exists, uses the correct broker/table and rate limits. Reset link expires, is one-time, has no external redirect, uses HTTPS in production and invalidates existing sessions. Password reset must not disable MFA. Admin enrollment/reset notifications use separate URL routes. No emailed plaintext passwords.
9. Changing email requires current password plus recent MFA where enabled, resets `email_verified_at`, revokes sessions, sends new signed verification link and old-address notification. Use signed guard-specific URLs; never mark account verified via request payload.

### 12.3 RBAC and policy matrix

| Capability | Public user | Moderator | Admin manager | Super admin |
|---|---|---|---|---|
| Public profile/activity | Own account; permitted views of others | Read public content | Read public content | Read public content |
| Host/member/ride/chat | User portal only with ownership/membership | No | No | No |
| Reports / contextual evidence | Own report status | Assigned/authorized cases | All authorized cases | All authorized cases |
| Suspend public user / remove activity | No | If explicitly permitted | Yes, with reason | Yes, with reason |
| Catalog management | No | Read | Write | Write |
| Matching configuration | No | Read if permitted | Write if permitted | Write |
| Admin account management | No | No | No by default | Yes |
| Assign roles / MFA reset for other admins | No | No | No | Yes, recent MFA |
| Audit review | No | Own case actions if permitted | Authorized logs | All allowed audit logs |
| General private chat browsing | No | No | No | No |

Permissions should be named, e.g. `users.view`, `users.suspend`, `activities.moderate`, `reports.manage`, `catalog.manage`, `matching.manage`, `admins.manage`, `roles.manage`, `audit.view`. Keep least privilege. Seed fixed permissions; disallow granting permissions not held by actor, self-escalation and disabling/deleting the last active super-admin (lock relevant rows). Admins must not log in as a user through impersonation for the MVP. Every privileged change is audited with guard-qualified actor, target, timestamp and safe reason.

### 12.4 Security requirements for all later phases

- Use Form Requests and Policies on every endpoint, including nested IDs, exports, list scopes, counts and channel authorization. Derive `user_id`, role, ownership and status from server context. Explicitly whitelist accepted fields. Protect against IDOR/BOLA and mass assignment.
- Validate strings, numeric ranges, request sizes, pagination and file types. Use Eloquent/query bindings; allowlist sort/filter names. Escape Vue text (do not render user text via `v-html`). Plain-text messages only.
- Avatar uploads: max 2 MB, actual JPEG/PNG/WebP content, no SVG or executable files, re-encode to remove metadata where possible, random storage name, access rules. Delete replaced avatar after DB commit if no references remain. No user ID scans or driver documents in MVP.
- Rate limits are initial configurable values: login 5/min per normalized identifier and IP; password reset 3/15min; verification resend 3/15min; search/recommendations 60/min; messages 30/min/user; requests 10/min/user; reports 5/hour/user. Avoid account enumeration. Return 429 and retry guidance.
- Use TLS, production debug off, protected `.env`, strong APP_KEY, no secrets in Git, dependency audit, CSP and clickjacking headers, backups, redacted structured logs, minimal private data. Key rotation and encrypted data recovery require a tested operational procedure.
- Blocked, suspended or deleted accounts must not appear in discovery or initiate new communication. Suspension revokes auth and prevents further posts/messages; transactionally cancel or hide future hosted activities, cancel future member reservations and notify affected parties; preserve historical records. If cleanup is queued, all read/write paths must immediately enforce account state. Reactivation does not resurrect cancelled activities or automatically accept old requests.
- Retention defaults for a pilot: purge stale pending challenges promptly; delete expired password tokens; keep messages for a proposed 90 days after closure unless a documented moderation hold applies; review audit/report retention with supervisor before launch. Implement documented account closure and anonymization rules; do not promise irreversible deletion while legal or moderation retention applies.

**Phase 2 acceptance:** Public registration, verification, login, admin provisioning, mandatory admin MFA, optional user MFA, recovery, password change/reset and logout pass feature tests. Cross-guard requests, same-email reset confusion, inactive users, missing MFA, forged CSRF, expired/replayed tokens and stale sessions fail safely. Only then build feature controllers.

---

# Phase 3 — API foundation, profile, catalogs and social discovery

**Goal:** Implement API conventions and real endpoints as the backend source of truth; complete public/user profile and friend matching foundations. Tables: 1A, 1B, connections, blocks, notifications. Vue pages may be stubbed until Phase 8, but Phase 2 auth screens should already be usable for integration testing.

## 13. API contract conventions (applies to every phase)

Use same-origin JSON requests with `Accept: application/json`, session cookies and CSRF header. Load `routes/user.php` and `routes/admin.php` with Laravel `web` middleware plus the appropriate explicit guard; routes are prefixed `/api/v1/user` and `/api/v1/admin`. Public JSON routes use `/api/v1/public`. Avoid unintentionally placing them in a stateless middleware stack. This is a versioned internal browser API, not a third-party public token API. Inertia page routes render Vue pages and do not duplicate business logic.

Response examples:

```json
{"data":{"id":12,"title":"Saturday hike","status":"published"}}
```

```json
{"data":[],"meta":{"current_page":1,"per_page":20,"total":0},"links":{"next":null,"prev":null}}
```

```json
{"message":"Validation failed.","code":"VALIDATION_ERROR","errors":{"starts_at":["Choose a future start time."]}}
```

- 200 OK, 201 created, 204 no content; 401 unauthenticated, 403 unauthorized, 404 unknown/hidden resource, 409 state/capacity conflict, 419 CSRF expired, 422 invalid input, 429 throttled, 500 generic error with request ID. Use Laravel-compatible validation shape. Auth challenge response is 200 with `data.next_action` (`mfa_challenge`, `mfa_enroll`, `verify_email`, `authenticated`) rather than claiming a pending user is logged in.
- Default page size 20, max 50; cursor pagination for messages, stable ordering by score/date/ID for recommendations. Filter by allowlisted categories, status and public locations. Date input ISO 8601 with offset, output UTC ISO 8601. Use integer `*_minor` fields for money and display NPR in Vue.
- IDs, status, capacity, final match scores and permissions are calculated server-side. Return only resource fields explicitly allowed for that actor. Public endpoints show platform/catalog metadata and coarse aggregate counts, not private profiles or precise meeting schedules. Authentication required to see full activity listings. Approved participants may see details needed for the activity.
- Each operation below specifies the HTTP method and path. Comma-separated methods in a row are distinct endpoints; `GET|PATCH` means both must be registered with their own validation and authorization. API operations not specified here are out of scope. Named routes must use portal-qualified names (e.g. `admin.auth.reset`).
- Inertia page routes use `/`, `/login`, `/register`, `/app/...`, `/admin/login`, `/admin/...`; authentication forms submit to the relevant JSON endpoint; redirects are frontend decisions constrained to known internal routes. Email link GET routes are handled by web controllers and verified before any state transition.

## 14. Complete authentication and public API inventory (Phase 2/3)

### 14.1 Public endpoints — prefix `/api/v1/public`

| Method | Path | Purpose / input |
|---|---|---|
| GET | `/catalog/categories` | Active categories |
| GET | `/catalog/interests` | Active interests |
| GET | `/catalog/locations` | Search active public locations (`q`, district, page) |
| GET | `/platform` | Public info and aggregate counts only |

### 14.2 Authentication endpoints — repeat for `/api/v1/user` and `/api/v1/admin` unless noted

| Method | Relative path | Access / input / behavior |
|---|---|---|
| POST | `/auth/register` | User only; names, username, email, password+confirmation, adult confirmation; no admin registration |
| POST | `/auth/login` | Guest; email, password; pending next action or session |
| POST | `/auth/mfa/challenge` | Pending session; TOTP or recovery code; complete login |
| POST | `/auth/mfa/cancel` | Pending session; clear challenge |
| POST | `/auth/logout` | Authenticated or pending; clear state |
| GET | `/auth/me` | Full guard session; own identity, flags, admin permissions if admin |
| POST | `/auth/forgot-password` | Guest; email; neutral response |
| POST | `/auth/reset-password` | Guest; email, token, password, confirmation |
| PUT | `/auth/password` | Authenticated; current password, new password, confirmation, recent MFA as applicable |
| POST | `/auth/confirm-password` | Authenticated; current password; short reauth marker |
| POST | `/auth/confirm-mfa` | Authenticated MFA account; fresh code for sensitive operations |
| POST | `/auth/email/resend` | Authenticated unverified or trusted pending admin; rate-limited |
| PUT | `/auth/email` | Authenticated; new email, password, recent MFA if enabled |
| GET | `/auth/mfa/status` | Own enabled/confirmed state; no secrets |
| POST | `/auth/mfa/enroll` | Recent reauth or pending admin; no-store one-time enrollment QR/secret |
| POST | `/auth/mfa/confirm` | Enrollment session; valid TOTP, finish enrollment; recovery codes once |
| POST | `/auth/mfa/recovery-codes/regenerate` | Recent password and MFA; one-time new codes |
| DELETE | `/auth/mfa` | User only; recent password and MFA; disable and revoke sessions |

Email link routes (not JSON endpoints): `GET /reset-password/{token}` and `GET /admin/reset-password/{token}` render portal-specific reset forms with correct email and token. `GET /email/verify/{id}/{hash}` and `GET /admin/email/verify/{id}/{hash}` are expiring signed verification routes scoped to the correct authenticated or trusted pending identity; do not accept arbitrary target IDs. `GET /email/verify` and `/admin/email/verify` show notices. No admin signup URL. For pending newly provisioned admins, verify email before MFA enrollment or mark verified only through the trusted documented provision flow.

## 15. User profile and connections API — prefix `/api/v1/user`

All endpoints below require active, verified, adult-confirmed public identity and MFA-completed session if enabled, except own profile completion which may precede adult confirmation. Onboarding must permit saving required fields; users who decline adult confirmation cannot participate.

| Method | Path | Purpose / input |
|---|---|---|
| GET | `/dashboard` | Own activity counts, pending requests, upcoming events, unread counts |
| GET | `/profile` | Own full profile and settings |
| PATCH | `/profile` | Names, username, bio, location, experience, timezone, radius, budget, adult confirmation where missing; no auth flags |
| POST | `/profile/avatar` | Multipart validated avatar |
| DELETE | `/profile/avatar` | Remove own avatar |
| PUT | `/profile/interests` | Replace own `interest_ids[]` |
| PUT | `/profile/categories` | Replace own preferred category IDs |
| PATCH | `/profile/privacy` | `discovery_enabled`, `show_area` |
| GET | `/profile/availability` | Own time intervals only |
| PUT | `/profile/availability` | Replace future availability intervals (`starts_at`, `ends_at`); max 30 at a time; lock user |
| POST | `/profile/close-account` | Recent password and MFA where enabled; close, revoke, process retention |
| GET | `/people` | Eligible opt-in users; filters location/category/q, no private fields |
| GET | `/people/{user}` | Public profile projection if visible and not blocked; limited identity |
| GET | `/recommendations/people` | Ranked eligible people, explanations, configuration version |
| GET | `/connections` | Own connections; filter status/direction |
| POST | `/connections` | `target_user_id`; canonical pair; create/resubmit pending request |
| POST | `/connections/{connection}/accept` | Only recipient, pending; creates direct chat membership transactionally |
| POST | `/connections/{connection}/reject` | Only recipient, pending |
| POST | `/connections/{connection}/cancel` | Only requester, pending |
| POST | `/connections/{connection}/disconnect` | Either endpoint of accepted connection; close conversation |
| GET | `/blocks` | Own blocked list |
| POST | `/blocks` | `target_user_id`; apply server-side exclusion and direct-chat closure |
| DELETE | `/blocks/{user}` | Remove own block; no automatic reconnection |

Use canonical pair `min(id),max(id)` for connections, retain who initiated; self-request fails. When simultaneous requests are created, one unique row survives; do not silently consider a reciprocal request consent unless you explicitly implement acceptance as a separate authorized action. Use locked state transitions and notifications after commit.

**Phase 3 acceptance:** Catalogs, profiles, privacy, availability, block/connection operations and preliminary people discovery work through JSON; hidden user fields never appear; duplicate pairs and non-owner updates fail. Phase 5 completes ranked discovery.

---

# Phase 4 — Activities, trip sharing and planned ride-sharing

**Goal:** Implement complete host-to-participant workflow, including ride stops and concurrency-safe seat reservations. Tables: migration group 1C plus conversations/members, blocks, notifications.

## 16. Activity and ride business services

### 16.1 Common workflow

```mermaid
flowchart LR
  D[Host creates draft] --> P[Publish validated activity]
  P --> J[Participant requests]
  J --> A{Host decision}
  A -->|Accept if eligible/capacity| M[Membership + group chat]
  A -->|Reject| R[Rejected]
  M --> E[Activity takes place]
  E --> C[Host marks completed]
  C --> V[Participant reviews]
```

For local activities and trips, create `activities` and host membership together. Host sets meeting area, destination if applicable, start/end, capacity including host, budget estimate, tags and optional experience requirements/itinerary. Publication checks all required fields, active category and catalog, start in future, capacity 2–30 (configurable). Use `published_at` on first publication; create group conversation and host membership. Drafts remain owner-only. Other users browse eligible published activities. Accepting a request creates or reactivates member and conversation membership. Enforce rules on the server again at every acceptance, even if discovery already filtered a user.

For ride-specific drafts, require a ride row, ordered stops, estimated times, seat count, vehicle type and contribution=0 for MVP. Set activity meeting/destination and time bounds from first/last stops, not contradictory client inputs. Passenger searches by pickup/dropoff and departure window, then sends join request including specific ride-stop IDs. Same-direction match and estimated pickup time must be validated. Reserve one full-ride seat per passenger. No live maps required.

### 16.2 Concurrency and invariants

- Within `DB::transaction`, acquire locks in documented global order: participating user rows ascending IDs where needed, activity row, ride row, request/reservation/member rows, then conversation. All operations that affect capacity use the same activity lock. Discover IDs before acquiring locks then recheck all state under locks. Retry deadlocks boundedly; reject stale state safely.
- On accepting local/trip: lock, recheck owner, active/published/future activity, pending request, active/verified requester, no relevant blocks, hard eligibility and `active members < capacity`. Set request accepted, upsert member and conversation member, then after commit notify. For rides, count confirmed reservations under parent lock and also verify stop order and pickup timing; update request/reservation/member/chat atomically.
- Pending requests do not reserve capacity. No partial updates. A rejected/cancelled request creates no confirmed seat. Double-clicking accept returns same successful state or 409 for conflicting transition; does not create duplicate rows. Cancellation/leave releases seat and chat access once. Do not allow host to approve a different activity's request via a forged nested path.
- Concurrent block/disconnect operations must acquire relevant user locks; group acceptance checks all active members for blocked pairs using the activity lock and relevant user locks. Document/test lock order and bounded group size. Message sending uses current membership/block checks; recipient reads are authorized independently. No raw membership/count state trusted from Vue.
- Admin cancellation and account suspension use the same service transitions (with explicit admin authorization and audit), not direct status writes that leave chat and reservation rows inconsistent.
- No hard deletion of published activities; cancellation closes group and rejects/cancels pending requests, preserves history; completed activity closes writing but retains authorized read access. Archive ended uncompleted activities from discovery automatically, without fabricating completion. Add scheduled cleanup for stale requests and closed conversations after retention review.

Illustrative transaction skeleton (non-executable until service methods exist):

```php
DB::transaction(function () use ($host, $activityId, $requestId) {
    // Acquire user locks first per global lock order; recheck identity/block state.
    $activity = Activity::query()->lockForUpdate()->findOrFail($activityId);
    // For ride category: lock related ride before request; then lock reservation.
    $request = $activity->joinRequests()->lockForUpdate()->findOrFail($requestId);
    $this->assertCanAccept($host, $activity, $request);
    $this->assertCapacity($activity);  // ride or common capacity as appropriate
    $this->acceptAndSyncMembership($activity, $request);
    // Domain events implementing after-commit behavior notify recipients.
}, attempts: 3);
```

## 17. Activity/ride API — prefix `/api/v1/user`

| Method | Path | Purpose / access / principal input |
|---|---|---|
| GET | `/activities` | Discover published eligible non-ride activities; category, area, date, budget, page |
| GET | `/activities/mine` | Own hosted/joined activities and history; filter status/role |
| GET | `/activities/{activity}` | Authorized detail; private membership info only to relevant actors |
| POST | `/activities` | Create non-ride draft; category, title, description, meeting/destination IDs, times, capacity, estimate, tags, experience |
| PATCH | `/activities/{activity}` | Owner update within lifecycle rules; ride fields via ride endpoints |
| PUT | `/activities/{activity}/itinerary` | Owner replace local/trip itinerary before first acceptance |
| POST | `/activities/{activity}/publish` | Owner, draft validated; ride publication validates ride details too |
| POST | `/activities/{activity}/cancel` | Owner, draft/published; reason, notify participants |
| POST | `/activities/{activity}/complete` | Owner after end, published only; freeze roster |
| GET | `/activities/{activity}/members` | Host/accepted members; limited public profile projection |
| GET | `/activities/{activity}/requests` | Host only; state filter |
| GET | `/join-requests` | Own incoming/outgoing request summary |
| POST | `/activities/{activity}/requests` | Non-ride only; optional message; active/eligible user |
| POST | `/activities/{activity}/requests/{request}/accept` | Host; dispatch correct activity/ride transaction |
| POST | `/activities/{activity}/requests/{request}/reject` | Host; sync ride reservation if any |
| POST | `/activities/{activity}/requests/{request}/cancel` | Requester; pending only |
| POST | `/activities/{activity}/leave` | Accepted non-host; before start; release reservation if ride |
| POST | `/activities/{activity}/members/{user}/remove` | Host; before start, required reason; cannot remove host; audit/notify |
| GET | `/rides` | Search by pickup/dropoff location IDs, earliest/latest pickup, seats availability |
| GET | `/rides/{ride}` | Authorized ride detail, stops, estimated pickup, available seats |
| POST | `/rides` | Create ride activity + ride + ordered stops atomically; `stops[]` location/time, passenger_seats, vehicle_type, description |
| PATCH | `/rides/{ride}` | Host, editable draft/published before acceptance; update route as one atomic aggregate |
| POST | `/rides/{ride}/requests` | Passenger; pickup_ride_stop_id, dropoff_ride_stop_id, optional message, preferred pickup window |
| GET | `/rides/{ride}/reservations` | Host; confirmed/pending reservations, no unrelated private data |
| GET | `/rides/reservations/mine` | Own reservations and pickup/dropoff info |
| GET | `/recommendations/activities` | Ranked local/trip activities; category/date/radius |
| GET | `/recommendations/rides` | Ranked compatible rides; same inputs as ride search |

Register static paths such as `/activities/mine` and `/rides/reservations/mine` before parameter routes or constrain IDs. No generic status PATCH that lets a client bypass transitions. All lists paginate. Example ride creation:

```json
{
  "title":"Morning carpool",
  "description":"Planned commute, public meeting point only.",
  "vehicle_type":"car",
  "passenger_seats":2,
  "contribution_minor":0,
  "stops":[
    {"location_id":1,"estimated_at":"2026-12-05T08:30:00+05:45"},
    {"location_id":2,"estimated_at":"2026-12-05T08:40:00+05:45"},
    {"location_id":3,"estimated_at":"2026-12-05T09:00:00+05:45"}
  ]
}
```

If cost sharing for rides is disabled, reject nonzero contribution. For pickup window validation, the request window is validated against current route at creation. Because confirmed ride times cannot change, store the requested pickup window with the reservation for rechecking at acceptance using `requested_pickup_from` and `requested_pickup_to` (non-null, `to>=from`) as specified in the Phase 1 `ride_reservations` schema. No actual transport payment or dispatch.

**Phase 4 acceptance:** Host can create/publish trip or ride; an eligible person requests; host accepts; membership/reservation/chat records agree; two requests for one remaining seat cannot both succeed in concurrent MySQL tests; cancellation and leaving release capacity; reverse routes, full groups, forged IDs and stale requests fail correctly.

---

# Phase 5 — Matching and recommendation algorithms

**Goal:** Implement independent algorithm classes with versioned weights, explainable rankings and reproducible evaluation. Tables: `matching_settings`, user interests/preferences/availability, activities/ride stops, connections and blocks. Endpoints already defined in Phases 3–4. No separate AI service or training data.

## 18. Matching pipeline

1. Candidate SQL query: active/verified/adult user, relevant category and date, location constraints, status, capacity, no self, blocks in either direction, and profile visibility for people discovery. Avoid full cross-product scans; use indexes, eager loading, pagination and a bounded candidate pool (e.g. 500, report truncation and require narrowing when exceeded).
2. Mandatory conditions: reject incompatible explicit requirements, full or ended activity, direction mismatch, insufficient availability for explicitly requested times, budget above explicitly declared strict cap, required experience above candidate's declared level, and blocked relationships. Unknown values do not satisfy mandatory requirements. A user with no stored schedule can browse manually and explicitly confirm availability in a join request; do not present unknown as a verified time match. Recheck on joining/accepting.
3. Calculate each relevant feature in [0,1], weighted score and reasons. For missing optional preferences use an explicit neutral 0.5 and reason `not provided`; report coverage (fraction of score weights with known inputs). Do not confuse a score with probability or safety. Ineligible candidates are omitted regardless of score. No protected or sensitive trait scoring.
4. Rank descending score, descending known coverage, ascending stable ID (or earlier departure then ID for rides). Return top matches plus paginated eligible list, version and feature explanations. Store configuration in DB, not arbitrary client weights. Cache only if invalidation on profile, activity, block or capacity change is correct; start without caching personal scores.

## 19. Algorithm specifications

### A1 — Jaccard similarity (interests)

`J(A,B) = |A intersect B| / |A union B|`. Deduplicate active interest IDs. If both sets empty, return unknown rather than perfect similarity; one empty and one nonempty yields zero. Example: {hike, cycle, photo, football} versus {hike, cycle, photo, camp} => 3/5 = 0.6. Hash-set implementation O(a+b) time and space. Compare user/user for friend discovery and user/activity tags for activities.

### A2 — Haversine distance (geographical proximity)

Convert lat/lon to radians; `a = sin²((lat2-lat1)/2) + cos(lat1)*cos(lat2)*sin²((lon2-lon1)/2)`; clamp a to [0,1]; `distance = 2*6371*asin(sqrt(a))` km. Distance score `max(0, 1-distance/radius)` for positive radius. For local walks and cycling enforce the explicitly selected radius; for trips use meeting-area proximity as preference unless specified as hard limit. For rides, compare candidate user's chosen public area to pickup only if known. O(1) per pair. Never reveal exact home coordinates or infer road travel time.

### A3 — Interval overlap (time)

Use UTC instants. For two half-open intervals `[a,b)` and `[c,d)`, overlap duration `max(0,min(b,d)-max(a,c))`. For friend discovery, sum intersection over merged nonoverlapping availability intervals and divide by union duration (time Jaccard). For fixed activities, coverage = overlap / activity duration (full coverage if explicitly required). For rides, the estimated pickup instant must fall inside the requested inclusive pickup tolerance window; use time proximity score `1 - abs(pickup-preferred_midpoint)/half_width` clamped to [0,1], exact match required when width zero. Require dropoff compatibility if user explicitly sets arrival constraint (future extension, no silent guarantee). Two sorted interval lists can be compared in O(a+b); simple single interval O(1). A 30-minute overlap is not sufficient for a two-hour activity.

### A4 — Ordered route matching (rides)

For each ride, build `location_id -> stop(position, estimated_at)` map; if pickup/dropoff are present, `pickup.position < dropoff.position`, pickup time fits tolerance, ride is not full, and required state is valid, then match is eligible. Otherwise reject. Example: A->B->C->D; B->D valid, D->B invalid. O(s) preprocessing per ride, O(1) lookup per request. Unique locations in MVP avoid ambiguous loop routes. Set route feature = 1 for exact compatible ordered stops; this is constant among eligible rides, so route matching is primarily a hard filter rather than an artificial ranking advantage. No Dijkstra/A* required: actual routes are supplied by users, not calculated. Later detour/segment routing would require new data and evaluation.

### A5 — Weighted multi-criteria matching (central algorithm)

Initial weights (version 1; sum 1 per mode):

| Feature | Friends | Local walk/activity | Trip/hike | Ride |
|---|---:|---:|---:|---:|
| Interests | .50 | .20 | .25 | 0 |
| Location | .20 | .40 | .10 | .40 |
| Time | .20 | .40 | .20 | .50 |
| Budget | 0 | 0 | .20 | .10 |
| Experience | 0 | 0 | .25 | 0 |
| Category preference | .10 | 0 | 0 | 0 |
| Ordered route | hard filter only | n/a | n/a | hard filter only |

Ride weights are deliberately adjusted from the earlier conceptual 40% route weighting because route is a binary eligibility condition in the MVP; assigning it a large constant weight would inflate scores without distinguishing rides. Ride budget is constant when all rides free; set budget component to 1 and note it, or explicitly version a new free-ride weighting if needed.

- Interest/location/time use A1–A3. Category preference is Jaccard over preferred category IDs. Budget: if estimate and maximum known, score 1 when cost <= maximum; if a search explicitly treats its budget as flexible and allows above cap, `max(0,1-(cost-max)/max(max,1))`; strict cap already filters; zero budget requires zero cost when strict. Experience: ordered levels 0/1/2; minimum requirement is a hard check; if both known and eligible, 1 for meeting requirement (higher also acceptable); unknown optional value neutral. If no requirement, omit as known match=1 with reason, recognizing it cannot distinguish activities. These simple components are not predictive models; version improved definitions only with evaluation.
- `score = 100 * sum(weight_i * feature_i)`, calculate with full precision, display one decimal. Validate nonnegative weights, total 1 (within numeric tolerance), supported feature set and threshold ranges. Admin can activate new immutable configurations; never edit past configuration version in place. A recommendation with limited known coverage should be visibly marked as limited data.
- Example hike features 0.8, 0.9, 1, 1, 1 with respective weights .25,.10,.20,.20,.25 -> 94%. Interest similarity is 0.8, proximity 0.9, time coverage complete, budget within cap and experience meets requirement. All hard eligibility conditions pass.
- Complexity: scoring O(k) per candidate (k fixed small) excluding feature calculation, sorting O(n log n). For 500 candidates this is manageable but performance must be measured with real MySQL queries.

### A6 — Greedy debt settlement (optional, Phase 7B)

Compute each participant's balance = amount paid - amount owed + confirmed outgoing settlement - confirmed incoming settlement. Sum balances = 0. Match largest debtor with largest creditor, transfer min(abs(debt),credit), reduce both, repeat until all zero. Use integer minor units, deterministic ID tie-break, heaps O(n log n). This provides a valid settlement, not guaranteed minimum transaction count. Expense rounding: divide amount by participants and distribute remainder one paisa at a time in stable ID order, or validate custom shares exactly.

Example: Ram paid 2000, Sita 1000, Hari 500, Gita 500 NPR; equal shares 1000 NPR; Hari and Gita each pay Ram 500. Recording a confirmed transfer must be idempotent. Proposed suggestions are not money movement. If Phase 7B is omitted, present five computational methods, not six completed algorithms.

### 19.1 Recommendation response contract

```json
{
  "data":[{
    "id":42,
    "match":{"score":94.0,"known_coverage":1.0,"configuration_version":1,
      "reasons":["Shared interests: hiking and photography","Compatible availability"],
      "components":{"interests":0.8,"location":0.9,"time":1.0,"budget":1.0,"experience":1.0}}
  }],
  "meta":{"candidate_limit":500,"truncated":false}
}
```

The example is illustrative of response shape and the worked score above, not measured output from an implemented application. In production return only permissible coarse reasons; never expose another user's private availability or exact budget through explanations. Use the stored configuration version and calculate each response from actual inputs.

**Phase 5 acceptance:** Unit tests for identical/disjoint/empty interests, known geographic distance fixtures, time boundaries, invalid/reverse routes, score normalization and stable ties; integration tests for eligibility filters, blocks, full rides, unknown values and config activation; compare ranked results to a baseline filter. Document which methods are formulas, heuristics or algorithms; confirm supervisor's counting requirements.

---

# Phase 6 — Real-time messaging and notifications

**Goal:** Enable safe communication only after mutual connection or accepted activity membership. Tables: 1D, connections, blocks, activities/members, notifications. Chat rows created during previous service flows; this phase enables messaging endpoints and real-time events.

## 20. Chat architecture

Persist message before broadcasting. Use `client_message_id` generated by Vue UUID for retries. In `ChatService`, lock relevant membership/conversation state as needed; confirm sender active, verified, authorized, no direct block, conversation writable, validate body and create row. After commit enqueue a per-recipient notification event on `private-user.{id}` with only message ID/conversation ID and generic type. Client fetches permitted message history over JSON; never broadcast message bodies to a shared raw conversation channel. A recipient who leaves or blocks someone loses access through server checks, even if a WebSocket remains connected. For message history filter blocks and latest membership join time; do not allow an ID cursor to cross conversations. For closed direct conversations after disconnect, access denied; completed group read-only to retained authorized members.

### 20.1 Private channel authorization

Use a user-only `/api/v1/user/broadcasting/auth` route with web/session CSRF, active/verified/MFA/auth-version checks. Configure Echo `authEndpoint` explicitly. Register Reverb channel patterns for the `web` guard; no admin subscriber. Channel callback checks model class and ID, e.g.:

```php
Broadcast::channel('user.{id}', function ($user, int $id) {
    return $user instanceof \App\Models\User\User
        && $user->is_active && (int) $user->id === $id;
}, ['guards' => ['web']]);
```

In Laravel use `new PrivateChannel('user.'.$recipientId)`; Echo `private('user.'+id)` adds protocol prefix. Verify the exact registration methods for pinned version. Use after-commit events and server-side recipient filtering, no public channels for private messages. WebSocket authorizations may remain active after suspension; events contain only minimal invalidation metadata, HTTP reauthorization is mandatory, and frontend disconnects on 401/403. Do not send sensitive content to stale sockets; consider active revocation if deploying beyond prototype. On reconnect refresh membership and unread counts via HTTP. Poll fallback for development if Reverb unavailable; never bypass authorization. Run Reverb and queue workers separately in local/prod environment.

## 21. Communication API — prefix `/api/v1/user`

| Method | Path | Purpose / authorization |
|---|---|---|
| GET | `/conversations` | Own authorized direct/group conversations, last permitted preview, unread counts |
| GET | `/conversations/{conversation}` | Authorized membership and metadata |
| GET | `/conversations/{conversation}/messages` | Authorized history; cursor, limit; block/join filtering |
| POST | `/conversations/{conversation}/messages` | `client_message_id`, `body`; active member; idempotent |
| POST | `/conversations/{conversation}/read` | `message_id`; valid visible message, monotonic pointer |
| DELETE | `/conversations/{conversation}/messages/{message}` | Own message in writable authorized conversation; soft delete/tombstone, preserve report evidence as needed |
| POST | `/broadcasting/auth` | Private subscription authorization; socket_id, channel_name |
| GET | `/notifications` | Own notifications; read/unread filters |
| POST | `/notifications/{notification}/read` | Mark own notification read |
| POST | `/notifications/read-all` | Mark own notifications read |

No manual direct conversation creation endpoint: mutual accepted connection is the trigger. No adding arbitrary chat members: activity approval is the trigger. Notifications for join request, acceptance/rejection, membership removal, cancellation, connection events, new message, report status and schedule changes; store minimal payload with authorized resource link. Queue after commit; duplicate delivery should not alter business state. Unread counts use authorized, visible messages only.

**Phase 6 acceptance:** Two browser users chat without reload, reconnect after network interruption, retry doesn't duplicate message, unaccepted/removed/blocked users cannot read or send forbidden content, admin same numeric ID cannot subscribe to user channel. Verify after-commit behavior and production WSS configuration.

---
# Phase 7 — Safety, administration, reviews and optional expenses

**Goal:** Make the platform operable by a real administrator before pilot use. Build reporting and moderation in parallel with earlier backend features where possible; do not open external registration until the safety acceptance tests pass. Tables: 1A, 1B, 1E, domain tables; optional 1F.

## 22. Phase 7A — moderation and admin backend

Report user, activity or message through a typed target. A user can block someone without reporting. A report creates a private case for authorized moderators; reasons include harassment, misleading trip, spam, impersonation and inappropriate content. Moderators assign, investigate, dismiss or resolve with reason. Suspension, restoration, cancellation and review hiding must use domain services. A reporter sees only own report status and a safe outcome, not staff notes or other case identities.

Use dedicated `admin_users` permissions. Admin never receives a public-user conversation membership. Report evidence access includes the reported message and only the narrowly authorized context needed for case review, with audit entry. No global message search. Implement admin filters, pagination and counts scoped to permissions; dashboard cards do not expose secret fields or personal details. Record moderation transitions and safe audit deltas.

### 22.1 User safety API — prefix `/api/v1/user`

| Method | Path | Purpose |
|---|---|---|
| POST | `/reports` | Exactly one target (`reported_user_id`, `activity_id`, `message_id`), reason_code, details; target eligibility validated |
| GET | `/reports` | Own reports, safe summary |
| GET | `/reports/{report}` | Own case status only |
| POST | `/activities/{activity}/reviews` | Completed eligible participant; reviewee_user_id, rating, comment |
| GET | `/people/{user}/reviews` | Visible reviews only if target profile accessible |

### 22.2 Admin API — prefix `/api/v1/admin`

All below require active verified admin guard, confirmed MFA, current auth version and permission. Auth endpoints are in Phase 2/3. Do not accept regular users via the admin API even if their email or ID matches an admin.

| Method | Path | Purpose / permission |
|---|---|---|
| GET | `/dashboard` | Permission-scoped totals, recent events, report counts |
| GET | `/profile` | Own staff profile |
| PATCH | `/profile` | Own safe identity fields, no status/roles |
| POST | `/profile/avatar` | Validated staff avatar |
| DELETE | `/profile/avatar` | Remove staff avatar |
| GET | `/users` | `users.view`; search/filter active, verified, area; paginate |
| GET | `/users/{user}` | `users.view`; minimal private data needed for support, no credentials |
| POST | `/users/{user}/suspend` | `users.suspend`; reason; revoke and clean up |
| POST | `/users/{user}/restore` | `users.suspend`; reason; restore without old bookings |
| GET | `/activities` | `activities.moderate`; filter type/status/date |
| GET | `/activities/{activity}` | `activities.moderate`; relevant metadata/members |
| POST | `/activities/{activity}/cancel` | `activities.moderate`; reason, notify affected users |
| GET | `/rides` | `activities.moderate`; ride list and capacity summary |
| GET | `/rides/{ride}` | `activities.moderate`; ride detail and reservation summary |
| GET | `/reports` | `reports.manage`; case list scoped to permission/assignment |
| GET | `/reports/{report}` | `reports.manage`; case detail |
| POST | `/reports/{report}/assign` | Authorized manager; admin_user_id |
| POST | `/reports/{report}/start-review` | Authorized assignee/manager; open -> investigating |
| GET | `/reports/{report}/evidence` | Authorized case reviewer; minimal contextual evidence; audit read |
| POST | `/reports/{report}/resolve` | Authorized reviewer; reason and safe outcome; investigating -> resolved |
| POST | `/reports/{report}/dismiss` | Authorized reviewer; reason; open/investigating -> dismissed |
| GET | `/reviews` | `activities.moderate`; review list/filter |
| POST | `/reviews/{review}/hide` | `activities.moderate`; reason, audit |
| POST | `/reviews/{review}/restore` | `activities.moderate`; reason, audit |
| GET | `/moderation-actions` | Authorized moderation history |
| GET | `/catalog/categories` | `catalog.manage` or explicit read permission; active + archived |
| POST | `/catalog/categories` | `catalog.manage`; name, slug, kind |
| PATCH | `/catalog/categories/{category}` | `catalog.manage`; safe editable fields |
| POST | `/catalog/categories/{category}/archive` | `catalog.manage`; disable new use |
| POST | `/catalog/categories/{category}/restore` | `catalog.manage`; reactivate |
| GET | `/catalog/interests` | Catalog list |
| POST | `/catalog/interests` | Name, slug |
| PATCH | `/catalog/interests/{interest}` | Edit |
| POST | `/catalog/interests/{interest}/archive` | Disable new use |
| POST | `/catalog/interests/{interest}/restore` | Reactivate |
| GET | `/catalog/locations` | Catalog list |
| POST | `/catalog/locations` | Name, slug, district, latitude, longitude |
| PATCH | `/catalog/locations/{location}` | Edit; do not silently relocate active bookings |
| POST | `/catalog/locations/{location}/archive` | Disable new use; keep history |
| POST | `/catalog/locations/{location}/restore` | Reactivate |
| GET | `/matching-settings` | `matching.manage` or authorized read; versions |
| GET | `/matching-settings/{setting}` | Version detail |
| POST | `/matching-settings` | `matching.manage`; create inactive new version with validated weights/thresholds |
| POST | `/matching-settings/{setting}/activate` | `matching.manage`; activate atomically per mode; audit |
| GET | `/admins` | `admins.manage`; staff list |
| POST | `/admins` | `admins.manage`; provision account, authorized role, invite link; no plaintext password |
| GET | `/admins/{admin}` | `admins.manage`; safe staff detail |
| PATCH | `/admins/{admin}` | `admins.manage`; safe fields only, no credential edits |
| POST | `/admins/{admin}/suspend` | `admins.manage`; recent MFA, reason, last-super-admin check |
| POST | `/admins/{admin}/restore` | `admins.manage`; recent MFA, reason |
| POST | `/admins/{admin}/reset-mfa` | Super-admin, recent MFA, reason; revoke old sessions; next login enrolls |
| PUT | `/admins/{admin}/roles` | `roles.manage`; recent MFA; role IDs, no escalation/last-super-admin loss |
| GET | `/roles` | `roles.manage`; roles list |
| POST | `/roles` | `roles.manage`; name, description, valid permission IDs |
| PATCH | `/roles/{role}` | `roles.manage`; name/description/permission IDs; protect built-in super-admin |
| POST | `/roles/{role}/archive` | `roles.manage`; only if safe to remove effective assignments |
| POST | `/roles/{role}/restore` | `roles.manage`; restore role |
| GET | `/permissions` | `roles.manage`; fixed permission catalog |
| GET | `/audit-logs` | `audit.view`; allowed action/actor/date filters, redacted output |
| GET | `/analytics` | Authorized aggregate statistics, no private message content |
| GET | `/notifications` | Own admin notifications |
| POST | `/notifications/{notification}/read` | Own notification only |
| POST | `/notifications/read-all` | Own notifications only |

No DELETE for referenced catalog entries, no arbitrary staff reset of user passwords, no admin impersonation, no export of private chats. All catalog mutation endpoints require `catalog.manage` even when abbreviated. Assign/report resolution must be audited; report states `open`, `investigating`, `resolved`, `dismissed`. Role/permission changes revoke affected admin auth versions, and configuration activation uses a transaction. Admin analytics use actual aggregates (counts, occupancy, completed activities, pending reports); no fabricated statistics.

**Phase 7A acceptance:** A reporter submits case, moderator sees permitted details, authorized admin suspends or cancels, affected users lose access and receive safe notifications, audit record identifies correct admin. Unauthorized report/evidence/role actions and last-super-admin removal fail. Safety workflows must work before real-user pilots.

## 23. Phase 7B — optional expense sharing

Implement only after core functionality passes. Use the A6 algorithm, never payment processing. Users may record a shared expense for retained activity members with a documented consent confirmation, review shares, void own pending expense and propose settlements. Use exact minor-unit balances and lock the activity/ledger rows; freeze edits after first settlement proposal. Only receiver may confirm a transfer; prevent over-settlement and duplicate acceptance. Proposed suggestions are read-only until a participant explicitly proposes a record. Group access and blocks still apply. Exclude this feature if accounting complexity delays core deliverables.

| Method | User API path | Purpose |
|---|---|---|
| GET | `/activities/{activity}/expenses` | Authorized ledger, shares, balances |
| POST | `/activities/{activity}/expenses` | Title, amount_minor, payer, participant shares or equal split, consent confirmation |
| POST | `/activities/{activity}/expenses/{expense}/void` | Authorized creator, no frozen ledger; reason |
| GET | `/activities/{activity}/settlement-suggestions` | Greedy A6 suggestions from current balances |
| GET | `/activities/{activity}/settlements` | Authorized confirmed/proposed settlement records |
| POST | `/activities/{activity}/settlements` | Payer proposes receiver and amount within outstanding balance |
| POST | `/activities/{activity}/settlements/{settlement}/confirm` | Receiver only; revalidate balances atomically |
| POST | `/activities/{activity}/settlements/{settlement}/cancel` | Payer/receiver of pending proposal; no confirmed reversal |

**Phase 7B acceptance:** Balance sums zero, shares match exact expense total, no unauthorized participant expenses, no duplicate/over-confirmed transfers, no actual money movement. If omitted, update scope, navigation, APIs and algorithm count consistently.

---

# Phase 8 — Frontend portals and design system (Laravel + Vue)

**Goal:** Deliver three complete responsive portals using authorized consultancy web/admin templates as a starting point. Reuse the authentication UI in Phase 2 and shared components throughout. This phase finalizes all pages, API wiring, access states and visual polish; do not postpone every screen until all backend development is complete.

## 24. Public portal

| Page route | Vue page | Features / API |
|---|---|---|
| `/` | `Public/Home.vue` | Hero, activity categories, how it works, privacy/safety explanation, CTA; public catalogs/platform |
| `/about` | `Public/About.vue` | Purpose, limits, Nepal-focused use cases |
| `/safety` | `Public/Safety.vue` | Public meeting points, trusted contacts, reporting, no safety guarantee |
| `/privacy` | `Public/Privacy.vue` | Data visibility, retention, account closure |
| `/terms` | `Public/Terms.vue` | Prototype rules, adult-only, no commercial transport/payment promises |
| `/login` | `Public/Auth/Login.vue` | User login, MFA challenge transition |
| `/register` | `Public/Auth/Register.vue` | Public registration, adult declaration |
| `/forgot-password` | `Public/Auth/ForgotPassword.vue` | Neutral reset request |
| `/reset-password/{token}` | `Public/Auth/ResetPassword.vue` | Correct broker/form |
| `/email/verify` | `Public/Auth/VerifyEmail.vue` | Resend and verified state |
| `/mfa/challenge` | `Public/Auth/MfaChallenge.vue` | Pending TOTP/recovery, cancel |

Public landing shows category examples, not real users' exact future plans. Visitors log in and complete onboarding to discover real people/activities.

## 25. User portal

| Page route | Vue page | Features / API modules |
|---|---|---|
| `/app/onboarding` | `User/Onboarding.vue` | Profile, interests, categories, general area, availability, privacy opt-in |
| `/app/dashboard` | `User/Dashboard.vue` | Upcoming events, recommended activities/people, pending requests, unread notices |
| `/app/explore` | `User/Activity/Explore.vue` | Walk/hike/trip/cycling/sport filters, eligible cards, ranked toggle |
| `/app/activities/create` | `User/Activity/Create.vue` | Category-aware draft form, dates, capacity, meeting point, itinerary |
| `/app/activities/{id}` | `User/Activity/Show.vue` | Authorized details, match reasons, host/member states, join request |
| `/app/activities/{id}/edit` | `User/Activity/Edit.vue` | Host-only fields, publish/cancel/complete actions, locked-field notices |
| `/app/activities/{id}/manage` | `User/Activity/Manage.vue` | Requests, accept/reject, member list, leave/remove rules, trip itinerary |
| `/app/my-activities` | `User/Activity/Mine.vue` | Hosting/joined tabs, draft/published/history |
| `/app/rides` | `User/Ride/Search.vue` | Pickup/dropoff dropdowns, pickup time window, available seats, route display |
| `/app/rides/create` | `User/Ride/Create.vue` | Ordered stop editor, departure estimates, capacity, free carpool rules |
| `/app/rides/{id}` | `User/Ride/Show.vue` | Ordered stops, estimated time, selected pickup/dropoff, request, status |
| `/app/rides/{id}/edit` | `User/Ride/Edit.vue` | Host route edits under lifecycle rules |
| `/app/rides/{id}/manage` | `User/Ride/Manage.vue` | Reservation decisions and confirmed capacity, linked activity controls |
| `/app/my-rides` | `User/Ride/Mine.vue` | Driver/passenger views, bookings and history |
| `/app/find-sathi` | `User/Social/Discover.vue` | Ranked opt-in people, common interests, match reasons, connection request |
| `/app/people/{id}` | `User/Social/Profile.vue` | Limited profile, visible reviews, connect/report/block |
| `/app/connections` | `User/Social/Connections.vue` | Incoming/outgoing/accepted, disconnect |
| `/app/requests` | `User/Requests.vue` | Combined activity requests and links to decisions |
| `/app/messages` | `User/Chat/Index.vue` | Direct/group conversation list, unread badge |
| `/app/messages/{id}` | `User/Chat/Show.vue` | Authorized history, composer, read state, retry/reconnect, report |
| `/app/notifications` | `User/Notifications.vue` | List, read/all read, relevant authorized links |
| `/app/reports` | `User/Safety/Reports.vue` | Own case status |
| `/app/settings/profile` | `User/Settings/Profile.vue` | Profile/avatar, interests and categories |
| `/app/settings/availability` | `User/Settings/Availability.vue` | UTC-converted date/time ranges |
| `/app/settings/security` | `User/Settings/Security.vue` | Change email/password, confirm auth, MFA/recovery codes |
| `/app/settings/privacy` | `User/Settings/Privacy.vue` | Opt-in/out, area visibility, block list, account closure |
| `/app/activities/{id}/expenses` | `User/Expense/Index.vue` | Optional ledger, shares, suggested settlement, record/confirm |

## 26. Admin portal (separate layout and login)

| Page route | Vue page | Features / API modules |
|---|---|---|
| `/admin/login` | `Admin/Auth/Login.vue` | Admin-only sign-in |
| `/admin/mfa/challenge` | `Admin/Auth/MfaChallenge.vue` | Mandatory second factor |
| `/admin/mfa/enroll` | `Admin/Auth/MfaEnroll.vue` | Pending initial enrollment, QR, confirm, recovery codes |
| `/admin/forgot-password` | `Admin/Auth/ForgotPassword.vue` | Admin broker only |
| `/admin/reset-password/{token}` | `Admin/Auth/ResetPassword.vue` | Admin reset form |
| `/admin/email/verify` | `Admin/Auth/VerifyEmail.vue` | Admin verification notice if needed |
| `/admin/dashboard` | `Admin/Dashboard.vue` | Counts/charts, recent reports, audit highlights |
| `/admin/users` | `Admin/User/Index.vue` | Searchable/filterable users, status chips |
| `/admin/users/{id}` | `Admin/User/Show.vue` | Permitted profile/account state, suspend/restore with reason |
| `/admin/activities` | `Admin/Activity/Index.vue` | Activity filters, moderation status |
| `/admin/activities/{id}` | `Admin/Activity/Show.vue` | Authorized details, cancel action |
| `/admin/rides` | `Admin/Ride/Index.vue` | Ride counts and filters |
| `/admin/rides/{id}` | `Admin/Ride/Show.vue` | Route/seat summary, linked moderation |
| `/admin/reports` | `Admin/Report/Index.vue` | Cases, status, assignee |
| `/admin/reports/{id}` | `Admin/Report/Show.vue` | Evidence view with audit, assignment and resolution |
| `/admin/reviews` | `Admin/Review/Index.vue` | Review moderation |
| `/admin/catalog/categories` | `Admin/Catalog/Categories.vue` | Create/edit/archive/restore modal |
| `/admin/catalog/interests` | `Admin/Catalog/Interests.vue` | Manage interest catalog |
| `/admin/catalog/locations` | `Admin/Catalog/Locations.vue` | Public locations, coordinates |
| `/admin/matching` | `Admin/Matching/Index.vue` | Versioned weights, validation, activate, inspect |
| `/admin/staff` | `Admin/Access/Staff.vue` | Super-admin provision, role assignment, MFA reset |
| `/admin/staff/{id}` | `Admin/Access/StaffShow.vue` | Safe staff detail, sensitive actions with reauth |
| `/admin/roles` | `Admin/Access/Roles.vue` | Admin roles and allowed permissions |
| `/admin/audit` | `Admin/Audit/Index.vue` | Redacted log filters, typed actor |
| `/admin/moderation-actions` | `Admin/Report/History.vue` | Action history |
| `/admin/analytics` | `Admin/Analytics.vue` | Real aggregate activity/ride/report statistics |
| `/admin/notifications` | `Admin/Notifications.vue` | Own staff notices |
| `/admin/settings` | `Admin/Settings.vue` | Profile/avatar, password/email, MFA and recovery controls |

### 26.1 Design system and integration rules

- Reuse consultancy `AdminLayout`, table/filter/pagination components, responsive sidebar, modal, form inputs, validation errors, permission-based menu, toast and confirmation dialog patterns where authorized. Adapt layout to new routes and data rather than copying consultancy module pages unchanged.
- Reuse public web navigation, auth forms, profile and security settings components; create SathiConnect-specific activity cards, route timeline, match explanation panel, join-request modal, profile card, chat list and message bubbles. Suggested identity: simple teal/forest accent, neutral background, mobile-first cards; avoid copying a brand's logo or assets.
- Public navbar: Home, How it works, Safety, Login, Join. User navbar: Explore, Rides, Find Sathi, My Activities, Requests, Messages, Profile. Admin navbar: Dashboard, Users, Activities, Rides, Reports, Catalog, Matching, Staff/Roles, Audit, Analytics, Settings; hide unavailable permission links as UX only (backend always enforces).
- Every screen has loading, empty, error, success and unauthorized states. Show unavailable/full/cancelled statuses, not only color. Match card labels `preference match`, not `safe person` or `verified friend`. Display score plus reasons and missing-data warning.
- Vue uses typed composables for requests, standard 422 field errors, 409 stale-capacity refresh, 401/419 reauth and 429 retry message. Do not trust UI capacity counters. Optimistic chat can show a temporary pending message keyed by client UUID; reconcile with returned server ID, retry same UUID. Auth state lives in server session, not localStorage.
- Keyboard accessibility, clear labels, focus management, visible error messages, contrast, mobile navigation, responsive tables, confirmation for destructive actions. Avoid exact-location exposure in screenshot/card/notification. Provide English UI initially; Nepali translation via localization is optional and must not delay core logic.
- No admin page uses public `web` guard just because a layout is reused. Inertia shared props must expose only the current portal's safe actor projection; never serialize both accounts or entire Eloquent models. Use permission-checked server route groups. Frontend route protection is not a security boundary.

**Phase 8 acceptance:** All listed core pages connect to real APIs, no fake static counts or placeholder results, public and admin navigation isolated, mobile/desktop layouts usable, keyboard and empty/error states tested, protected links inaccessible by URL to wrong identity. Optional expense page only exists if 7B completed.

---

# Phase 9 — Testing, deployment, evaluation and project defense

## 27. Test matrix

| Area | Mandatory test cases | Expected result |
|---|---|---|
| Migrations | Fresh, rollback, seed, duplicate FK/unique rows | Reproducible schema and integrity |
| Separate identities | Same email/id across two account tables; public cookie on admin route and vice versa | Never cross-authenticate or cross-reset |
| Password/reset | Generic forgot response, expired/reused token, wrong broker, reset revocation | Safe rejection; no account enumeration |
| MFA | Pending auth can't access pages/API, TOTP replay, recovery reuse, mandatory admin enroll | All bypasses fail |
| Sessions | Fixation, logout, version invalidation, suspension, old cookie, CSRF | Old session denied |
| RBAC | Role escalation, last super-admin, unauthorized evidence, mass assignment | Denied and audited where appropriate |
| Discovery | No opt-in, hidden areas, blocked/deleted/suspended profiles | Excluded / private fields absent |
| Algorithms | A1–A5 edge cases and deterministic tie order | Exact expected outputs |
| Activity lifecycle | Draft access, pending rejection, invalid edits, full group, cancel/complete/leave | Correct transitions and membership |
| Rides | Reverse route, missing stop, wrong pickup time, final seat simultaneous accept | No invalid or duplicate reservation |
| Chat | Non-member, left member, stale socket, blocked sender, wrong conversation cursor, retry UUID | No unauthorized messages; no duplicate |
| Reports | Own status, unauthorized case evidence, audit actions, suspension cleanup | Correct moderation and privacy |
| Reviews | Nonparticipant, duplicate, incomplete activity, hidden review | Rejected / excluded |
| Expenses (if included) | Unequal shares, rounding, sum zero, over-settlement, concurrent confirmation | Exact amounts and authorized transitions |
| UI | Responsive, keyboard, loading/errors, two-browser real-time workflow | Usable end-to-end |
| Deployment | HTTPS, env/debug, queue restart, Reverb reconnect, backup/restore | Stable pilot setup |

Run `php artisan test` and frontend test/build commands appropriate to pinned project; record actual results. Use MySQL for transaction/concurrency tests, not in-memory SQLite as the only evidence. For concurrency, use independent connections/processes and assert both response statuses and final DB invariants. Test route middleware using real sessions, not just direct service calls. Add CI lint/typecheck/build/test steps and run dependency vulnerability checks.

## 28. Algorithm evaluation (academic contribution)

| Module | Baseline | Metric |
|---|---|---|
| Jaccard | Simple common-interest count | Correctness on fixtures, ranking disagreement and relevance |
| Haversine | Same-location exact filter | Distance accuracy against independent known-coordinate reference; candidate coverage |
| Time overlap | Same date only | Incompatible matches removed, precision on labeled pairs |
| Ordered route | Same origin/destination unordered check | Reverse/missing-stop false positives, eligible route accuracy |
| Weighted ranking | Category + location filter, chronological order | Precision@5, nDCG@5 if graded judgments available, coverage, runtime |
| Settlement (optional) | Unoptimized pairwise repayments | Correct balances, transaction count and runtime; no global-minimum claim |

Use seeded fixed fixtures with expected outcomes and voluntary small pilot judgments. Compare identical candidate pools and document sampling/truncation. A strict eligibility filter should be measured separately from ranking relevance. If fewer than five results returned, report how empty slots are counted; use consistent definitions. Do not tune weights on the same small test judgments and claim independent effectiveness. Record dataset size, configs, environment, median/p95 latency, query count, results and limitations. For a proposed local target of 500 candidates, recommendation response p95 under 2 seconds is a test goal, not a guarantee. Record failed experiments honestly. Synthetic data tests algorithm correctness only; real user satisfaction requires consenting participants.

## 29. Deployment and operational checklist

- Create `.env.example` without secrets. Configure app URL, MySQL, session/database cache/queue, mail transport, Reverb host/port and frontend Vite settings. Use the pinned dependencies and lockfiles; never deploy the consultancy environment.
- Local workflow (adapt to source version): `composer install`, `npm ci`, copy environment template, `php artisan key:generate` for a new environment only, `php artisan migrate --seed` with safe production/reference seeders, build frontend or run `npm run dev`, start application, queue worker and Reverb. Use sandbox mail capture for local tests. Install broadcasting via the documented version command if not already present.
- Production: HTTPS, `APP_DEBUG=false`, safe cookie configuration, database backups, restricted storage and permissions, supervisor/systemd for queue and Reverb, reverse-proxy WebSocket upgrade, scheduled maintenance task, monitoring and log rotation. Use `npm run build`, appropriate config/route/view cache commands after checking route compatibility; restart workers after deploy. Never regenerate APP_KEY over existing encrypted secrets without a migration plan.
- Queue/notifications must tolerate failure and retries without duplicate membership or booking. Use committed events. Configure mail sending and validate reset links; no promise of free production mail/hosting. Map tiles and geocoding are optional, not required; if integrated, comply with provider policy and attribution.
- Provide backup/restore runbook; protect encrypted secrets and key separately; verify restored schema and accounts. Use controlled seed accounts only for demonstration, not a public test environment with known credentials.

## 30. Phase sequence and deliverables

| Phase | Dependency | Main deliverables | Gate before moving on |
|---|---|---|---|
| 1 | Source-code permission and inspection | Reuse register, database dictionary, migrations, models, ERD, factories/seeders | Clean MySQL schema and constraints |
| 2 | Phase 1 | Guard-specific auth, MFA, password flows, middleware, RBAC, auth screens | Security and cross-identity tests |
| 3 | Phase 2 | API conventions, catalog/profile/availability, connections and blocks | Scoped endpoints and privacy tests |
| 4 | Phase 3 | Activity/ride CRUD and transitions, seat requests and transactions | End-to-end joining, final-seat concurrency |
| 5 | Phase 3–4 | A1–A5 matching, versioned config, explanations | Deterministic and eligibility tests |
| 6 | Phase 3–4 | Private real-time messaging, notifications | Membership/blocked/reconnect tests |
| 7A | Phase 2–6 | Admin APIs, reports, moderation, reviews, audit | Safety and permission tests |
| 7B optional | Phase 4–7A | Expense ledger and A6 settlement | Exact accounting tests or explicitly cut |
| 8 | Incremental from Phase 2; final after 7 | Public/user/admin Vue portals, UX, responsive integration | Real API and UI end-to-end coverage |
| 9 | All core gates | Deployment, baseline evaluation, report, presentation, demo | Complete core acceptance |

Do not implement every module at once. First vertical slice after auth: one user creates a walk, another requests, host accepts, both view membership. Then implement ride-specific stop matching and capacity. Then ranked discovery and chat. Use the existing consultancy components to reduce UI work, not as a substitute for these original domain services. Work in Git branches and small reviewed commits; use migrations, seed fixtures and test evidence per phase.

## 31. Viva demonstration scenario

Use three fictional user identities and one separate admin account. No real identities or external APIs needed.

1. User A opts into discovery, sets hiking/cycling interests and public area. User B has common interests and overlapping availability; User C does not. Demonstrate ranking and explanation, then mutual friend acceptance and direct chat.
2. User A creates a weekend hike, publishes it, User B requests to join, A accepts. Group conversation appears only for accepted members. User C cannot access it through a copied URL.
3. User A offers a two-seat planned route A -> B -> C -> D. User B searches B -> D and matches; reverse D -> B does not. Demonstrate the final-seat race using prepared test evidence and cancellation release.
4. Demonstrate message sent/received across two sessions, block/report, separate admin login with MFA, case review and moderation action. Show audit actor identity and that an admin cannot join a public user chat.
5. Optional: record shared outing expenses, compute settlement suggestions and confirm one fictional repayment record.
6. Show unit/integration test output, ranking baseline comparison, known limitations and original code contribution. No claims of live commercial transport, guaranteed safety or proven friendship compatibility.

## 32. Final scope and completion criteria

**Mandatory:** Separate admin/user identity tables and auth, user profile/privacy, adult-only verified participation, public catalogs, friend discovery, local/trip activities, planned ride matching, eligibility and score explanation, requests/membership, concurrency-safe ride capacity, direct/group chat, notifications, report/block, reviews, admin moderation/RBAC/audit, responsive three-portal UI and documented testing/evaluation.  
**Optional:** Shared expenses and greedy settlement, Nepali translation, simple map display.  
**Excluded:** Commercial ride-hailing, GPS dispatch, payment gateway, route navigation, real-time traffic, extensive document verification, public social feed and native app.

Completion requires passing all mandatory acceptance gates, real computed outputs, no fake dashboards, and a reproducible local installation. This is a medium-to-high-complexity full-stack project despite minimal initial data. If time is limited, prioritize the shared activity flow and exact-stop ride matching, remove optional expenses/maps and limit categories; do not cut authentication, privacy, moderation or capacity integrity. Confirm the supervisor's algorithm count, open-source/consultancy code reuse policy and project requirements before committing.

## 33. Reference documentation and provenance

The database, APIs and rules in this document are original proposed design decisions for SathiConnect, based on the project discussion and supplied admin-model excerpt. The existing consultancy codebase is a suggested reuse source, not inspected or included in this document. The examples are specifications and implementation skeletons, not executed source code or security certifications.

Official Laravel reference starting points (select the version matching your inspected lockfiles):

- Authentication and guards: https://laravel.com/docs/authentication
- Password reset brokers: https://laravel.com/docs/passwords
- Starter kits: https://laravel.com/docs/starter-kits
- Fortify and MFA: https://laravel.com/docs/fortify
- Broadcasting/private channels: https://laravel.com/docs/broadcasting
- Reverb: https://laravel.com/docs/reverb
- Database transactions: https://laravel.com/docs/database
- Migration definitions: https://laravel.com/docs/migrations
- Authorization and policies: https://laravel.com/docs/authorization
- Official fallback Vue starter kit: https://github.com/laravel/vue-starter-kit

End of blueprint.
