# SathiConnect: Viva Guide

This is a guide for explaining SathiConnect in a viva: what it does, how it is built, how the algorithms work, and how each claim is backed by evidence. Each section ends with the files to open if an examiner asks to see the code.

Measured numbers come from `docs/algorithm-evaluation.md` and `docs/testing-report.md`, and from the test runs on 2026-12-03 (335 PHP tests, 3,770 assertions; 26 frontend tests). Re-run them before the viva (§8) and quote those results.

---

## 1. The one-minute pitch

> SathiConnect helps adults in Nepal find people for walks, hikes, trips and shared rides.
> Members verify their identity once. They find plans that match their interests, area and free time, and they request to join. The host decides who joins.
> Accepted members get a group chat, reminders, trip updates and shared expenses.
> Rides are free carpools: there are no fares, payments or commissions, and the app never tracks anyone's live location.
> Every suggestion explains why it was made, and every safety-critical rule is enforced on the server and covered by tests.

Three ideas to repeat:

1. **Safety first.** Identity verification, host approval, public meeting points, block and report, and no live GPS.
2. **Explainable matching.** A score out of 100, with reasons such as "Matches your interests: hiking, photography".
3. **Correct under concurrency.** Two people can never take the last seat at the same moment (§5).

---

## 2. Architecture in one picture

```
 Browser (member)                         Browser (staff)
 Vue 3 + Inertia pages                    Vue 3 admin SPA (separate repo)
 sathiconnect.local                       portal.sathiconnect.local
        │  same-origin JSON + session cookie + CSRF  │
        ▼                                            ▼
 ┌──────────────────────── Laravel 13 (PHP 8.4) ───────────────────────┐
 │ routes/user.php  routes/public.php            routes/admin.php      │
 │   middleware: portal host, auth, email verified, identity, throttle │
 │ Controllers (thin) → FormRequests (validation) → Policies (access)  │
 │ Services (business rules, DB transactions, row locks)               │
 │ Matching algorithms A1–A6 (pure PHP classes, unit-tested)           │
 │ Notifications → database (bell) + queue → Web Push / email          │
 │ Scheduler: reminders, ride series, stale requests, weekly digest    │
 └─────────────────────────────────────────────────────────────────────┘
        │                        │                        │
     MySQL 8               Queue worker             Laravel Reverb
  (one database)        (push, email, alerts)    (live chat over WebSocket)
```

**Why it is built this way**

- **One backend, two frontends.** The member and staff portals are separate apps on separate hostnames, with separate cookies. They share one database and one set of business rules.
- **Thin controllers, fat services.** A controller only validates the input and calls a service. The service holds the rule, such as "only the host can accept". So the rule exists in exactly one place.
- **Sessions with CSRF, not tokens in localStorage.** A cross-site scripting bug cannot steal a session token, because none is stored where JavaScript can read it.
- **Two identity tables.** Members are in `users` and staff in `admin_users`, with separate guards. A member account can never become an admin by flipping a flag. Admins also cannot read private messages.

*Code:* `bootstrap/app.php`, `routes/`, `app/Services/`, `docs/architecture.md`.

---

## 3. Walk-through: what happens when someone requests to join a plan

1. The browser sends `POST /api/v1/user/activities/12/requests` with the session cookie and the `X-XSRF-TOKEN` header.
2. Middleware checks, in order:
   - the right host (member portal, not admin);
   - signed in, with a verified email;
   - **identity verified** by staff;
   - a rate limit (`throttle:requests`).
3. `MembershipController::join` validates the optional message and calls `MembershipService`.
4. The service opens a **database transaction**. It then locks rows in a fixed order: the users involved, then the activity, then the ride (§5).
5. It checks the rules:
   - the plan is published and has not started;
   - the requester is not the host and not already in;
   - nobody has blocked anybody;
   - the experience level is high enough;
   - there is space.
6. It saves the request and writes an **audit log** entry.
7. It notifies the host:
   - **in-app**: a row for the bell icon;
   - **queued**: a push notification to the host's phone, sent only if the host's notification settings allow it and it isn't their quiet hours.
