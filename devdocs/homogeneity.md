## homogeneity.md — Dive Group Homogeneity Assessment

### Why this exists

A palanquée (dive buddy group) is unsafe not just when an individual diver is unfit, but when the *mix* is wrong: a fast-air-consuming diver paired with a careful one forces an early surface for everyone, a nervous diver paired with confident ones gets rushed, and an all-junior group has no one to catch a problem early. Bureau members assembling groups for an event can't mentally cross-check every pair on every axis, especially for larger events with several palanquées. `HomogeneityAssessmentService` (`app/Services/Homogeneity/HomogeneityAssessmentService.php`) automates that cross-check as an advisory score, surfaced by `DiveGroupController::validateGroups()` (`app/Http/Controllers/DiveGroupController.php:142`) alongside hard rule violations, and by `SwapSuggestionService` (`app/Services/SwapSuggestionService.php`) to propose member swaps that raise the score. It is deliberately advisory, not a gate — unlike `DiveGroupRule` violations, nothing blocks publishing a low-scoring group.

## Overview

Evaluates how well-matched a group of divers is for diving together. Produces a 0–100 score with Green/Orange status, detailed factors explaining score deductions, and recommendations. Used by the dive group planner to warn when palanquées are mismatched.

## Architecture (5 files in `Services/Homogeneity/`)

| File | Purpose |
|------|---------|
| `HomogeneityAssessmentService` | Main engine — assess() entry point |
| `HomogeneityPolicy` | Configurable thresholds (warning/strong gaps) |
| `DiveContext` | Dive conditions (planned_depth, water_temp, environment) |
| `HomogeneityFactor` | Single score factor (type, impact, label, detail, related divers) |
| `HomogeneityAssessmentResult` | Final result (score, status, factors[], recommendations[]) |

## Entry Point

```php
$service = new HomogeneityAssessmentService(new HomogeneityPolicy);
$result = $service->assess($divers, new DiveContext(plannedDepth: 30, waterTempCelsius: 14.0, environment: 'quarry'));
// $result->score: 0-100
// $result->status: Green | Orange
// $result->factors: HomogeneityFactor[]
// $result->recommendations: string[]
```

## Diver Profile Input

Each diver is an array with:
| Key | Type | Purpose |
|-----|------|---------|
| `airConsumption` | float 0-1 | Normalized air consumption rate |
| `easeLevel` | float 0-1 | Comfort/ease in water |
| `primaryIntent` | string | Dive purpose (exploration, training, photo, fun) |
| `isPhotographer` | bool | Photographer flag — **declared, unused**: no scoring logic reads it (see Key decisions) |
| `certRank` | int | Certification level rank — **declared, unused** |
| `totalDives` | int | Lifetime dive count — used for the junior-load factor |
| `lastDiveWeeksAgo` | int | Weeks since last dive — **declared, unused** |
| `age` | int | Age in years — **declared, unused** by the service itself (callers derive `isFragile` from it before calling in) |
| `isFragile` | bool | Special health considerations — used for the cold/fragility factor |

## Scoring Algorithm

### Phase 1: Pair-wise Comparisons

For every pair of divers (i, j):
- **Air consumption gap**: warns at 0.25 difference, strong penalty at 0.40
- **Ease level gap**: warns at 0.20, strong at 0.35
- **Intent mismatch**: penalty when primary_intent differs

Note: `HomogeneityFactorType` also declares `Pace`, `TaskConflict`, `AutonomyReturn`, `FragilityCluster`, `RecencyCluster`, and `GroupTaskConflict` cases (`app/Enums/HomogeneityFactorType.php:12-17`), and the diver profile carries `isPhotographer`/`certRank`/`lastDiveWeeksAgo`. None of these are emitted or read by `HomogeneityAssessmentService` today — an earlier doc revision described a "photographer mixing" factor that does not exist in the current code. Treat these as reserved for future factors, not implemented behavior.

Pair penalties scaled by pair count: `pairScale = min(1.0, 3 / pairCount)`. Reference: 3 divers = 3 pairs = scale 1.0. Prevents larger groups from accumulating disproportionate penalties.

### Phase 2: Group-level Factors

Applied once (not per-pair):
- Experience disparity across the group
- Fragile diver considerations
- Cold water + depth combinations

### Phase 3: Family Caps

Factor types are grouped by family prefix:
| Family | Max Total Penalty |
|--------|-------------------|
| `air` | -30 |
| `ease` | -30 |
| `intent` | -25 |

