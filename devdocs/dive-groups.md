## dive-groups.md — Dive Group Planner

### Why this exists

French-system clubs (FFESSM/CMAS) are legally required to produce a "fiche de sécurité" before every open-water dive — a safety sheet naming each buddy group ("palanquée"), its leader, planned depth, and the emergency info needed if something goes wrong. Building that sheet by hand means someone checking every diver's certification level against the depth/leader rules for every group, every outing. The planner automates that match-up and flags violations before the dive, and layers on a "homogeneity" score (air consumption, experience, comfort) that the legal rules don't cover but still matters for a safe, enjoyable group.

## Overview

Trello-style drag-and-drop interface for organizing dive buddy pairs ("palanquées") per event. Auto-proposal engine respects federation-scoped rules (global/FFESSM/LIFRAS/PADI/BSAC) on group composition, depth limits, and leader qualifications. Produces the "fiche de sécurité" safety sheet.

## Data Model

| Table | Purpose | Key Columns |
|-------|---------|-------------|
| `dive_groups` | Group definitions per event | id, event_id, name, dive_mode (supervised/autonomous), purpose, planned_depth, planned_duration, gas_mix, line_number, planned_entry_time, planned_exit_time, notes, created_by |
| `dive_group_members` | Diver↔group assignments | dive_group_id, user_id, role (leader/diver) |
| `dive_group_rules` | Federation rule definitions | name, scope, diver_condition, dive_mode, min_leader_rank, leader_category, max_depth, max_group_size, description, is_active |

## Dive Modes

- **supervised** — led by an instructor (E1-E4), divers below autonomous level
- **autonomous** — led by a strong diver (PA40/N3+), all members at autonomous level

## Member Roles (in group)

- `leader` — responsible for the group, must meet min_leader_rank
- `diver` — regular diver assigned to follow the leader (`DiveGroupMember.role`, not a separate `member` value)

## Controller: `DiveGroupController`

Extensive controller (420 lines) handling:

| Action | Purpose |
|--------|---------|
| Index per event | Display Trello-style board of groups + unassigned pool |
| Create group | Manual group creation with dive parameters |
| Auto-propose | Run `DiveGroupProposalService` to generate optimal groups |
| Add/remove member | Drag-and-drop member between groups |
| Edit group params | Update depth, duration, gas, entry/exit times |
| Delete group | Dissolve group, members return to unassigned pool |
| Safety sheet (PDF) | Generate "fiche de sécurité" for the dive director |

## `DiveGroupProposalService` Algorithm

### Phase 1: Supervised Groups (weakest divers first)
1. Build profile for each confirmed participant (rank, certifications, can_lead flag)
2. Separate into leaders (instructors + high-rank) and regular divers
3. Sort divers by rank ascending (weakest first — they need most supervision)
4. For each leader (strongest first):
   - Assign up to 3 divers that this leader can supervise at the planned depth
   - Match using `findRule()` against active `dive_group_rules`
   - Create supervised group

### Phase 2: Autonomous Groups (remaining qualified divers)
1. Filter unassigned divers with rank ≥ 30 (N2+/PA20+)
2. Sort by rank descending (strongest leads)
3. Group into pairs or triplets (max 3 for autonomous)
4. Respect autonomous depth limits from rules

### Output
```php
['groups' => [...], 'unassigned' => [...], 'warnings' => [...]]
```

Warnings include: "No rule found for diver X at depth Y", "Insufficient leaders", etc.

## Rules Engine (`dive_group_rules`)

39 rules seeded, split by `scope` (global: 7, FFESSM: 11, LIFRAS: 11, PADI: 3, BSAC: 7) — `DiveGroupProposalService.php:48` currently loads `DiveGroupRule::active()->get()` with no scope filter, so all active rules apply regardless of which federation's rules a club actually follows (no `primary_federation` setting exists yet — see `devdocs/dive-group-federation-rules.md` for the per-federation strategy proposal). Rules cover:
- Beginner divers (N1/PE20) — require E2+ leader, max depth 20m, max group 4
- Intermediate (N2/PA20) — require GP/N4+ or autonomous if paired, max 40m
- Advanced (N3/PA60) — autonomous, max 60m
- Instructor-led training — specific rank requirements
- Night dives, decompression, enriched air — special constraints

### Rule Fields
- `scope` — which context (open_water, pool, training)
- `diver_condition` — certification level requirement for group members
- `dive_mode` — supervised or autonomous
- `min_leader_rank` — minimum rank integer the leader must have
- `leader_category` — instructor, GP (guide de palanquée), or diver
- `max_depth` — maximum allowed depth in meters
- `max_group_size` — maximum divers per group (leader excluded)

## Homogeneity Assessment & Swap Suggestions

Separate from — and independent of — the federation rules engine. `DiveGroupController::validateGroups()` runs both for every group: rule violations (legal/safety) and a `HomogeneityAssessmentService::assess()` score (practical fit) built from each diver's air consumption, ease level, primary intent, photographer flag, experience, and fragility (age-based).