8. If the ride has **instant booking** turned on, the service accepts the request straight away. In that case the seat is reserved and the member joins the group chat in the same transaction.

*Code:* `app/Services/Activity/MembershipService.php`, `ActivityLocks.php`, `app/Notifications/Activity/ActivityNotification.php`.

---

## 4. The algorithms

The examiners will want to know which parts are formulas, which are heuristics and which are algorithms. This table is the answer.

| ID | Name | Type | One-line idea |
|---|---|---|---|
| A1 | Interest similarity | formula | Jaccard index: shared interests ÷ all interests |
| A2 | Geographic distance | formula | Haversine great-circle distance; closer gives a higher score |
| A3 | Time overlap | algorithm | Sort and merge free-time intervals, then sweep with two pointers |
| A4 | Ordered route matching | algorithm | Pickup must come **before** drop-off on the driver's route |
| A5 | Compatibility score | heuristic + sort | Weighted sum of A1–A3 and preferences, 0–100, with reasons |
| A6 | Expense settlement | greedy algorithm | Largest debtor pays largest creditor, using max-heaps |

### A1 — Jaccard similarity (worked example)

- Asha likes {hiking, cycling, photography, football}.
- Bikash likes {hiking, cycling, photography, camping}.
- Shared = 3; all distinct = 5; **J = 3/5 = 0.6**.

The cost is O(a + b), using hash sets.

### A2 — Haversine distance

- Haversine gives the distance between two points on a sphere (Earth radius R = 6371 km).
- Proximity score = max(0, 1 − d/r). For example, with a 10 km radius, a place 4 km away scores 0.6.
- A test checks London–Paris = 343.56 km (±0.5).
- **Limitation:** this is a straight-line distance, not a road distance.

### A3 — Time overlap

- Each person's weekly availability is a list of intervals.
- The intervals are sorted and merged. A two-pointer sweep then measures the overlap.
- An activity's **coverage** is the share of the activity that falls inside the member's free time. For example, 30 minutes free during a 2-hour plan gives 0.25.

### A4 — Ordered route matching (the "A→B→C→D" question)

- A demo driver goes Bhaktapur Durbar Square → Suryabinayak → Koteshwor → Tinkune.
- A passenger from Suryabinayak to Tinkune **matches**.
- A passenger from Tinkune to Suryabinayak **does not**: wrong direction, even though both places are on the route.
- How it works:
  1. Build a map from location to stop position, in O(s).
  2. Each lookup is then O(1).
  3. The rule is `position(pickup) < position(dropoff)`, and the pickup time must be inside the passenger's window.
- It returns a **reason**, for example `wrong_direction` or `pickup_not_on_route`, so the interface can explain why a ride doesn't match.
- Search runs in three phases:
  1. SQL finds nearby locations.
  2. An `EXISTS` query keeps only rides with a stop near both ends.
  3. A4 checks the order exactly.

### A5 — Weighted compatibility score (worked example)

- Feature scores (each 0–1): interests 0.8, distance 0.9, time 1, category 1, experience 1.
- Weights: 0.25, 0.10, 0.20, 0.20, 0.25.
- Score = 100 × (0.8·0.25 + 0.9·0.10 + 1·0.20 + 1·0.20 + 1·0.25) = **94.0**.

How it handles real data:

- **Unknown data** (for example, no availability given) counts as a neutral 0.5 and shows the reason "Not provided". The member is not punished for it, but the result is marked `limited_data`.
- **Hard filters run first.** Blocked users, full plans, budget too high, experience too low, and walks outside the radius are removed **before** scoring. A high score can never override a safety rule.
- **Weights come from the database**, from an immutable, versioned `matching_settings` row that staff activate. The browser can never send weights.
- **Ties** are broken by a stable key, so the same input always gives the same order.

### A6 — Settling shared trip expenses

- Ram paid 2000, Sita 1000, Hari 500 and Gita 500. The fair share is 1000 each.
- The greedy algorithm gives **two transfers**: Hari → Ram 500 and Gita → Ram 500.
- It always uses at most n − 1 transfers. Finding the true minimum is NP-hard, so the project claims only "valid and small", not "optimal".

