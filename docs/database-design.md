# Database Design (as implemented, Phase 1)

The authoritative field dictionary is the blueprint (§4–§9). This document records **what was actually built**: which invariants MySQL enforces, which ones services must enforce, and every deviation.

- Engine: MySQL 8.0.46 / InnoDB / `utf8mb4_unicode_ci`.
- All timestamps are stored in UTC.
- Money is unsigned `BIGINT` paisa (`*_minor`), with no floats.
- Migrations hold **literal** value lists for CHECK constraints (frozen history). `EnumSchemaParityTest` fails if the PHP enums drift from them.

## Migration order (blueprint §11)

| Batch | File | Tables |
|---|---|---|
| 1A | `0001_01_01_000000_create_users_table` | users, password_reset_tokens, sessions |
| 1A | `0001_01_01_000001/2` (framework) | cache, cache_locks, jobs, job_batches, failed_jobs |
| 1A | `2026_12_02_100000_create_admin_users_table` | admin_users, admin_password_reset_tokens |
| 1A | `2026_12_02_100100_create_admin_rbac_tables` | admin_permissions, admin_roles, admin_permission_role, admin_role_user |
| 1A | `2026_12_02_100200_create_audit_logs_table` | audit_logs |
| 1B | `2026_12_02_110000_create_catalog_tables` | locations, interests, activity_categories |
| 1B | `2026_12_02_110100_create_profiles_table` | profiles |
| 1B | `2026_12_02_110200_create_user_preference_tables` | user_interests, user_category_preferences, availabilities |
| 1B | `2026_12_02_110300_create_matching_settings_table` | matching_settings |
| 1C | `2026_12_02_120000_create_activities_table` | activities |
| 1C | `2026_12_02_120100_create_activity_detail_tables` | activity_interests, itinerary_stops |
| 1C | `2026_12_02_120200_create_join_requests_and_members_tables` | join_requests, activity_members |
| 1C | `2026_12_02_120300_create_ride_tables` | rides, ride_stops, ride_reservations |
| 1D | `2026_12_02_130000_create_connections_and_blocks_tables` | connections, blocks |
| 1D | `2026_12_02_130100_create_chat_tables` | conversations, conversation_members, messages |
| 1D | `2026_12_02_130200_add_read_pointer_to_conversation_members` | read-pointer composite FK |
| 1D | `2026_12_02_130300_create_notifications_table` | notifications |
| 1E | `2026_12_02_140000_create_safety_tables` | reports, reviews, moderation_actions |
| 1F (optional) | `2026_12_02_150000_create_expense_tables` | expenses, expense_shares, settlements |

## Invariants enforced by MySQL

| Invariant | Mechanism |
|---|---|
| Separate identities with independent ID sequences; email/username unique per table, including soft-deleted rows | Separate tables, plain UNIQUE keys |
| At most one actor per audit event | CHECK `audit_logs_single_actor_chk` |
| Statuses and kinds limited to the documented values | CHECK `IN (...)` on every status/kind column |
| Latitude [-90, 90] and longitude [-180, 180] | CHECK |
| Profile radius in (0, 50]; one profile per user | CHECK + UNIQUE `user_id` |
| Availability, activity and pickup-window intervals are positive | CHECK `ends_at > starts_at`, `to >= from` |
| **At most one active matching configuration per mode** | UNIQUE on generated `active_mode = IF(is_active, mode, NULL)` |
| Matching versions unique per mode | UNIQUE (mode, version) |
| Activity capacity ≥ 2; lifecycle timestamps present for their status | CHECK |
| **Exactly one host per activity**, and the host is always active | UNIQUE on generated `host_activity_id = IF(role='host', activity_id, NULL)` + CHECK |
| One membership and one join request per (activity, user) | UNIQUE |
| One ride per activity; 1–6 passenger seats; vehicle car/van | UNIQUE + CHECK |
| Ride stops: unique position, unique location (no loops), at most 10 stops | UNIQUE (ride, position), (ride, location) + CHECK position ≤ 9 |
| **Reservation pickup/dropoff stops belong to the reservation's ride** | Composite FKs `(ride_id, stop_id) → ride_stops(ride_id, id)` |
| **Reservation passenger is the join request's requester** | Composite FK `(join_request_id, passenger_user_id) → join_requests(id, requester_user_id)` |
| One reservation per join request and per (ride, passenger); pickup ≠ dropoff | UNIQUE + CHECK |
| Connections stored canonically (low < high), requester is an endpoint, one row per pair | CHECK + UNIQUE (low, high) |
| No self-block; one block per direction | CHECK + UNIQUE |
| Conversation has exactly one parent matching its kind; at most one per parent | CHECK + UNIQUE `connection_id`, UNIQUE `activity_id` |
| **A message sender holds (or held) membership of that conversation** | Composite FK `(conversation_id, sender_user_id) → conversation_members` |
| **A read pointer references a message of the same conversation** | Composite FK `(conversation_id, last_read_message_id) → messages(conversation_id, id)` |
| Message body 1–2000 characters; retry idempotency per sender | CHECK `CHAR_LENGTH` + UNIQUE (sender, client_message_id) |
| Report has exactly one target, no self-report, valid reason | CHECK |
| Review rating 1–5, no self-review, one per (activity, reviewer, reviewee) | CHECK + UNIQUE |
| Moderation action has exactly one target | CHECK |
| Expense amount > 0; one share per (expense, user); settlement not to self and amount > 0 | CHECK + UNIQUE |
| Referenced identities, catalog rows and activities cannot be hard-deleted | FK `RESTRICT` (cascade only on disposable pivots/tags) |

