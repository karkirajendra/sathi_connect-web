# API Contract

Conventions (blueprint §13):
- Same-origin JSON with the session cookie. Send `Accept: application/json` and `X-XSRF-TOKEN` on state changes.
- Success: `{"data": …}`. Errors: `{"message", "code", "errors"?, "request_id"?}`. `request_id` appears only on 5xx; every response carries an `X-Request-Id` header.
- Status codes: 401 `UNAUTHENTICATED` / `SESSION_REVOKED` / `SESSION_EXPIRED` / `ACCOUNT_INACTIVE`; 403 `FORBIDDEN` / `REAUTH_REQUIRED` / `EMAIL_NOT_VERIFIED`; 404 `NOT_FOUND` (also for the wrong portal host); 409 state conflicts; 419 `CSRF_TOKEN_MISMATCH`; 422 `VALIDATION_ERROR` / `AUTH_FAILED` / `MFA_CODE_INVALID` / `RESET_INVALID`; 429 `TOO_MANY_REQUESTS`; 500 `SERVER_ERROR`.

## Authentication — `/api/v1/user/auth/*` (portal host) and `/api/v1/admin/auth/*` (admin host)

| Method | Path | Access | Body | Success |
|---|---|---|---|---|
| POST | `register` | **user only**, guest | `first_name, middle_name?, last_name, username, email, password, password_confirmation, adult_confirmation` | 201 `{data:{next_action:"verify_email", identity}}` |
| POST | `login` | guest | `email, password` | 200 `{data:{next_action, identity?}}` |
| POST | `mfa/challenge` | pending `challenge` | `code` (6 digits) **or** `recovery_code` | 200 `{data:{next_action, identity}}` |
| POST | `mfa/cancel` | any | — | 204 |
| POST | `logout` | any | — | 204 |
| POST | `forgot-password` | guest | `email` | 200 neutral message |
| POST | `reset-password` | guest | `email, token, password, password_confirmation` | 200 |
| POST | `mfa/enroll` | pending admin `enroll`, or user + recent password | — | 200 `{data:{secret, otpauth_url, qr_svg}}` (no-store) |
| POST | `mfa/confirm` | same as enroll | `code` | 200 `{data:{next_action, identity, recovery_codes[8]}}` |
| GET | `me` | authenticated | — | 200 identity (admin includes `roles`, `permissions`) |
| PUT | `password` | authenticated + recent MFA if enabled | `current_password, password, password_confirmation` | 204 |
| POST | `confirm-password` | authenticated | `password` | 204 |
| POST | `confirm-mfa` | authenticated, MFA enabled | `code` | 204 |
| POST | `email/resend` | authenticated, unverified | — | 202 |
| PUT | `email` | authenticated + recent MFA if enabled | `email, password` | 200 |
| GET | `mfa/status` | authenticated | — | 200 `{data:{enabled, confirmed_at, mandatory, recovery_codes_remaining}}` |
| POST | `mfa/recovery-codes/regenerate` | authenticated + recent password + MFA | — | 200 `{data:{recovery_codes}}` |
| DELETE | `mfa` | **user only** + recent password + MFA | — | 204 |

Example (MFA account):
```http
POST /api/v1/admin/auth/login        {"email":"staff@example.test","password":"…"}
→ 200 {"data":{"next_action":"mfa_challenge"}}
POST /api/v1/admin/auth/mfa/challenge {"code":"123456"}
→ 200 {"data":{"next_action":"authenticated","identity":{"type":"admin","id":1,…,"roles":["moderator"],"permissions":["users.view",…]}}}
```

### Email link routes (HTML, not JSON)
`GET /reset-password/{token}?email=` and `GET /admin/reset-password/{token}?email=`; `GET /email/verify/{id}/{hash}` and `GET /admin/email/verify/{id}/{hash}` (signed, relative).

## Public — `/api/v1/public/*` (portal host, no auth, 120/min per IP)
| Method | Path | Query | Returns |
|---|---|---|---|
| GET | `catalog/categories` | — | active `{id, name, slug, kind}` |
| GET | `catalog/interests` | — | active `{id, name, slug}` |
| GET | `catalog/locations` | `q`, `district`, `page`, `per_page` ≤ 50 | paginated active public places `{id, name, slug, district, latitude, longitude}` |
| GET | `platform` | — | `{name, region, counts{members, upcoming_activities, categories, meeting_points}, notice}` (aggregates only) |

