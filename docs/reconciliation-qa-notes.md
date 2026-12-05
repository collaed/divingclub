# Payment reconciliation — manual QA notes (2026-12-05)

End-to-end QA pass against **staging** (`https://test.clubcep.eu`), driven with
real browser automation (Playwright/Chromium), covering the full bank
reconciliation + renewals flow. Every UI action below was cross-checked
against the actual database state (via `tinker` over SSH), not just the UI's
own success message — per an earlier finding this session that a stale
success message can mask a no-op on the server.

This is a QA record, not a bug backlog with fixes applied — anything that
looked wrong was left as-is on staging for inspection and is described below.

## What was exercised

- **Import** — pasted-text statement import (`date;amount;communication;counterparty`),
  including re-importing already-known lines to confirm duplicate detection.
- **Suggest Matches** — the rule-based pass (`BankReconciliationService::suggestMatches()`);
  AI matching never triggered because Cloudflare Workers AI isn't configured
  on staging, which is itself a useful thing to have confirmed live.
- **Manual match** — searching candidates on the transaction page and linking by hand.
- **Three-way split** across unrelated members.
- **Family lump-sum auto-backfill** (`backfillFamilyMatch`), via a `CEP-2027-<id>-` reference.
- **Partial/pending split** — a two-person split leaving a third share pending
  for a member who didn't exist yet, then completing it once that member was created.
- **Single-member backfill** (`backfillFromTransaction`) for a payment made
  with no prior `PaymentExpected`.
- **Unlink** a confirmed match and verified every field it reverts.
- **Ignore** a transaction.
- **Identify counterparty** — recognizing a payer by hand with no clean fee match.
- **Renewals page** — "Received" (exact amount), "Check" (typed amount: a
  clean single match, and a no-match case showing the price list + "Record it
  anyway…"), "Mark as paid" override with cash, overpayment credit creation,
  and applying an existing credit to a *different season's* due for the same member.
- **Reconciliation summary cards** and the **transaction detail page**'s
  multi-split listing.

Not exercised: XLSX/PDF statement import (the paste-text path covers the same
`BankReconciliationService` dedup/creation logic without needing a fabricated
bank export file), and the AI-assisted matching pass itself (no Cloudflare
credentials on staging — confirmed via the "0 by AI" count in the Suggest
Matches result, not inferred).

## Tricky / non-obvious cases

### 1. A "partially_assigned" transaction already has `confirmed_by` set

`BankReconciliationService::splitAcrossMembers()` always calls
`createAndConfirmSplit()` first, which unconditionally sets
`status = 'confirmed'` and `confirmed_by = auth()->id()` — and only
*afterwards* does `splitAcrossMembers()` overwrite `status` back to
`partially_assigned` when there's a pending share. It never clears
`confirmed_by`. So a transaction sitting in `partially_assigned` — which the
UI presents as unresolved/incomplete — already has a `confirmed_by` on file,
as if someone had confirmed it. Verified directly: transaction #57, right
after the first (pending) split, had `status: "partially_assigned"` **and**
`confirmed_by: 341`. Not necessarily wrong (the bureau member did take an
action), but worth knowing if anything downstream ever reads `confirmed_by`
as "this transaction is settled" — it isn't, while pending.

### 2. Two different ways a payment ends up "linked" to a transaction, and they don't agree

- The single-match confirm path (`confirmMatch`) links the `BankTransaction`
  to the payment via `bank_transactions.matched_payment_id`, and leaves
  `payment_expected.bank_transaction_id` **null**.
- The split paths (`splitAcrossMembers`, family backfill) go the other way:
  they set `payment_expected.bank_transaction_id` on every row, and only
  `bank_transactions.matched_payment_id` on the *first* created row (the
  others are only discoverable via `BankTransaction::splitPayments()`, i.e. by
  querying `payment_expected.bank_transaction_id`, not via the transaction's
  own `matched_payment_id` column).

  Verified: transaction #60 (manual single match) → `matched_payment_id = 217`,
  payment #217's `bank_transaction_id` stayed `null`. Transaction #55 (3-way
  split) → `matched_payment_id = 219` (the first row only), but all three
  payments (219/220/221) carry `bank_transaction_id = 55`.

  The transaction detail page's blade template (`transaction-show.blade.php`)
  correctly branches on `$transaction->splitPayments->count() > 1` to show
  every member in the split case, so the UI itself handles this fine — but
  any *other* code that follows `matched_payment_id` alone (e.g. a report, an
  export, a future feature) would silently only see one of several people a
  transaction actually paid for. Worth keeping in mind as a trap for future code.