Prevents opaque double-penalty stacking (e.g., two air-related factors can't exceed -30 total).

### Final Score

```
score = 100 + sum(all factor scoreImpacts)
score = max(0, min(100, score))
status = score > policy.orangeThreshold(79) ? Green : Orange
```

## Policy Configuration

```php
new HomogeneityPolicy(
    airGapWarning: 0.25,    // Air consumption difference to start penalizing
    airGapStrong: 0.40,     // Air consumption difference for strong penalty
    easeGapWarning: 0.20,   // Ease level difference to start penalizing
    easeGapStrong: 0.35,    // Ease level difference for strong penalty
    fragileEaseThreshold: 0.70,  // declared, unused — no code reads this field
    orangeThreshold: 79,    // Score at or below which status becomes Orange
)
```

## Status Levels

| Status | Score Range | Meaning |
|--------|-------------|---------|
| Green | 80–100 | Group is well-matched |
| Orange | 0–79 | Potential issues — review recommendations |

**Note**: No RED status in this layer. Red requires explicit club policy decisions beyond algorithmic assessment.

## Edge Cases

- 0 divers → score 0, Orange, "Aucun plongeur" message
- 1 diver → score 100, Green, no factors (trivially homogeneous)

## DiveContext

```php
new DiveContext(
    plannedDepth: 30,          // meters
    waterTempCelsius: 14.0,    // degrees Celsius
    environment: 'quarry',     // quarry | sea | lake
)
```

`plannedDepth` drives the deep-air factor (≥30m + a high air consumer) and `waterTempCelsius` drives the cold-fragility factor (≤10°C + a fragile diver). `environment` is accepted and stored but **not read anywhere in `HomogeneityAssessmentService`** — it has no effect on scoring today.

## Callers

- `DiveGroupController::validateGroups()` (`app/Http/Controllers/DiveGroupController.php:142-185`) runs the assessment for every group of an event alongside `DiveGroupRule` checks and returns both as JSON; `buildDiverProfile()` (same file, `:188-207`) maps a `User` to the profile array, including the `isFragile` derivation (age ≥65 or <16).
- `SwapSuggestionService::suggest()` (`app/Services/SwapSuggestionService.php`) re-runs the assessment for every candidate member swap between two groups (excluding leaders) and keeps the best-scoring swap per group pair, greedy single-pass, O(g² × m²).

## Key decisions

- **No RED status; only GREEN/ORANGE.** `HomogeneityAssessmentService::resolveStatus()` (`app/Services/Homogeneity/HomogeneityAssessmentService.php:277-282`) only maps to `AssessmentStatus::Orange`/`Green`, and the enum itself (`app/Enums/AssessmentStatus.php`) has no `Red` case — documented in the class docblock as "Fix #2". Why: a hard "unsafe" verdict is a club policy decision (e.g. a federation rule), not something this advisory algorithm should assert.
- **Pair penalties are scaled down for larger groups** via `pairScale = min(1.0, 3 / pairCount)` (`HomogeneityAssessmentService.php:67-69`, "Fix #4"). Why: comparing every pair means penalty count grows combinatorially with group size; without scaling, a 6-diver group with mild mismatches would score far worse than a 3-diver group with the same mismatches even though neither is more "dangerous".
- **Per-family penalty caps** (`air` ≤ -30, `ease` ≤ -30, `intent` ≤ -25) are enforced in `capFamilies()` (`HomogeneityAssessmentService.php:211-232`, "Fix #1") by proportionally rescaling all factors in an over-cap family. Why: stops several small pairwise penalties in the same dimension from silently compounding into a score drop that looks arbitrary to the person reading the factor list.
- **0/1-diver edge cases are special-cased** before any scoring runs (`HomogeneityAssessmentService.php:40-62`, "Fix #3"): empty group → score 0/Orange with a French "no diver" message; single diver → score 100/Green, no factors. Why: a palanquée of one has nothing to be heterogeneous *against*, and an empty group is a data/UI state, not a diving-safety case.
- **Recommendations are intensity-aware, not just present/absent** (`buildRecommendations()`, `HomogeneityAssessmentService.php:245-267`, "Fix #8"): e.g. air-family penalty ≤ -20 recommends recomposing the group, ≤ -8 only recommends monitoring air during the dive. Why: a bureau member needs a different action for "borderline" vs. "clearly mismatched", not a single generic warning.
- **Several declared inputs are dead code**: `isPhotographer`, `certRank`, `lastDiveWeeksAgo`, `age` on the diver profile, `fragileEaseThreshold` on `HomogeneityPolicy`, `environment` on `DiveContext`, and six `HomogeneityFactorType` cases (`Pace`, `TaskConflict`, `AutonomyReturn`, `FragilityCluster`, `RecencyCluster`, `GroupTaskConflict`) are all defined but never read or emitted by `HomogeneityAssessmentService`. This looks like scaffolding left from a planned richer scoring model (the enum cases read as more factor types than were ever implemented) — verify with the author before relying on any of them.

## Test coverage

- `tests/Unit/HomogeneityAssessmentServiceTest.php` — the only automated coverage for this feature. Covers: 0/1-diver edge cases, identical divers scoring 100, air-gap and ease-gap penalties, intent mismatch, deep-dive + high-air-consumer penalty (present at ≥30m, absent below), cold water + fragile diver penalty (present at ≤10°C, absent above), all-junior-divers penalty vs. mixed-experience group, 3+ intent dispersion, score floor at 0 under a worst-case all-mismatched group, a custom `HomogeneityPolicy` orange threshold, and that recommendations are non-empty when penalties exist.
- No feature/HTTP-level test exercises `DiveGroupController::validateGroups()`'s homogeneity JSON output or `SwapSuggestionService::suggest()` directly — only the underlying scoring service is unit-tested.
