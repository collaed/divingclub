## trip-settlement.md — Trip Cost-Splitting Engine

### Why this exists

Multi-day club trips (e.g. a week at Juan-les-Pins) mix group costs (van rental,
fuel, communal groceries) with per-person costs (extra dives, a drink bought on
someone's own tab) and partial prepayments made months in advance. Doing this
by hand in a spreadsheet after the trip is slow and error-prone, and members
want to know mid-trip whether they're in credit or owe money. This engine
turns receipts + driving/transit choices into one settlement ledger per trip,
with a single invariant (balances sum to zero) that catches arithmetic bugs
before money actually moves.

## Scope

Only for `long_trip` events with `trip_settlement_enabled = true`. Handles shared expenses for multi-day dive trips (van rental, fuel, tolls, groceries).

## Data Model

- `events.trip_settlement_enabled` — boolean, activates the feature
- `events.driver_bounty_total` — total € bounty pool for all drivers (e.g. €600 for 3 vans × 4 legs × €50)
- `events.local_daily_charge` — daily € charge for non-van members using local transport
- `events.settlement_status` — `open` (receipts allowed) or `closed` (ledger locked)
- `event_registrations.transit_mode` — `van`, `fly`, `own` (chosen at registration)
- `trip_participants` — user_id, event_id, driving_percentage (0-100), local_transit_days, non_member_name (nullable, for a non-member participant), prepaid_amount (already paid before settlement, offsets their balance), is_supervising_instructor, supervising_days (counted toward `events.instructor_daily_subsidy`)
- `trip_receipts` — user_id, event_id, amount, approved_amount, category, image_path, status, reviewer_notes

## Receipt Categories

- `general` — shared equally among ALL participants (groceries, group dinners, communal deposits)
- `transit` — shared only among VAN riders (fuel, tolls, van rental, parking)
- `diving` — club-level dive invoices (dive center charges); appears in accounting but individual charges use `individual`
- `individual` — charged to a specific participant (e.g. extra dives, personal expenses); with `is_third_party=true`, it's a charge TO the person (increases what they owe)
- `memo` — audit trail only; never counted in any settlement pool (e.g. auto-generated club advance records) — see "Key decisions" below

## Receipt Status Flow

`pending` → `approved` (treasurer verifies amount + image) or `rejected` (with reviewer_notes reason)

## 5-Step Algorithm (`TripSettlementService::calculate()`)

### Step 1: Global Pool
```
Sum all approved receipts where category = 'general'
Divide equally among ALL trip_participants
→ global_share = global_pool / participant_count
```

### Step 2: Local Transit Subsidy
```
For each non-van participant:
  local_subsidy += local_transit_days × local_daily_charge
```
This money subsidizes the van pool (non-van members pay for local van usage).

### Step 3: Long-Haul Transit Pool
```
transit_pool = sum of approved receipts where category = 'transit'
```

### Step 4: Driver Bounties
```
total_bounties = driver_bounty_total (if any driving_percentage > 0)
Per driver: bounty_credit = driver_bounty_total × (their driving_percentage / total_driving_pct)
```
Example: driver_bounty_total = €600, Alice 50%, Bob 30%, Carol 20% → Alice gets €300, Bob €180, Carol €120.

### Step 5: Final Balance
```
net_transit_cost = transit_pool + total_bounties - local_subsidy
transit_share = net_transit_cost / van_rider_count  (only van riders pay this)

Per participant:
  owes = global_share + (is_van ? transit_share : local_charge)
  credits = bounty_credit + total_paid (their approved receipts)
  balance = owes - credits
```

- **Positive balance** = member owes the club
- **Negative balance** = club owes the member

## Money Conservation Invariant

```
Σ(all participant balances) = 0
```
Tests verify this. If it's not zero, the algorithm has a bug.

## UI

### Member View (`/events/{id}/settlement`)
- Balance card (owes or is owed)
- Receipt upload form (amount, category, photo/PDF)
- List of own receipts with status badges
- Full settlement overview table (all participants)

### Treasurer View (`/events/{id}/settlement/manage`)
- Summary cards: global pool, transit pool, driver bounties, local subsidy
- Pending receipts queue with inline approve (editable amount + category) / reject (with reason)
- Participant editor: driving_percentage + local_transit_days per person
- Full ledger table with color-coded balances
- Close/reopen ledger button

## Registration Integration

When a member registers for a trip with settlement enabled:
- `transit_mode` field shown in registration form (van/fly/own)
- Stored on `event_registrations.transit_mode`
- `TripParticipant` auto-created

## Example: Juan-les-Pins 2026

- 24 participants: 19 van, 5 own car
- 3 vans, driver_bounty_total = €600
- local_daily_charge = €10/day
- Expected transit costs ~€4,500 / 19 van riders ≈ €236/person

## Key decisions

- **`memo` is excluded at the source, not filtered per-step.** `TripSettlementService::calculate()` drops every `category != 'memo'` receipt before any step runs (`app/Services/TripSettlementService.php:46`), so a future step added to the algorithm can't accidentally pull a memo row into a pool — the exclusion isn't something each step has to remember to do.
- **`[AUTO]` memo receipts are system-managed, never hand-edited.** `TripSettlementController::syncClubOnsitePayments()` (`app/Http/Controllers/TripSettlementController.php:629-677`) regenerates the one `[AUTO]`-prefixed memo receipt for a trip every time an individual charge is created/edited/deleted, updating it in place if it exists or deleting it once there's nothing left to summarize. Any manual edit to that row would just be overwritten on the next change.
- **Instructor subsidy is a shared cost credited back, not a transit cost.** It's added into the global pool before dividing by participant count, then credited to the supervising instructor individually (`app/Services/TripSettlementService.php:74-83, 176-180`) — the rationale (everyone subsidizes the instructor's dive costs) is spelled out in the inline comments, and `AGENTS.md` calls out keeping it out of the Transit summary card as a recurring mistake to avoid.
- **Cancelled participants are excluded from every pool, but still get a balance row.** `activeParticipants` (line 62) drives `global_share`/`transit_share`; a cancelled participant's own balance is computed separately as `0 - prepaid - total_paid` (lines 154-174) so a refund still shows, without that person diluting everyone else's share.
- **Third-party receipts are expenses, not income, for the payer.** `total_paid` explicitly excludes `is_third_party` receipts (line 132) — those are invoices the club paid on a member's behalf, not money the member spent, so crediting them to the member would let them pocket an expense they didn't incur.
- **Non-members are matched by name, not by a null `user_id` key.** `getTransitMode()` and the participant/registration lookups fall back to `firstWhere('non_member_name', ...)` (lines 66-68, 119-121, 230-233) because `Collection::firstWhere('user_id', null)` only ever returns the *first* null match — a documented pitfall in `AGENTS.md` ("Non-Member (null user_id) Handling").

## Test coverage

- `tests/Feature/TripSettlementTest.php` — the primary suite: empty-trip zero balances, global pool split, transit split among van riders, driver bounty allocation, local daily charge subsidy, a full multi-rule scenario (`test_full_scenario_lux_to_jlp`) that asserts the zero-sum conservation invariant, pending receipts excluded, third-party expenses not credited to the payer, prepaid deposits reducing balance, and the bureau manage-page actions (allocate/reject expense, update day rate, edit/delete receipt, closed-ledger blocking changes).
- No test directly exercises `syncClubOnsitePayments()`'s `[AUTO]` memo auto-sync (create/update/delete-when-empty) — the memo exclusion itself is covered indirectly (receipts default to non-memo categories in the fixtures above), but the auto-maintenance behavior described in "Key decisions" has no dedicated regression test.