- Pairwise penalties (air-consumption gap, ease-level gap, differing intent) are scaled by pair count so a bigger group isn't punished just for having more pairs to compare (`HomogeneityAssessmentService.php:67-69`).
- Per-factor-family caps (air/ease/intent) stop several small penalties in the same family from silently stacking into one opaque score (`HomogeneityAssessmentService.php:21-26, 211-232`).
- Only `Green`/`Orange` statuses exist at this layer — `Red` is deliberately withheld until there's an explicit club policy to gate it (`HomogeneityAssessmentService.php:274-282`).
- `SwapSuggestionService::suggest()` greedily tries swapping every non-leader member between every pair of groups and keeps whichever single swap most improves the combined score, up to 5 suggestions above a minimum-improvement threshold of 3 points (`SwapSuggestionService.php:22-24, 68-119`) — O(groups² × members²), fine at palanquée scale.
- Both services read `$event->diveSite->water_temperature` for cold-water penalties, but that column doesn't exist in any `dive_sites` migration or the model's `$fillable` — it is always `null`, so both callers always fall back to their hardcoded `15.0` default (`DiveGroupController.php:164`, `SwapSuggestionService.php:47`; see `devdocs/dive-sites.md`).

## Admin: `DiveGroupRuleController`

Bureau can view, create, edit, and deactivate rules via `/admin/dive-group-rules`.

## Seeder: `DiveGroupRuleSeeder`

Seeds 39 rules across global, FFESSM, LIFRAS, PADI, and BSAC scopes.

## UI

Trello-style board:
- Each column = one dive group (with depth, duration, gas shown)
- Cards = divers (showing name, cert level, role badge)
- Unassigned pool at the left
- Drag cards between columns to reassign
- "Auto-propose" button runs the algorithm and populates groups

## Access Control

The whole planner sits behind a dedicated `can:manage dive groups` route-middleware gate (`routes/web.php:367-380`), currently granted to `bureau_master` only (`database/migrations/2026_09_11_090000_gate_unreleased_features_bureau_master.php`) — "still being built out," per that migration's comment, so it isn't opened to the rest of the bureau or to instructors yet even though they lead the dives it plans. `DiveGroupController::canView()` (`DiveGroupController.php:412-419`) already contains logic to additionally allow `instructor`/`instructor_apnea`/`assistant` roles, but that branch is currently unreachable — the route gate rejects those roles before the controller ever runs.

### Key decisions

- **No scope filtering on rule matching** — `DiveGroupProposalService.php:48` loads every active rule regardless of federation, and `DiveGroupController::checkGroup()` (`DiveGroupController.php:325-335`) does prefer federation-specific over `global` rules but still considers every federation's rules for every diver. Why: there's no `primary_federation` club setting yet to filter against — see `devdocs/dive-group-federation-rules.md`.
- **`matchesDiver()` only understands 4 condition forms** — `no_cert`, `any`, `max_rank:N`, `min_rank:N` (`DiveGroupRule.php:41-57`). Most FFESSM/LIFRAS seed rows use named conditions instead (`PE12`, `PE20`, `NB`, `GP_N4`, …, `DiveGroupRuleSeeder.php:37-50`), which fall through to `return false` — those rules never actually match a diver today.
- **Access gated by a dedicated permission, not role checks** — see Access Control above. Why: lets the feature be opened up to more roles later without a code change, same pattern as `manage partnerships`/`manage equipment`.
- **Homogeneity scoring caps Red out** — see Homogeneity section above (`HomogeneityAssessmentService.php:274-282`). Why: a hard "unsafe" verdict needs an explicit policy decision the club hasn't made yet; today the tool only ever advises.
- **Fixed group-size constant in the proposal algorithm** — `DiveGroupProposalService::MAX_DIVERS_PER_GROUP = 3` (`DiveGroupProposalService.php:36`) is hardcoded rather than read from `dive_group_rules.max_group_size`, even though `checkGroup()` does check `max_group_size` from the DB when validating an already-built group (`DiveGroupController.php:362-367`). The proposer and the validator can therefore disagree on what's an allowed group size.

### Test coverage

- `tests/Unit/DiveGroupRuleTest.php` — `matchesDiver()` (no_cert/any/max_rank/min_rank/unknown-condition) and `leaderSatisfied()` (rank threshold, instructor-category requirement, null rank).
- `tests/Unit/HomogeneityAssessmentServiceTest.php` — empty/single-diver edge cases, air/ease-gap and intent-mismatch penalties, deep-dive + high-consumer and cold-water + fragile-diver aggravations, all-junior-group penalty, intent dispersion, score floor at 0, custom policy thresholds, and recommendation generation.
- `tests/Feature/DiveGroupPlannerAccessTest.php` — route-level access: plain members and instructors get 403 on the planner and its validation endpoint; `bureau_master` gets through.
- Not currently covered by an automated test: `DiveGroupProposalService::propose()`'s two-phase grouping algorithm and `SwapSuggestionService::suggest()` — both are exercised only via the controller's JSON endpoints, with no dedicated test file.