### 3. Applying an existing credit can leave `amount_paid < amount_due` on a `status = 'paid'` row — the shortfall is only visible in the account-entry ledger

This is the single most surprising result of the whole pass. Walkthrough:

1. Member "OverrideCredit" (user #339) had a 2027 due of €190. Bureau used
   "Mark as paid" with €240 (cash, overpay by €50). Result: payment #230
   `amount_paid = 240`, `amount_due = 190`, **and** a new `MemberAccountEntry`
   of `+50.00` ("Overpaid 2027 dues…") — balance = €50. All correct and
   expected (`creditOverpayment()`).
2. The *same member* also had an outstanding 2026 due (€60, a cheaper
   historical season fee — confirmed fees are season-specific). On the
   renewals page filtered to `season_year=2026`, the row correctly showed
   "€50.00 credit available". Ticking "Apply their €50.00 credit"
   auto-filled the override amount to `max(0, 60 - 50) = €10.00` (the
   renewals.js logic). Submitting with that checkbox on:
   - created payment #231 with `amount_due = 60`, `amount_paid = 10`,
     `status = 'paid'`;
   - created a **second** `MemberAccountEntry` of `-50.00` ("Credit applied
     to 2026 dues"), zeroing the balance back to 0.

   So payment #231 is **marked `paid` while only €10 of its own €60 due was
   ever actually received** — the other €50 is accounted for entirely by a
   separate ledger row that has no FK back to this specific "this due was
   topped up" relationship beyond `payment_expected_id` on the account entry
   (not the reverse). This is almost certainly intentional given the code's
   own comments about never double-counting balances
   (`MemberAccountEntry::balanceFor()`'s docblock explicitly references an
   earlier real-world mismatch bug), but it means: **anyone reading
   `payment_expected.amount_paid` alone to sanity-check "did this member
   really pay what they owed" will see what looks like a €50 shortfall on a
   row the system calls fully paid.** The true picture only emerges by also
   joining `member_account_entries` on `payment_expected_id`. Worth a
   one-line note in the admin UI (the renewals/profile views) if this isn't
   already surfaced somewhere members-facing — didn't check the member's own
   profile view for this case, only the bureau side.

### 4. The "Suggest Matches" button can legitimately report "0 by AI" and that's a signal, not a dead feature

`aiMatchRemaining()` silently returns `[]` and logs a warning when
`services.cloudflare.account_id`/`api_token` aren't configured — the UI gives
no indication of *why* zero AI matches happened (could be "nothing left to
match" or "AI is unreachable/unconfigured"). On staging, confirmed via tinker
that Cloudflare credentials aren't set, so every AI-assisted match in this
app's current staging deployment is silently a no-op. If someone expects
staging to demo the AI-matching feature, this is the reason it won't.

### 5. Import success-message count can appear to under-report if the import form is double-submitted

During scripting, one batch import of 9 new lines showed a flash message of
**"0 transactions imported"** despite all 9 rows genuinely landing in the
database (confirmed via tinker immediately after). Root-caused to the test
harness, not the app: a Bootstrap tab-fade transition made the first
"Import" click borderline-actionable, and the automation's retry produced a
second real form submission a moment later — the *second* submit correctly
saw all 9 lines as already-known duplicates and (correctly) reported 0 new.
Re-tested cleanly afterwards (single, unambiguous clicks) and the message
exactly matched the true count every time (1 new line → "1 transactions
imported.", re-posting 2 already-known lines → "0 transactions imported.").
Documented here because it's exactly the kind of "trust the DB, not the
toast" case the brief called out, even though in this instance the DB was
right and my own click was the double-fire — a human double-clicking the
Import button in a slow network moment could hit the same thing for real,
and would see a confusingly low "N imported" number after genuinely
importing more than that.

### 6. `identifyCounterparty` always "remembers" the account, confirm or not

Linking transaction #63 (communication `WIRE XYZ WORLD PAYMENT`, amount
€123.45 — deliberately not matching member #340's real €190 due) to member
"IdentifyMe" by hand produced the expected "remembered for next time, but the
amount doesn't match a season fee" message, **and** created a
`ledger_counterparties` row (`name: "QaRecon Unknown Acct"`, `member_id:
340`) immediately — before any due was ever actually linked or confirmed.
The transaction itself stayed `unmatched`. This is "working as commented"
(`learnCounterparty()` is called unconditionally in `identifyCounterparty()`
before checking `clean_match`), but it's worth knowing the learning step is
unconditional: identifying someone and then walking away without resolving
the transaction still permanently teaches the matcher that account/name, for
every future transaction from it.

## Confirmed-correct behaviour (no surprises, but explicitly verified)

- Duplicate statement lines are correctly skipped on re-import (checked
  exact match on date+amount+communication+counterparty).
- Rule-based suggested matches scored exactly as the `matchScore()` logic
  predicts (100% for an exact communication + amount match).
- `unlinkMatch()` is a faithful inverse of `confirmMatch()`: `amount_paid`
  subtracted back out, status recomputed (`pending`/`partial`/`paid`),
  `paid_at`/`reconciled_by`/`reconciled_at`/`bank_statement_ref`/`bank_statement_date`
  all cleared when it drops to zero, the season label removed from
  `cotisation_years`, and the transaction's own `confirmed_by`/`match_score`/`match_reason` cleared.
- The transaction detail page correctly lists every member of a 3-way split
  in order, not just the one pointed to by `matched_payment_id` (see tricky
  case #2 above for the caveat).
- The two-phase pending-split flow (leave a share pending for a not-yet-existing
  member, then complete it later once they exist) works exactly as
  `BankTransactionSplitTest.php` describes: phase 1 leaves
  `status=partially_assigned`, `pending_amount`/`pending_note` set; phase 2
  (posting a new split for just the remaining share) clears both and flips to
  `confirmed`.
- Family lump-sum auto-backfill correctly derived each member's own-season
  fee via `FeeCalculationService`, summed them to match the transaction
  exactly, and required an explicit "Create & confirm" click (confidence 60%,
  since the communication used a `CEP-2027-<id>-` reference rather than
  naming both family members by surname, and neither member had a prior
  committed due — both of `familyConfidence()`'s "100%" signals were
  correctly absent).
- Renewals "Check" with an unmatched amount correctly listed every
  insurance-tier price option and surfaced the "Record it anyway…" override
  shortcut.

## Test fixtures created on staging (do not confuse with real members)

All named `QaRecon*`, emails `qarecon.*@example.test`, status "Externe" (id 8),
DOB 1990-01-01 unless noted. **Left in place intentionally** for inspection.

**Bureau login created for this pass** (the account named in the task brief,
`michel.brochard@mac.com`, no longer exists on staging): `qarecon.bureau@example.test`,
user #341, Spatie role `bureau_master`. Password intentionally not recorded in
this file; it was set ad hoc during this session — reset it via `tinker` (or
create a fresh bureau_master test user the same way) if you need to log in as it.

| User id | Name | Used for |
|---|---|---|
| 325–327 | QaRecon SplitAlpha/Beta/Gamma | 3-way manual split (tx #55) |
| 328–329 | QaRecon FamMother/FamFather | family auto-backfill (tx #56), `family_id = 900001` |
| 330–331 | QaRecon SplitMother2/SplitFather2 | pending-split phase 1 (tx #57) |
| 332 | QaRecon BackfillSolo | single-member backfill (tx #58) |
| 333 | QaRecon SuggestMatch | rule-based suggested match (tx #59) |
| 334 | QaRecon ManualMatch | manual match + confirm (tx #60) |
| 335 | QaRecon UnlinkTest | confirm then unlink (tx #61) |
| 336 | QaRecon RenewReceived | renewals "Received" |
| 337 | QaRecon RenewCheck | renewals "Check" (clean match, Loisir 1 Top) |
| 338 | QaRecon RenewNoMatch | renewals "Check" (no match / price list) |
| 339 | QaRecon OverrideCredit | override overpay → credit → credit applied to 2026 due |
| 340 | QaRecon IdentifyMe | "Recognize this person" (tx #63) |
| 342 | QaRecon SplitChild2 | pending-split phase 2 completion (tx #57) |

Bank transactions created (ids **55–65**), all via the real "Paste Text"
import UI rather than inserted directly:

- 55 `QARECON LUMP SPLIT TEST` (€300, 3-way split, confirmed)
- 56 `CEP-2027-328-FAMILLE` (€380, family backfill, confirmed)
- 57 `QARECON FAMILY LUMP TEST 2` (€529, pending split → completed, confirmed)
- 58 `CEP-2027-332-COTISATION` (€190, single backfill, confirmed)
- 59 `SUGGESTMATCH QARECON Cotisation 2027 Externe` (€190, rule-matched, confirmed)
- 60 `RANDOM WIRE TRANSFER REF 48217` (€190, manual match, confirmed)
- 61 `UNLINKTEST QARECON Cotisation 2027 Externe` (€190, matched+confirmed, then **unlinked** — ended `unmatched`)
- 62 `QARECON IGNORE ME TEST` (€42, **ignored**)
- 63 `WIRE XYZ WORLD PAYMENT` (€123.45, identified but unresolved — ended `unmatched`, taught a `ledger_counterparties` row)
- 64, 65 `QARECON DIAGNOSTIC ONE`/`TWO` (€77/€88) — incidental leftovers from debugging the import flash-message behaviour (see tricky case #5); harmless, unmatched, safe to ignore or delete.

`PaymentExpected` rows created: ids 216–231 (all tied to the users above).
`MemberAccountEntry` rows created: ids 7 (+€50 overpay credit) and 8 (−€50
credit applied), both for user #339.

Pre-existing staging data **not** created by this pass, noted so it isn't
confused with the above: bank transaction #5 (`suggested`, unrelated
"virement 210 EUR" line) and #44 (`partially_assigned`, the Chirita/Bacalu
family scenario) were already on staging before this QA pass and were
deliberately left untouched.

## Adversarial / chaos pass

A follow-up pass against the same staging instance, explicitly adversarial
("play dumb, try to crash it") rather than happy-path, and scoped to
**trip settlement** (`TripSettlementController`), which the first pass never
touched. Driven the same way — real Playwright/Chromium against
`https://test.clubcep.eu` — but mostly through `page.evaluate(() => fetch(...))`
calls that reuse the logged-in browser session's cookies and CSRF token, so
each request is a genuine authenticated HTTP request with deliberately
tampered fields (wrong types, out-of-range values, fields not exposed in any
UI control), not just clicking what the UI offers. Every claim below was
cross-checked against the real database afterwards, not the flash message.

An existing real trip (event #4158, "Juan-les-Pins", 27 participants, 39
receipts — legacy data already on staging) was found and deliberately **not**
touched; all mutation below happened on a fresh fixture event created for
this pass (see fixtures below).

### What was tried

- **Authorization boundaries**: viewing and submitting against a trip as a
  member who never registered for it; self-approval of your own receipt
  (re-testing the fix already shipped this session, from a real browser
  request rather than the unit test); a bureau user adding a pre-approved
  expense charged to themselves; assigning an "individual" charge to someone
  who isn't a trip participant.
- **Workflow ordering**: rejecting an already-rejected receipt; approving an
  already-rejected receipt; closing an already-closed ledger; mutating
  anything (approve/reject/add expense/update day-rate/update dive
  pricing/record prepayment/re-close) after the ledger is closed; deleting a
  pending receipt after the ledger is closed.
- **Malformed/boundary input** on the receipt-submission and
  participant/prepayment endpoints: negative, zero, non-numeric, `1e20`, and
  over-`max` amounts; `amount[]=1&amount[]=2` (array where a scalar is
  expected); a completely missing required field; extra unexpected fields
  (`status=approved`, `approved_amount=9999`) smuggled onto a member's own
  receipt submission; out-of-range `driving_percentage`/`local_transit_days`/
  `van_number`; a non-existent `participant_id`; category values that exist
  server-side but aren't offered in any dropdown.
- **Content**: a raw `<script>` tag, a SQL-metacharacter string, a
  10,000-character string, and a unicode/RTL/emoji string (🤿 مرحبا שלום 日本語)
  in the free-text description field, then checked the rendered HTML, not
  just that the save didn't crash.
- **File upload edge cases** on the receipt image field: a 0-byte file, a
  `.jpg` whose actual content is plain text, a file with no extension at
  all, and a 6 MB file against the 5 MB limit.
- **Volume**: 10 concurrent (`Promise.all`) receipt submissions to the same
  endpoint from the same user.
- **IDOR**: fetching another member's receipt image by guessing/incrementing
  the receipt ID in the URL.
- **Debug/error-page behaviour**: deliberately triggering a 403 and a 404
  through both a normal page load and an AJAX-flavoured request
  (`X-Requested-With: XMLHttpRequest`), to see whether staging's error
  responses differ and whether either leaks internals.

### Bugs / gaps found

#### 1. Any logged-in member can submit (and the bureau can approve) an expense claim for a trip they never registered for

`TripSettlementController::show()` and `storeReceipt()` only check
`$event->hasTripSettlement()` and `$event->settlement_status === 'open'` —
neither checks that `auth()->user()` is actually a participant
(`TripParticipant`/`EventRegistration`) of that event. Logged in as
`qatrip.outsider` (a real member, never registered for the fixture trip,
never added as a `TripParticipant`), the `/events/{event}/settlement` page
rendered its normal "Submit a Receipt" form, and submitting it created a
real row:

```
TripReceipt #51: user_id=346 (outsider), amount=12.34, category=general, status=pending
```

confirmed via `tinker` immediately after. Because `TripSettlementService::calculate()`
sums *all* approved non-memo receipts for the event into the shared pools
regardless of who submitted them, an approved outsider receipt would dilute
the real participants' shared cost — while the outsider themselves never
appears in `$settlement['participants']` (that loop is driven by
`$event->tripParticipants()`, which they're not in) and so is never credited
or reimbursed for it. The same gap let the bureau test user, who also was
never added as a `TripParticipant` of the fixture event, submit a receipt
against it (`#60`) — so this isn't limited to ordinary members.

#### 2. The "Settlement Overview" table on the member page shows every participant's name and balance to any logged-in member, participant or not

Same page (`trip-settlement/show.blade.php`, lines ~188-224) renders the full
per-participant breakdown (name, transit mode, global/transit/individual
shares, bounty, prepaid, paid, balance) for **every** participant, gated
only by `@if(!empty($settlement['participants']))` — there is no
"is this viewer actually one of these people" check. Confirmed: the
`qatrip.outsider` view of `/events/4923/settlement` simultaneously said
*"You are not a participant in this trip settlement"* in the personal-balance
card **and** rendered a full table with `ParticipantOne`/`ParticipantTwo`'s
real names and €-balances a few lines below. This may be an intentional
"everyone on the trip sees everyone's balance" transparency design (plausible
for a shared-cost dive trip), but as written it isn't scoped to people who
were actually on the trip — any member of the club who knows (or guesses) an
event ID gets the same page.

#### 3. The receipt category dropdown is a cosmetic restriction only

The member-facing form only offers `general`/`transit` as `<option>`s, but
`StoreReceiptRequest::rules()` validates `category` against
`general,transit,diving,individual,memo` — the same whitelist used for
bureau-only categories. A raw POST with `category=individual`,
`category=diving`, or `category=memo` from `qatrip.member1` (a real
participant) was accepted and persisted every time (receipts `#56`, `#57`,
`#58`). `individual` and `diving` at least feed into real settlement/export
math (so a bogus self-submitted one, if approved, would at worst overcharge
the submitter or skew the Excel "Dive Invoice" reconciliation). `memo` is the
more interesting one: `TripSettlementController::syncClubOnsitePayments()`'s
docblock says memo receipts are "purely for audit trail" and are only ever
auto-created/updated by that method for a row matching
`category=memo AND description LIKE '[AUTO]%'`. A member-submitted memo
receipt with any other description doesn't match that query, so it isn't
managed by the sync and would sit in the pending queue indefinitely if
approved — a label-less, financially-inert row that the UI's own logic
doesn't recognize as its own.

#### 4. No state-machine guard on approve/reject — an already-rejected receipt can be approved, undoing the rejection

`approveReceipt()` and `rejectReceipt()` only gate on
`$event->settlement_status === 'open'` (plus, for approve, the self-receipt
check). Neither checks `$receipt->status === 'pending'` first. Sequence
actually run: rejected receipt `#53` (status → `rejected`, `reviewed_by`/
`reviewed_at` set) via the normal reject button in Manage; the UI correctly
stopped showing an approve/reject row for it afterwards; but a direct POST
to `.../receipts/53/approve` (same bureau session, same CSRF token) still
flipped it straight to `status=approved`, `approved_amount=7.52`,
overwriting `reviewed_by`/`reviewed_at`. So the UI's "it's resolved, nothing
more to do here" is purely a display choice — the server will happily
re-adjudicate a receipt that's already been decided, in either direction, as
many times as asked, with each call silently overwriting whatever the
previous reviewer decided and leaving no trace that it happened twice (no
extra `AuditLog` dedup/sequencing — just another `trip_receipt_approve`
entry). Smaller asymmetry noticed in passing: `approveReceipt()` blocks
self-approval (`abort_if($receipt->user_id === auth()->id())`) but
`rejectReceipt()` has no equivalent check — a bureau member *can* reject
their own submitted receipt (confirmed: `qatrip.bureau` rejected their own
`#60`, HTTP 200, `reviewed_by=343`). Low severity (rejecting your own claim
isn't a way to extract money) but worth the same one-line guard for
consistency if the approve-side check is ever revisited.

#### 5. `deleteReceipt()` doesn't check `settlement_status` — a member can delete their own pending receipt after the ledger is closed

Every other mutating trip-settlement action (`approveReceipt`,
`rejectReceipt`, `bureauReceipt`, `updateParticipant`, `updateDayRate`,
`updateReceipt`, `destroyReceipt`, `updateDivePricing`, `recordPrepayment`,
`closeLedger`) aborts with a clean 403 once `settlement_status !== 'open'`.
`deleteReceipt()` (the member's own "delete my pending receipt" action) is
the one exception — it only checks that the receipt is `pending` and belongs
to the caller. Repro: closed the fixture ledger as bureau, then — still
logged in as `qatrip.member1` — POSTed a DELETE to
`/events/4923/settlement/receipts/59` (a genuinely pending receipt of
theirs). The request succeeded and the row was gone on the next `tinker`
check. Net effect: once a treasurer closes a ledger (specifically to say "no
further changes"), the bureau loses the ability to approve/reject whatever's
still pending, but the original submitter can still unilaterally make a
pending claim disappear — the one case where closing the ledger doesn't
actually freeze the record for everyone equally.

#### 6. AJAX/JSON error responses leak full stack traces and server file paths; plain HTML error pages do not

Two different error experiences on the same staging instance, both
triggered deliberately:

- A normal page load (no `X-Requested-With`) hitting a 403 (self-approval)
  or a 404 (nonsense URL) gets the app's branded, custom `errors/403`/`404`
  Blade views — no debug info, no file paths, nothing beyond the intended
  message. Confirmed by inspecting the actual response body both times.
- The *same kind* of error, but on a request the app's exception handler
  treats as "expects JSON" (sent with `X-Requested-With: XMLHttpRequest`,
  which is exactly what the app's own real AJAX calls send, e.g. the
  participant-row auto-save), gets Laravel's raw JSON exception renderer
  instead of the custom view — and that renderer **does** include the full
  exception class, message, file path, line number, and stack trace.
  Reproduced with something as mundane as posting a nonexistent
  `participant_id=999999` to `recordPrepayment` (which does
  `TripParticipant::...->findOrFail(...)`): the JSON body started

  ```json
  {"message":"No query results for model [App\\Models\\TripParticipant] 999999",
   "exception":"Symfony\\Component\\HttpKernel\\Exception\\NotFoundHttpException",
   "file":"/opt/deploy/apps/divingclub/vendor/laravel/framework/src/Illuminate/Foundation/Exceptions/Handler.php",
   "line":679,
   "trace":[ ... ]}
  ```

  This is strong evidence `APP_DEBUG=true` on staging: Laravel only includes
  `exception`/`file`/`line`/`trace` in its JSON error responses when debug
  mode is on, regardless of whether a custom HTML error view exists for the
  same status code. Since a real browser making a real AJAX call that hits
  *any* server exception (not just a deliberately-provoked 404 — any 500 on
  an AJAX-handled route would render the same way) would show this in the
  Network tab to whoever's logged in, this is worth fixing at the
  environment level (`APP_DEBUG=false` on staging) independently of any
  particular endpoint's logic — it's not scoped to trip settlement, it'll
  affect every AJAX-handled route in the app, including the in-place-save
  endpoints the project's own `.kiro/steering/in-place-ajax.md` convention
  relies on everywhere.

### Held up well (tried hard, didn't break)

- **Self-approval guard** — re-tested from a real browser/raw-POST request
  (not just the unit test): bureau user approving their own receipt gets a
  clean, branded 403 with the exact `"You cannot approve your own receipt."`
  message and no debug leak (see finding #6 — the HTML path is clean; only
  the AJAX path leaks).
- **Receipt amount validation** — negative, zero, non-numeric (`abc`),
  `1e20`, over-`max` (`100000`), and a completely missing `amount` field were
  all cleanly rejected (no receipt row created, no 500). `amount[]=1&amount[]=2`
  (array where a scalar is expected) was likewise rejected cleanly, not a
  crash.
- **Mass-assignment/extra-field injection** — adding `status=approved` and
  `approved_amount=9999` to a member's own `storeReceipt` POST had no effect;
  the controller hardcodes the create array rather than passing through
  request input, so the extra fields were silently dropped and the receipt
  landed `pending` as normal.
- **Content safety** — `<script>alert(1)</script>`, a SQL-metacharacter
  string (`'; DROP TABLE trip_receipts;--`), and a unicode/RTL/emoji string
  were all stored as plain text and rendered **escaped** on the Manage page
  (`&lt;script&gt;...`); no dialog fired, no raw `<script>` tag in the DOM,
  no SQL error. A 10,000-character description was rejected outright
  (`max:255`) rather than silently truncated.
- **`bureauReceipt`'s participant whitelist** — trying to charge an
  "individual" expense to `qatrip.outsider` (not a trip participant) via a
  raw POST was correctly rejected (`422`, "the selected user id is invalid"),
  confirming the `in:` validation rule derived from
  `$event->tripParticipants()` actually constrains this, not just the
  `<select>`'s visible options.
- **`updateParticipant`/`recordPrepayment` boundary validation** —
  `driving_percentage=101` / `-5`, `local_transit_days=61`, `van_number=11`,
  a non-existent `participant_id=999999` (clean 404, aside from the debug
  leak noted above), and `amount=-10` on a prepayment were all rejected with
  clean `422`s and specific messages — no 500s anywhere in this set.
- **File upload validation** — a 0-byte file, a `.jpg` that's actually plain
  text, a file with no extension, and a 6 MB file (over the 5 MB limit) were
  **all** rejected; none created a receipt row (confirmed via `tinker`: zero
  matching rows for any of the four attempts). Laravel's `mimes:` rule is
  sniffing real file content, not trusting the extension — the fake-text-as-`.jpg`
  case is exactly the "lying extension" scenario the brief called out, and it
  held.
- **Ledger close lock** — once closed, `approveReceipt`, `rejectReceipt`,
  `bureauReceipt`, `updateDayRate`, `updateDivePricing`, `recordPrepayment`,
  and re-`closeLedger` all gave a clean 403 with no debug leak on the normal
  (non-AJAX) path. (`deleteReceipt` is the one exception — see finding #5.)
- **Volume** — 10 concurrent `storeReceipt` POSTs from the same user all
  returned 200 and all 10 rows landed in the database with no duplicates, no
  500s, no deadlock.
- **IDOR on receipt images** — `qatrip.outsider` fetching
  `/events/4923/settlement/receipts/61/image` (a real image belonging to
  `qatrip.member1`) got a clean 403; the owner fetching the same URL got 200.
  The `auth()->id() === $receipt->user_id || isBureau()` check in
  `receiptImage()` holds.

### Test fixtures created on staging

All named `QaTrip*` (distinct prefix from the earlier pass's `QaRecon*`),
emails `qatrip.*@example.test`. **Left in place intentionally.**

| User id | Username | Role | Registered for fixture event? |
|---|---|---|---|
| 343 | qatrip.bureau | `bureau_master` | No (deliberately — see finding #1) |
| 344 | qatrip.member1 | `member` | Yes (`TripParticipant` #30) |
| 345 | qatrip.member2 | `member` | Yes (`TripParticipant` #31) |
| 346 | qatrip.outsider | `member` | No — used to prove findings #1/#2 |

Password was set ad hoc for this pass; reset via `tinker` if you need to log
in as any of them.

**Event #4923** — "QaTrip Chaos Settlement Test", `trip_settlement_enabled`,
`settlement_status` left `open` at the end of the pass (it was closed and
reopened twice during testing). Dive pricing: `local_daily_charge=4.00`,
`dive_unit_price=35.00`, `nitrox_supplement=10.00`,
`instructor_daily_subsidy=25.00`, `driver_bounty_total=100.00`, `van_count=1`.

`TripReceipt` rows #51–61 cover the scenarios above (outsider submission,
malformed-input probes, category bypass, approve/reject/self-reject, the
real-image IDOR target); a further 10 rows at `amount=3.33` (`description`
"chaos burst submit #0"–"#9") came from the concurrency test. None were left
in a state that implies real money changed hands — this is a fixture event,
not a real trip.

Pre-existing data **not** touched by this pass: event #4158 ("Juan-les-Pins",
27 participants, 39 receipts) — real legacy trip data already on staging,
noted here only so it isn't confused with the fixtures above.