## Invariants that services must enforce (cross-row; not expressible as MySQL constraints)

| Invariant | Owner (phase) | Notes |
|---|---|---|
| Active members ≤ capacity; confirmed reservations ≤ passenger seats | ActivityService / ReservationService (4) | Under the activity → ride row lock (§16.2 lock order) |
| Pickup stop position < dropoff stop position | ReservationService (4) | Same-ride ownership is already DB-enforced |
| Ride stop positions contiguous from 0, times strictly increasing, first/last stops match activity endpoints | RideService (4) | Validated as one atomic aggregate |
| Ride activity capacity = passenger_seats + 1 | RideService (4) | |
| Reservation's ride and join request belong to the same activity | ReservationService (4) | |
| No overlapping availability per user | AvailabilityService (3) | Lock the user row, then check |
| Expense shares sum exactly to the expense amount | ExpenseService (7B) | |
| Membership and conversation membership change together | Activity/Connection services (3–4) | One transaction |
| Category `kind` immutable once used; activity fields frozen after the first acceptance | Catalog/Activity services | |
| `matching_settings` immutable except activation | `MatchingSetting` model guard (done) + service | |
| `audit_logs`, `moderation_actions` append-only | `AppendOnly` model trait (done) | Retention purges are a reviewed maintenance query |

The demo seeder satisfies all of these. `SeederAndRelationshipTest` and the SQL audit in `testing-report.md` verify them.

## Deviations and additions versus the blueprint dictionary

| Table | Change | Reason |
|---|---|---|
| admin RBAC | Consultancy RBAC shape (`module`, `is_system`) under blueprint table names; pivots have ids and timestamps | One RBAC system (blueprint §4.3). See reuse register R3. |
| `audit_logs` | Added `ip_address`; `created_at` only, no `updated_at` | Security context; append-only |
| `matching_settings` | Added `activated_at` and generated `active_mode` | Activation audit; DB-level "one active per mode" |
| `activity_members` | Generated `host_activity_id`; `activity_id` FK is RESTRICT (MySQL forbids CASCADE on a generated column's base column) | DB-level single host |
| `join_requests` | Extra UNIQUE (id, requester_user_id) | Target of the passenger = requester composite FK |
| `ride_stops` | UNIQUE (ride_id, id); CHECK position ≤ 9 | Composite FK target; 2–10 stop limit |
| `ride_reservations` | CHECK `confirmed_at` present when confirmed | Lifecycle integrity |
| `messages` | UNIQUE (conversation_id, id); sender membership composite FK | Read-pointer FK target; sender authorization backstop |
| `reports` | Added `resolution_outcome` str(300) | "Safe outcome" shown to the reporter (§22) without exposing staff notes |
| `moderation_actions` | Added `target_review_id`; `action` restricted to user/activity/review actions; `created_at` only | Review hide/restore are moderation actions in §22.2. Report-workflow transitions go to `audit_logs`. |
| `profiles.budget_max_minor`, `activities.estimated_cost_minor`, `rides.contribution_minor` | Unsigned | Nonnegative money |
| `activities` | CHECK capacity ≥ 2 | The publication range 2–30 stays a configurable service rule |