## User profile, discovery and social — `/api/v1/user/*`
All require `portal.auth` + verified email. Every route except `GET|PATCH profile` also requires adult confirmation (403 `ADULT_CONFIRMATION_REQUIRED`).

| Method | Path | Input | Notes |
|---|---|---|---|
| GET | `dashboard` | — | real counts: hosting/joined upcoming, join and connection requests, unread notifications/messages, next 5 events |
| GET | `profile` | — | own full profile (private) |
| PATCH | `profile` | any of `first_name, middle_name, last_name, username, bio, location_id, timezone, experience_level, preferred_radius_km, budget_max_minor, adult_confirmation` | partial; auth flags, email and privacy are ignored |
| POST | `profile/avatar` | multipart `avatar` (JPEG/PNG/WebP, ≤ 2 MB, 64–6000 px) | re-encoded to 512×512 WebP, random name, metadata stripped |
| DELETE | `profile/avatar` | — | |
| PUT | `profile/interests` | `interest_ids[]` (≤ 20, active) | replaces the set |
| PUT | `profile/categories` | `category_ids[]` (≤ 10, active) | replaces the set |
| PATCH | `profile/privacy` | `discovery_enabled`, `show_area` | opt-in (default off) |
| GET | `profile/availability` | — | own current and future windows (UTC) |
| PUT | `profile/availability` | `intervals[{starts_at, ends_at}]` ≤ 30, ISO 8601 with offset | future only, ≤ 60 days ahead, 15 min–12 h, no overlap (422 `AVAILABILITY_OVERLAP`), atomic |
| POST | `profile/close-account` | `password`, `confirmation: "CLOSE"` (+ recent MFA if enabled) | deactivate + soft delete, end connections, revoke sessions |
| GET | `people` | `q` (≥ 2 chars), `location_id`, `category_id`, `interest_id`, page | eligible opt-in people only; public projection + viewer-relative `connection` |
| GET | `people/{user}` | — | 404 unless visible (opted in or connected) and not blocked either way |
| GET | `connections` | `status`, `direction=incoming\|outgoing` | |
| POST | `connections` | `target_user_id` | 201; 409 `CONNECTION_PENDING` / `CONNECTION_REQUEST_INCOMING` / `ALREADY_CONNECTED` / `USER_BLOCKED`; 404 if the target is ineligible or has blocked you |
| POST | `connections/{id}/accept` · `reject` | — | recipient only (403 otherwise); 409 if not pending; accept opens a direct chat with a new access window |
| POST | `connections/{id}/cancel` | — | requester only |
| POST | `connections/{id}/disconnect` | — | either endpoint; closes the direct chat |
| GET | `blocks` | — | own blocked list (minimal projection) |
| POST | `blocks` | `target_user_id` | 201 new / 200 already blocked; ends the connection and closes the chat |
| DELETE | `blocks/{user}` | — | 204; never restores the connection |

Non-endpoints of a connection always get **404** (existence hidden). `GET recommendations/people` is Phase 5.

## Activities, trips and rides — `/api/v1/user/*` (Phase 4)
Same gates as Phase 3 (authenticated, verified, adult). Times: ISO 8601 with offset in, UTC `Z` out. Availability (`available_spots`, `seats_available`, `is_full`) is computed server-side. Every activity response carries `viewer` = `{role, membership, request}` for the signed-in user.

