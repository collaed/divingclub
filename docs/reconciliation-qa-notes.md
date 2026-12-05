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