### Newer algorithmic pieces

- **Saved-route alerts (inverted matching).** When a driver publishes a ride, the app does not loop over every saved alert. It first finds the locations reachable from the ride's stops. It then loads only alerts whose pickup and drop-off are among those locations, and runs A4 on each candidate. *Code:* `RideAlertService`, `MatchRideAlerts` job.
- **Waitlist (FIFO).** When a spot opens, the first *k* people in line are notified, where *k* is the number of free spots. A notice is not a reservation: they still have to request the spot. *Code:* `WaitlistService::spotOpened`.
- **Recurring rides.**
  - A template stores stop times as minutes after departure, and the weekdays as a bitmask (Mon = 1, Tue = 2, Wed = 4, …).
  - An hourly job creates the actual rides for the next 14 days.
  - It compares dates as `Y-m-d` strings in Nepal time, so a 6 AM ride never shifts a day because of UTC.
  - *Code:* `RideSeriesService`.
- **Quiet hours across midnight.** A range like 22:00–07:00 is "quiet" when `now ≥ start OR now < end`. A same-day range like 13:00–15:00 uses AND. *Code:* `NotificationPreferences::inQuietHours`.

*Evidence:* `tests/Unit/Matching/*`, `RouteMatcherTest`, `RecommendationScaleTest` (500 candidates in about 230–250 ms with a constant 13 queries), `php artisan sathi:matching:evaluate`.

---

## 5. Correctness under concurrency

The concern: two people click "Request seat" on the last seat at the same moment.

- Every operation that changes capacity runs in a **transaction** and takes a **row lock** (`SELECT … FOR UPDATE`) on the activity.
- So the second request waits, sees zero seats, and is refused.
- **Deadlocks are avoided** because locks are always taken in the same global order: users by ascending ID, then the activity, then the ride (`ActivityLocks`).
- **"Exactly once" jobs.** Reminders and the weekly digest first *claim* their marker with a conditional update, for example `UPDATE … SET reminded_day_at = now WHERE reminded_day_at IS NULL`. Only the run that changed the row sends the message. Two overlapping scheduler runs therefore never send duplicates.
- **The database enforces uniqueness too.** Examples: one vote per member per poll option, one share link per member per ride, no duplicate membership.

---

## 6. Security and privacy decisions (and why)

| Decision | Why |
|---|---|
| Staff verify identity documents; documents are stored privately | Strangers meet in person, so verification lowers the risk. Documents are never public URLs. |
| No live GPS | Location history is sensitive. Trip status ("leaving now", "10 minutes late") gives most of the benefit with none of the tracking. |
| Push notifications never contain message text | Lock screens are visible to anyone nearby. A notice says "New message" and the text stays in the app. |
| Trip share links are random, stored only as a SHA-256 hash, and expire 6 h after the trip | Someone who reads the database still can't rebuild the link. The page is `noindex`, so search engines never list it. |
| Plan photos are streamed only to members; location data is removed on upload | Photos are re-encoded with GD, which drops all EXIF metadata, including the GPS position the phone wrote. |
| Weekly email is opt-in; its unsubscribe link is signed | Changing the user ID in the link fails the signature check (tested). The link can only turn the email **off**. |
| Admins cannot browse private chats | For a reported message, staff see only a few messages around it, and every read is audit-logged (security checklist S34). Even the read-only "View as member" support view hides conversations. |
| Can staff log in as a member? | Only as a read-only, 30-minute "View as member" session: super admin, fresh 2FA, a written reason, audited. It cannot change anything or open chats (deviation D7). |
| Can staff change a member's password? | Yes, for locked-out members (D6). The password is emailed only to the member, never shown to staff, all sessions end, and the member must pick a new one at next sign-in. |
| No women-only rides | That needs gender data, which is sensitive. It was left out deliberately rather than collected without strong safeguards. |

---

## 7. Accessibility and usability