| Method | Path | Access | Input / notes |
|---|---|---|---|
| GET | `activities` | any | published, upcoming, local/trip; `category_id, kind (local\|trip), location_id, from, to, budget_max_minor, q`; hides blocked hosts |
| GET | `activities/mine` | own | `role (host\|participant), status, kind` — hosted + joined incl. history |
| POST | `activities` | any | `category_id (local/trip), title, description, meeting_location_id, destination_location_id?, starts_at, ends_at, capacity 2–30 (incl. host), estimated_cost_minor?, experience_required?, interest_ids[]?` → 201 draft |
| GET | `activities/{id}` | host; others if not draft and not blocked | 404 for others' drafts |
| PATCH | `activities/{id}` | host | partial; after first acceptance category/times/places/experience/cost/tags are locked (409 `ACTIVITY_LOCKED`) and capacity can only grow; rides: title/description only |
| PUT | `activities/{id}/itinerary` | host, local/trip, before first acceptance | `stops[{location_id, planned_at?, notes?}]` ≤ 10, within the activity window |
| POST | `activities/{id}/publish` | host, draft | re-validates everything (rides: full route/seat aggregate); creates the group chat |
| POST | `activities/{id}/cancel` | host, draft/published | `reason` (3–500): pending requests and all seats cancelled, chat closed, participants notified |
| POST | `activities/{id}/complete` | host, published, after `ends_at` | roster frozen |
| GET | `activities/{id}/members` | host (all), active members (active only) | else 404 |
| GET | `activities/{id}/requests` | host | `status` |
| POST | `activities/{id}/requests` | eligible non-host, **non-ride** | `message?`; 409 `ACTIVITY_FULL` / `REQUEST_PENDING` / `ALREADY_MEMBER` / `EXPERIENCE_REQUIRED`; 403 `REMOVED_BY_HOST`; 422 `USE_RIDE_ENDPOINT` for rides; resubmission reuses the row |
| POST | `activities/{id}/requests/{rid}/accept` | host | locked re-check of eligibility, blocks vs **all** members, experience, capacity (rides: seats + route + pickup window); 409 `ACTIVITY_FULL` / `REQUEST_NOT_PENDING` / `BLOCKED_PAIR_IN_GROUP`; request from another activity → 404 |
| POST | `activities/{id}/requests/{rid}/reject` | host | syncs the ride reservation |
| POST | `activities/{id}/requests/{rid}/cancel` | requester, pending | |
| POST | `activities/{id}/leave` | participant, before start | releases the seat and chat access; host → 409 |
| POST | `activities/{id}/members/{user}/remove` | host, before start | `reason`; the removed user cannot re-request |
| GET | `join-requests` | own | `direction (incoming\|outgoing), status` |
| GET | `rides` | any | **`pickup_location_id, dropoff_location_id`** required; `earliest_pickup, latest_pickup` (default now…+7 d), `seats`; each result has `route_match {pickup_ride_stop_id, dropoff_ride_stop_id, estimated_pickup_at, reason}`; ordered by pickup time then id |
| GET | `rides/reservations/mine` | own | |
| POST | `rides` | any | `title, description, vehicle_type (car\|van), passenger_seats 1–6, contribution_minor = 0 only, notes?, category_id?, stops[2..10]{location_id distinct, estimated_at strictly increasing}` → 201 draft; activity bounds and capacity derived from the route |
| GET | `rides/{ride}` | as activity | |
| PATCH | `rides/{ride}` | host, before start | route replace only while no reservation rows exist (409 `ROUTE_LOCKED`); seats ≥ confirmed |
| POST | `rides/{ride}/requests` | eligible non-host | `pickup_ride_stop_id, dropoff_ride_stop_id, requested_pickup_from, requested_pickup_to (≤ 6 h), message?`; 422 `WRONG_DIRECTION` / `PICKUP_TIME_OUTSIDE_WINDOW` / `STOP_NOT_ON_RIDE` → 201 pending reservation |
| GET | `rides/{ride}/reservations` | host | `status` |

## Recommendations — `/api/v1/user/recommendations/*` (Phase 5)
| Method | Path | Input | Notes |
|---|---|---|---|
| GET | `people` | `page, per_page` | eligible opted-in people (excludes blocked, pending/accepted connections) |
| GET | `activities` | `kind (local\|trip), category_id, page, per_page` | hard filters before ranking; each item is scored with its own mode's active version |
| GET | `rides` | same as `GET rides` | A4 hard filter; ranked by pickup-time proximity and pickup-point distance |

Every item carries a `match` block:
```json
{"score": 94.0, "known_coverage": 1.0, "limited_data": false, "configuration_version": 1, "label": "preference match",
 "reasons": ["Matches your interests: Hiking and Photography", "About 2 km from your area to the meeting point"],
 "components": {"interests": 0.8, "location": 0.9, "time": 1.0, "budget": 1.0, "experience": 1.0}}
```
`meta`: `candidate_limit, truncated, configuration_version` (or `configuration_versions` for activities), `disclaimer`, pagination. The response is 503 `MATCHING_NOT_CONFIGURED` when no active version exists. Scores are preference matches only: not probabilities, not safety, not friendship.

## Safety — `/api/v1/user/*` (Phase 7)
| Method | Path | Input | Notes |
|---|---|---|---|
| POST | `reports` | exactly one of `reported_user_id \| activity_id \| message_id`; `reason_code` (harassment, misleading_activity, spam, impersonation, inappropriate_content, safety_concern, other); `details?` ≤ 1000 | 201; target must be visible to the reporter (messages: received only); 5/hour |
| GET | `reports`, `reports/{id}` | — | own only: `{id, target_type, reason_code, status, outcome, created_at, resolved_at}` |
| POST | `activities/{id}/reviews` | `reviewee_user_id, rating 1–5, comment? ≤ 500` | completed activity, both active participants; 409 `REVIEW_EXISTS` / `ACTIVITY_NOT_COMPLETED`; 403 `NOT_PARTICIPANTS` |
| GET | `people/{id}/reviews` | — | visible reviews; 404 unless the profile is visible |

