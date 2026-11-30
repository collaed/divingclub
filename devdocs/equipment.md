## equipment.md — Equipment Management

### Why this exists

A dive club owns shared, safety-critical gear (tanks, regulators, BCDs) that
members borrow for pool sessions and trips, and some of it is legally subject
to periodic inspection (hydrostatic retest, annual regulator service) — lending
out equipment that's overdue for a mandatory check is a real safety and
liability risk, not just a bookkeeping gap. This module tracks who has what,
blocks loans of overdue-maintenance gear automatically, and gives bureau
members (not just one person with a spreadsheet) a shared view of the
inventory, down to quick dive-boat identification via short numbers.

## Inventory

`equipment` table: id, name, type, status, short_number, size, location, notes + tank-specific fields.

### Types
`tank`, `bcd`, `regulator`, `wetsuit`, `fins`, `mask`, `computer`, `light`, `other`

### Statuses
`available`, `on_loan`, `maintenance_required`, `retired`

### Locations (`Equipment::LOCATIONS`)
`pool`, `local`, `other` — stored as locale-neutral keys, translated via `__()`
at render time. Was previously free text with hardcoded French options
(`'Entrepôt'`, `'Piscine Merl'`, `'Hors Service'`); `'Hors Service'` was really
an out-of-service state, not a place — that's now covered by the maintenance
substatus below instead.

### Maintenance dates vs. the maintenance-rule engine
`last_maintenance_date`/`maintenance_due_date` are simple, directly-editable
columns on `equipment` for lightweight "last serviced / next due" tracking at
the individual-unit level — independent of (not a replacement for) the
per-type task engine under "Maintenance Scheduling" below. `maintenance_due_date`
in the past drives `Equipment::isMaintenanceOverdue()`, shown as a "Maintenance
overdue" badge alongside (not instead of) the main status badge, and folded
into `isAvailable()` so an overdue unit can't be loaned even while
`status === 'available'`.

### Size (`size`)
Free-text, e.g. `XXXS`…`XXL`, plus brand-specific oddities (`XLS`, `MD`, `ML`).
Not an enum — BCD/jacket sizing isn't standardized enough across brands for a
fixed list, unlike `location`. Shown as a badge next to the name on the index
and show pages, same treatment as tank `volume`.

