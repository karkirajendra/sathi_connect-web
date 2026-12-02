# Algorithm Evaluation

Status: **Phase 5 implemented and measured (2026-12-02).** Every number below is real output from this machine (PHP 8.4.28, MySQL 8.0.46). Synthetic data proves correctness and runtime, **not** real-world relevance or user satisfaction (blueprint §1.3, §28).

## Classification (blueprint §18 acceptance: "document which methods are formulas, heuristics or algorithms")
| ID | Class | Method | Type |
|---|---|---|---|
| A1 | `InterestSimilarity` | Jaccard \|A∩B\| / \|A∪B\| over de-duplicated IDs, O(a+b) | formula (set similarity) |
| A2 | `GeoDistance` | Haversine great-circle distance (R = 6371 km), proximity max(0, 1−d/r) | formula |
| A3 | `TimeOverlap` | half-open interval overlap; merge + two-pointer sweep for time Jaccard; activity coverage; ride pickup proximity | algorithm (sort/merge/sweep) + formulas |
| A4 | `RouteMatcher` | ordered route matching via location index, O(s) build + O(1) lookup | algorithm (hard filter) |
| A5 | `CompatibilityScorer` + `RecommendationService` | weighted multi-criteria score 100·Σwᵢfᵢ with neutral unknowns, known coverage, deterministic ranking | heuristic scoring + sorting O(n log n) |
| A6 | `DebtSettlement` | greedy largest-debtor/largest-creditor with max-heaps, O(n log n); valid, not minimal | algorithm (greedy) — implemented in Phase 7B |

## Pipeline (blueprint §18)
1. Bounded SQL candidate pool (`candidate_limit`, default 500; limit + 1 → `truncated`).
2. Strict eligibility before scoring:
   - **people:** active, verified, adult, opted in, not self, no block either way, not already pending or connected;
   - **activities:** published, upcoming, not full, not involved, experience hard check (unknown never qualifies), strict budget cap, local-walk radius hard limit;
   - **rides:** A4 order + window + seats + blocks.
3. Features in [0,1]; unknown = `null` → neutral 0.5 + `Not provided` reason; `known_coverage` reported (`limited_data` when < 0.5).
4. Weights from the **active** `matching_settings` version only (never client-supplied); versions are immutable; activation is a locked swap.
5. Ranking: score ↓, coverage ↓, then a stable key (people: id; activities: start, id; rides: pickup time, id).

**Design choices recorded:**
- Friend location uses the candidate's area only if they enabled `show_area`.
- Trips use a soft proximity radius `trip_proximity_radius_km` (25, configurable).
- The ride budget feature is constant (all rides free), so it cannot distinguish rides (blueprint §19 note).

## Correctness evidence
- **Unit tests (35)**, including the blueprint worked examples:
  - Jaccard {hike, cycle, photo, football} vs {hike, cycle, photo, camp} = **0.6**;
  - hike features (.8, .9, 1, 1, 1) × weights (.25, .10, .20, .20, .25) = **94.0**;
  - London→Paris Haversine **343.56 ± 0.5 km**; 1° latitude = 111.195 km; antipodal = π·6371;
  - time Jaccard 1/3, coverage 0.25 (30 min of 2 h), proximity midpoint 1 / edge 0 / zero-width exact;
  - invalid weight sets rejected.
- **Integration tests (9 + scale):** exclusions (blocked, opt-out, pending connection, inactive, full, budget, experience, radius, blocked host, own, reverse ride); ranking and explanations; deterministic id tie-break; neutral 50.0 with zero coverage; activation of a new version changes order and the reported version; 503 when unconfigured; baseline-vs-weighted disagreement fixture.

## Baseline comparison on seeded demo data (`php artisan sathi:matching:evaluate`)
Weighted A5 people ranking vs. baseline "common-interest count" (blueprint §28) over the **same** eligible pool:

| Metric | Value |
|---|---|
| Viewers evaluated | 24 |
| Mean eligible candidates per viewer | 21.9 |
| Mean overlap@5 | 0.525 |
| Mean overlap@3 | 0.500 |
| Top-1 agreement | 0.583 |
| Latency p50 / p95 | 30.6 ms / 35.0 ms |
| Queries per request (max) | 13 |

Interpretation: the weighted ranking agrees with interest counting about half the time; location, availability and category preference change the order. **This does not show the weighted ranking is better.** That requires graded human judgments (precision@5 / nDCG@5), which do not exist for synthetic users and must come from a consenting pilot. Weights were **not** tuned on any judgments.

## Scale (`RecommendationScaleTest`)
505 eligible candidates (cap 500, `truncated = true`): **231–252 ms** across 5 runs, a **constant 13 queries** (no N+1). This is well under the blueprint's local goal of p95 < 2 s at 500 candidates, which remains a test goal, not a guarantee.


## A4 — Ordered route matching (implemented in Phase 4)
`App\Services\Matching\RouteMatcher` is a pure function. It indexes stops by location in O(s) and answers each lookup in O(1). It returns `{eligible, reason, pickup?, dropoff?}`; reasons are `ordered_route_match`, `wrong_direction`, `pickup_not_on_route`, `dropoff_not_on_route`, `pickup_time_outside_window`, `pickup_equals_dropoff`, `invalid_window`.
- **Used by:** ride search (after the SQL pre-filter, as defence in depth and to explain each match) and seat request/acceptance validation.
- **Correctness:** `RouteMatcherTest` (10 fixtures, all pass) and `RideSharingTest` (the A→B→C→D viva scenario).
- **Baseline comparison** (unordered same-origin/destination check, blueprint §28): Phase 5/9.

## A6 — Greedy debt settlement (Phase 7B)
- **Correctness:** `DebtSettlementTest` (6 tests).
  - Blueprint example: Ram 2000 / Sita 1000 / Hari 500 / Gita 500 NPR, equal share 1000, gives exactly two transfers: Hari→Ram 500 and Gita→Ram 500.
  - A 5-person fixture clears every balance in ≤ n − 1 transfers.
  - Ties go by ascending id; non-zero-sum input is rejected.
- **Baseline (§28):** naive pairwise repayment to each payer would need up to (n−1)·payers transfers; greedy needs at most n − 1. No global-minimum claim: minimising the transfer count is NP-hard in general.
