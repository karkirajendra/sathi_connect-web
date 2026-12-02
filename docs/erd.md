# ERD (as implemented)

Generated from the Phase 1 migrations; reviewed against blueprint §10. Differences from the blueprint diagram are marked in `database-design.md` (Deviations). For readability this shows primary relationships only; actor columns such as `created_by_admin_user_id` are listed in the dictionary.

```mermaid
erDiagram
    ADMIN_USERS ||--o{ ADMIN_ROLE_USER : "admin_user_id"
    ADMIN_ROLES ||--o{ ADMIN_ROLE_USER : "admin_role_id"
    ADMIN_ROLES ||--o{ ADMIN_PERMISSION_ROLE : "admin_role_id"
    ADMIN_PERMISSIONS ||--o{ ADMIN_PERMISSION_ROLE : "admin_permission_id"
    ADMIN_USERS ||--o{ AUDIT_LOGS : "actor_admin_user_id (xor)"
    USERS ||--o{ AUDIT_LOGS : "actor_user_id (xor)"
    ADMIN_USERS ||--o{ MATCHING_SETTINGS : "created_by"

    USERS ||--|| PROFILES : "user_id UQ"
    LOCATIONS ||--o{ PROFILES : "location_id (public area)"
    USERS ||--o{ USER_INTERESTS : ""
    INTERESTS ||--o{ USER_INTERESTS : ""
    USERS ||--o{ USER_CATEGORY_PREFERENCES : ""
    ACTIVITY_CATEGORIES ||--o{ USER_CATEGORY_PREFERENCES : ""
    USERS ||--o{ AVAILABILITIES : "private"

    USERS ||--o{ ACTIVITIES : "host_user_id"
    ACTIVITY_CATEGORIES ||--o{ ACTIVITIES : "kind local/trip/ride"
    LOCATIONS ||--o{ ACTIVITIES : "meeting / destination"
    ACTIVITIES ||--o{ ACTIVITY_INTERESTS : ""
    INTERESTS ||--o{ ACTIVITY_INTERESTS : ""
    ACTIVITIES ||--o{ ITINERARY_STOPS : "position UQ"
    ACTIVITIES ||--o{ JOIN_REQUESTS : "UQ activity+requester"
    USERS ||--o{ JOIN_REQUESTS : "requester_user_id"
    ACTIVITIES ||--o{ ACTIVITY_MEMBERS : "one host (generated UQ)"
    USERS ||--o{ ACTIVITY_MEMBERS : ""

    ACTIVITIES ||--o| RIDES : "activity_id UQ"
    RIDES ||--o{ RIDE_STOPS : "ordered, UQ position & location"
    LOCATIONS ||--o{ RIDE_STOPS : ""
    RIDES ||--o{ RIDE_RESERVATIONS : ""
    JOIN_REQUESTS ||--o| RIDE_RESERVATIONS : "(id, requester) = (join_request_id, passenger)"
    RIDE_STOPS ||--o{ RIDE_RESERVATIONS : "(ride_id, pickup/dropoff) same ride"

    USERS ||--o{ CONNECTIONS : "user_low_id < user_high_id"
    USERS ||--o{ BLOCKS : "blocker / blocked"
    CONNECTIONS ||--o| CONVERSATIONS : "kind=direct"
    ACTIVITIES ||--o| CONVERSATIONS : "kind=activity"
    CONVERSATIONS ||--o{ CONVERSATION_MEMBERS : "authorization"
    USERS ||--o{ CONVERSATION_MEMBERS : ""
    CONVERSATION_MEMBERS ||--o{ MESSAGES : "(conversation_id, sender_user_id)"
    MESSAGES ||--o{ CONVERSATION_MEMBERS : "(conversation_id, last_read) same conversation"

    USERS ||--o{ REPORTS : "reporter"
    REPORTS }o--o| USERS : "target: reported_user (one of 3)"
    REPORTS }o--o| ACTIVITIES : "target: activity"
    REPORTS }o--o| MESSAGES : "target: message"
    ADMIN_USERS ||--o{ REPORTS : "assigned_admin_user_id"
    ACTIVITIES ||--o{ REVIEWS : ""
    USERS ||--o{ REVIEWS : "reviewer / reviewee"
    ADMIN_USERS ||--o{ MODERATION_ACTIONS : "performed by"
    MODERATION_ACTIONS }o--o| USERS : "target (one of 3)"
    MODERATION_ACTIONS }o--o| ACTIVITIES : "target"
    MODERATION_ACTIONS }o--o| REVIEWS : "target (added)"
    REPORTS ||--o{ MODERATION_ACTIONS : "report_id?"

    ACTIVITIES ||--o{ EXPENSES : "optional 7B"
    EXPENSES ||--o{ EXPENSE_SHARES : "UQ expense+user"
    USERS ||--o{ EXPENSE_SHARES : ""
    ACTIVITIES ||--o{ SETTLEMENTS : "from != to"
```

`NOTIFICATIONS` (Laravel native) is polymorphic: `notifiable_type` is `user` or `admin`, enforced by the morph map. It is omitted from the diagram.

**Review status:** Checked against blueprint §10 on 2026-12-02. All blueprint relationships are present. The additions are listed above.