### Child mouthpiece / child sizing (`is_child_sized`)
One generic flag reused across equipment types rather than adding a
regulator-specific column: for BCDs/wetsuits it means the item itself is
child-sized; for a regulator it means a child-sized mouthpiece is currently
fitted. Both cases answer the same practical question ("can a child use this
as-is?"), surfaced with the same 👶 badge.

### Short Numbers
Each equipment item has a unique short number (e.g., "B12" for BCD #12, "T07" for tank #7). Used for quick identification on dive boats.

### Tank-Specific Fields

| Column | Type | Purpose |
|--------|------|---------|
| `club_id` | varchar(10) | Club inventory code |
| `brand` | varchar | Tank brand/model |
| `manufacturer` | varchar | Manufacturer name |
| `threading` | varchar(20) | Valve threading (DIN/INT/M25) |
| `manufacture_date` | date | Tank manufacture date (stamped) |
| `weight_kg` | decimal(5,1) | Empty weight in kg |
| `volume` | varchar(20) | Tank volume (e.g. "12L", "15L") |
| `material` | varchar(20) | Steel or aluminum |
| `test_pressure_bar` | smallint | Test pressure in bar |
| `working_pressure_bar` | smallint | Working pressure in bar |
| `last_retest_date` | date | Date of last hydrostatic retest |
| `next_retest_date` | date | Calculated next retest due date |
| `last_inventory_date` | date | Last physical inventory check |
| `last_seen_at` | date | Last time equipment was scanned/used |

### General Equipment Fields

| Column | Type | Purpose |
|--------|------|---------|
| `serial_number` | varchar | Manufacturer serial number |
| `purchase_date` | date | When the club bought it |
| `condition` | varchar | Physical condition notes |
| `is_loanable` | bool | Whether available for member loans |
| `is_child_sized` | bool | Junior/kids equipment flag |
| `is_cold_water` | bool | Suitable for cold water diving |
| `deleted_at` | timestamp | Soft delete for retired equipment |

## Loan System

`equipment_loans` table: equipment_id, user_id, loaned_at, returned_at, expected_return_date, loaned_by, returned_by.

### Checkout Flow
```
Admin selects equipment → enters user_id → POST /admin/equipment/{id}/loan
  → EquipmentController::loan()
    → Check equipment.isAvailable() (status === 'available')
    → If status !== 'available' → error (blocks maintenance_required items)
    → Create EquipmentLoan record
    → Update equipment.status = 'on_loan'
```

### Quick Loan
`POST /admin/equipment/quick-loan` — select equipment type, system suggests available items sorted by size match for the borrowing member (BCD size from profile).

### Gear Shorthand (event-page quick-entry)
`POST /events/{event}/gear` → `EventController::updateGear()`, bureau-only. Lends
gear to one registration straight from a typed shorthand string like
`t14 r22 j36m 2w` — `GearShorthandParser::tokenize()` parses each space-separated
token as either a specific item (letter + alphanumeric code containing a digit,
e.g. `t14`, `tM4`) or a quantity (digits + letter, e.g. `2w` = 2 weights); codes
are matched as-is, so tank `7` and tank `M7` are distinct items.
`EventGearLoanService::preview()` resolves tokens against available equipment
(422 JSON on an unresolved/ambiguous token) and `apply()` creates the loans —
same underlying `EquipmentLoan` records and `Equipment::isAvailable()` checks as
the admin Checkout Flow above, just entered in bulk from the event roster
instead of one item at a time from `/admin/equipment`.

### Return Flow
```
Admin clicks Return → POST /admin/equipment/return/{loan}
  → EquipmentController::returnLoan()
    → Set loan.returned_at = now()
    → Check equipment.hasOverdueMaintenance()
    → If overdue: set status = 'maintenance_required'
    → Else: set status = 'available'
```

## Maintenance Scheduling

### Rules (`equipment_maintenance_rules`)

| Column | Type | Purpose |
|--------|------|---------|
| `equipment_type` | varchar | Which type this rule applies to |
| `maintenance_name` | varchar | Name of the check (e.g. "Visual Inspection") |
| `interval_months` | int | How often (months between checks) |
| `is_mandatory` | bool | Whether this blocks equipment use if overdue |
| `regulation_reference` | varchar | Legal/regulatory reference (e.g. "EN 1089-1") |

Per equipment type, defines mandatory intervals:
- Tanks: visual inspection every 12 months, hydrostatic test every 60 months
- Regulators: annual service every 12 months
- BCDs: annual inspection every 12 months

### Tasks (`equipment_maintenance`)
equipment_id, maintenance_name, due_date, completed_at, completed_by, is_mandatory, notes.

When a maintenance rule is configured, the system auto-generates the next due task after completion.

### `hasOverdueMaintenance()` (Equipment model)
Returns true if any mandatory maintenance task has `due_date < now()` and `completed_at = null`.

### Maintenance Gate
Equipment with overdue mandatory maintenance:
- Status flipped to `maintenance_required` on return
- Cannot be loaned out (`isAvailable()` returns false)
- Shows in dashboard overdue count

## Reminders

`SendEquipmentReminders` job (`app/Jobs/SendEquipmentReminders.php`, scheduled
daily at 09:00 in `routes/console.php`):
- Loans with an `expected_return_date` in the past and no reminder sent yet →
  push notification to the borrower (`PushNotificationService::sendToUser()`),
  not email, despite the similarly-named `SendGearReturnedEmail` job used on
  return.
- Loans with no `expected_return_date` set, open longer than
  `equipment_loan_max_days` (ThemeSetting, default 30) → push notification to
  bureau instead of the borrower, since there's no expected date to have missed.
- Both branches skip loans whose `user`/`equipment` relation is gone
  (`whereHas('user')`/`whereHas('equipment')`) and set `reminder_sent_at` so a
  loan is only nagged about once.

## Admin UI

- Sortable table with filters: type, status, location, size (text search)
- Clickable rows (data-href) to equipment detail page
- Detail page: loan history, maintenance history, current loan
- Bulk actions: none (individual management only)

## Key decisions

- **`location` became a fixed enum (`Equipment::LOCATIONS`), `size` stayed free text.** `app/Models/Equipment.php:61-65` — physical storage locations are a small, club-controlled set (and the old free-text version had accumulated a state masquerading as a place, `'Hors Service'`); BCD/wetsuit sizing varies by brand (`XLS`, `MD`, `ML`) enough that a fixed list would reject real sizes (see `devdocs/equipment.md` "Size" section above).
- **`is_child_sized` is one shared flag reused across types rather than a regulator-specific column** — it answers the same practical question ("can a child use this as-is?") for a BCD/wetsuit and a regulator's fitted mouthpiece alike, so one column + one 👶 badge covers both instead of duplicating the concept per type.
- **Maintenance gating is `status` + a separate overdue check, not just `status`.** `Equipment::isAvailable()` is `status === 'available' && ! isMaintenanceOverdue()` (`app/Models/Equipment.php:108-111`) — a unit can slip into "overdue" between inspections without anyone remembering to flip its status, so availability is derived at read time instead of trusted from a stale column.
- **Gear shorthand codes are matched as typed, never reduced to digits.** `GearShorthandParser::tokenize()` keeps a specific item's full alphanumeric code (`app/Services/GearShorthandParser.php:26-33`) because the inventory can have both a plain-numbered item and a differently-labelled one (tank `7` vs tank `M7`) — collapsing to digits would make them collide.
- **The maintenance-rule engine and the per-unit `last_maintenance_date`/`maintenance_due_date` columns are independent, not a migration from one to the other** — the columns give lightweight ad-hoc tracking at the unit level, the rule engine (`equipment_maintenance_rules` + `equipment_maintenance`) drives the mandatory, auto-regenerating task schedule; both feed into the "overdue" gate.

## Test coverage

- `tests/Feature/AdminEquipmentTest.php` — bureau CRUD, loan form, maintenance dates/location, size filtering, child-mouthpiece flag, and the overdue-maintenance loan block even when `status === 'available'`.
- `tests/Feature/EquipmentLoanTest.php` — checkout/return flow, blocking a loan on unavailable equipment, return notification email (`SendGearReturnedEmail`).
- `tests/Feature/SendEquipmentRemindersOrphanTest.php` — the reminder job skips loans whose borrower or equipment record has been deleted.
- `tests/Feature/EventGearLoanTest.php` and `tests/Unit/GearShorthandParserTest.php` — the event-page shorthand lending flow (tokenize → preview → apply) and the tokenizer's item/quantity/invalid parsing rules.
- `tests/Feature/ImportEquipmentFromSpreadsheetTest.php` — bulk CSV import of existing club inventory spreadsheets.
- `tests/Feature/BackfillEquipmentShortNumbersTest.php` — one-off command that derives missing `short_number` values from existing item names.