## Administration — `/api/v1/admin/*` (Phase 7, admin host, MFA, `portal.auth` + permission)
| Permission | Endpoints |
|---|---|
| (any admin) | `GET dashboard` (scoped by permissions), `GET\|PATCH profile`, `POST\|DELETE profile/avatar`, notifications |
| `users.view` | `GET users` (`q, active, verified, location_id`), `GET users/{id}`, `GET analytics` |
| `users.suspend` | `POST users/{id}/suspend`, `POST users/{id}/restore` — `{reason, report_id?}` |
| `activities.moderate` | `GET activities` (`status, kind, from, to, q, host_user_id`), `GET activities/{id}`, `POST activities/{id}/cancel {reason, report_id?}`, `GET rides`, `GET rides/{id}`, `GET reviews`, `POST reviews/{id}/hide\|restore {reason, report_id?}` |
| `reports.manage` | `GET reports` (`status, mine`), `GET reports/{id}`, `POST reports/{id}/assign {admin_user_id}`, `POST reports/{id}/start-review`, `GET reports/{id}/evidence` (audited), `POST reports/{id}/resolve\|dismiss {reason, outcome}`, `GET moderation-actions` |
| `catalog.view` / `catalog.manage` | `GET catalog/{categories\|interests\|locations}`; `POST`, `PATCH {id}`, `POST {id}/archive\|restore` (no DELETE) |
| `matching.view` / `matching.manage` | `GET matching-settings[/{id}]`; `POST matching-settings {mode, weights, thresholds}` (inactive, validated), `POST matching-settings/{id}/activate` |
| `admins.manage` | `GET\|POST admins`, `GET\|PATCH admins/{id}`, `POST admins/{id}/suspend\|restore {reason}` (recent MFA), `POST admins/{id}/reset-mfa {reason}` (super-admin + recent MFA) |
| `roles.manage` | `PUT admins/{id}/roles {role_ids}` (recent MFA), `GET\|POST roles`, `PATCH roles/{id}`, `POST roles/{id}/archive\|restore`, `GET permissions` |
| `audit.view` | `GET audit-logs` (`action` prefix, `actor_type`, `actor_id`, `from`, `to`) |

Errors specific to administration: 403 `PRIVILEGE_ESCALATION`, `SELF_ESCALATION`, `PROTECTED_ROLE`, `SELF_ACTION`, `REAUTH_REQUIRED`; 409 `LAST_SUPER_ADMIN`, `REPORT_STATE_CONFLICT`, `REVIEW_STATE_CONFLICT`, `CATEGORY_KIND_LOCKED`, `LOCATION_IN_USE`, `ALREADY_SUSPENDED`.

## Expenses (optional 7B) — `/api/v1/user/activities/{trip}/*`
Retained members of a published or completed **trip** only (others: 404; non-trip: 409 `EXPENSES_NOT_AVAILABLE`). Amounts are integer paisa, NPR. Nothing here moves money.

| Method | Path | Input | Notes |
|---|---|---|---|
| GET | `expenses` | — | `{currency, frozen, balances[{user_id, balance_minor}], expenses[…]}`; balances sum to 0 |
| POST | `expenses` | `title, amount_minor, paid_by_user_id, consent_confirmed: true`, and **either** `shares[{user_id, amount_minor}]` (must sum exactly; 422 `SHARES_MISMATCH`) **or** `participant_ids[]` (equal split, remainder by ascending id) | members only (422 `NOT_A_MEMBER`); 409 `LEDGER_FROZEN` once a settlement exists |
| POST | `expenses/{id}/void` | — | creator only; not when frozen |
| GET | `settlement-suggestions` | — | A6: `[{from, to, amount}]` |
| GET | `settlements` | — | |
| POST | `settlements` | `to_user_id, amount_minor` | payer = you; ≤ outstanding incl. pending (409 `OVER_SETTLEMENT`) |
| POST | `settlements/{id}/confirm` | — | receiver only; re-validated; 409 if not pending |
| POST | `settlements/{id}/cancel` | — | payer or receiver, pending only |