- An automated **axe-core audit** (WCAG 2.1 A/AA rules) of 13 public and member pages, in light and dark themes, reports **0 violations**. Fixes made along the way:
  - grey text that failed contrast;
  - nested `<main>` landmarks;
  - unlabeled star ratings;
  - select boxes whose spoken name didn't include the visible value;
  - dark-theme button text.
- **Keyboard support:**
  - a "Skip to content" link on every page;
  - dialogs trap Tab inside them, close on Escape, and return focus to the button that opened them (covered by a frontend test).
- **Language:** the interface switches between **English and नेपाली**. Anything not yet translated falls back to English, so nothing breaks. Text written by members is never machine-translated.
- **Dark mode, installable app (PWA), browser push notifications.**

---

## 8. Evidence (re-run these before the viva)

```bash
php artisan test               # backend: 335 tests, 3,770 assertions (MySQL)
npm test                       # frontend: 26 Vitest tests (utilities, dialogs, polls, language)
npm run typecheck              # TypeScript, no errors
php artisan sathi:matching:evaluate   # weighted ranking vs. simple interest count
```

**Be honest about what the tests show.** They prove the rules are enforced and the algorithms are correct. They do not prove that people find the suggestions *good*. That needs a pilot with real users who consent, and human ratings (precision@5, nDCG). The weights were **not** tuned on any real data.

---

## 9. Limitations (say them before the examiners do)

- Distances are straight-line distances, not road distances. Landmark coordinates are approximate.
- Recommendation quality has not been validated with real users (see §8).
- Place search relies on public OpenStreetMap Nominatim, limited to 1 request per second.
- The Nepali translation covers the app's navigation, layout and shared controls. Individual pages are still mostly English.
- Rides are not insured or regulated. The app is a meeting tool; it is not a transport company.
- Not yet deployed: it runs on a local Apache + PHP-FPM setup.

---

## 10. Likely questions, short answers

**Why Jaccard and not cosine similarity?**
Interests are yes/no sets, not weighted vectors. For sets, Jaccard is the natural measure, and it is easy to explain ("3 of 5 interests shared").

**Why not machine learning?**
There is no real usage data to train on. Training on synthetic users would only learn the generator. A transparent weighted score can be explained, tested and changed by staff.

**What is the time complexity of a ride search?**
SQL narrows the rides to a bounded candidate pool. A4 is O(s) per ride to build the stop index, then O(1) per lookup. Ranking is O(n log n). The whole search runs in a constant number of queries, with no N+1 problem.

**What stops a member from changing someone else's plan through the API?**
Policies check ownership on the server for every request. Hiding a button in the interface is never the protection.

**What if two people take the last seat at once?**
A row lock inside a transaction (§5). `SeatConcurrencyTest` races two passengers for the final seat; only one wins.

**What happens if the push service is down?**
Push is queued and best effort. Every notice is also stored for the bell icon, so nothing is lost.

**How do you stop spam and abuse?**
Rate limits on requests, identity verification before any interaction, block and report, staff moderation, and an append-only audit log.

**Why does the app store times in UTC?**
Every instant is unambiguous. Times are shown in Nepal time (UTC+5:45), and the frontend tests check that conversion.

---

## 11. Suggested demo (8–10 minutes)

1. **Public site:** switch the language to नेपाली and back, and show the skip link with Tab.
2. Log in as a demo member.
   - Open **Explore**: show the match score and its reasons.
   - Open a plan and request to join.
3. As the host:
   - Accept the request.
   - Show the group chat.
   - Create a **date poll**, vote, then use "Use this date".
4. **Rides:**
   - Search Suryabinayak → Tinkune: the Bhaktapur ride matches.
   - Search Tinkune → Suryabinayak: the Bhaktapur ride is not offered (A4, wrong direction).
   - Show the "Leaving now" trip status and the share-my-trip link.
5. **Settings → Notifications:** channel per category, quiet hours, weekly email.
6. **Admin portal:**
   - Approve an identity document.
   - Open a report: staff see only a few messages around the reported one, and each read is audit-logged. There is no general chat browsing.
7. Finish with the evidence: run `php artisan test` and `npm test`, or show a recent run's output.
