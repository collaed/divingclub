## payments.md — Payments & Fee Calculation

### Why this exists

The club takes dues and event deposits as plain SEPA bank transfers — there is
no payment gateway, no webhook, no API telling the system who paid what. A
bureau member has to be able to import a raw bank statement and get most
transactions auto-matched to the right member's pending payment, or the
reconciliation workload would be entirely manual every month. Fees themselves
are federation-driven (FFESSM/FLASSA pricing, age-based tapering) rather than
something the club can freely set, so the calculator has to encode rules the
club doesn't control.

## Fee Structure

Annual membership dues computed by `FeeCalculationService::calculate()`.

Full specification: `.kiro/specs/membership-dues-calculation/` (requirements.md,
design.md, tasks.md). This section is the developer summary.

### Formula
```
total = ceil(cotisation_list_price × taper_factor)   // club-retained base only
      + price(derived FFESSM licence)                // R1, from status + age
      + effective_price(FLASSA)                       // 10 / 0 / omitted, R5–R7
      + Σ(selected assurance)                         // only if a licence allows
```

Only the club-retained cotisation base is tapered; the derived FFESSM licence and
the assurance options are charged at full price. FLASSA is age-tapered per
component (0 € under 18 at the anchor).

### Derived federation licences (`LicenceResolver`)
`app/Services/LicenceResolver.php` derives, from the member's cotisation status
and age at the shared prise-de-licence anchor:
- **FFESSM band** (federation age bands): `lic_enfant` (< 12), `lic_jeune`
  (12 to < 16), `lic_adulte` (16+, full underwater permissions pending parental
  approval), `lic_aucune` (sympathisant).
- **FLASSA state** (`App\Services\FlassaState`): `Required` (10 €, 18+),
  `IncludedFree` (0 €, present, < 18), `NotApplicable` (absent, sympathisant).
- **assuranceAllowed**: false for sympathisant (no licence → no personal cover).

Licences are `membership_fee_components` rows distinguished by the `kind` column
(`ffessm_licence`, `flassa`, `assurance`, `other`); their selection is derived,
never user-chosen.

### Season taper reference date
`FeeCalculationService::resolveAsOfDate()`:
- absolute freeze `fee_taper_reference_date` (ThemeSetting) wins, else
- `today + dues_cutoff_grace_days` (ThemeSetting, default 0) — the cutoff falls a
  little later than today to leave the bureau processing time.

### Inputs
- `membership_fees` table: cotisation list prices per season_year × status_id
- `membership_fee_components` table: FFESSM licences, FLASSA, assurances (by `kind`)
- Member's status (status_set constrains offered options) and date of birth
- `seasons.fee_taper_tiers` JSON: `[{from:"MM-DD", pct:N}]`

### Output
- `payment_expected` record: user_id, type='membership', amount_due, communication
  (structured reference), components (JSON breakdown incl. `ffessm_licence` and
  `flassa_state`), provisional flag, status

## Payment Statuses

`payment_expected.status`: `pending` → `partial` → `paid`

Updated by bank reconciliation or manual marking.

## Fee Components (`membership_fee_components`)

| Column | Type | Purpose |
|--------|------|---------|
| `season_id` | FK | Which season this applies to |
| `name` | varchar | Display name (e.g. "Licence FLASSA") |
| `slug` | varchar | Machine identifier (e.g. `lic_adulte`, `flassa`, `ass_loisir1`) |
| `kind` | varchar | Discriminator: `ffessm_licence`, `flassa`, `assurance`, `other` |
| `amount` | decimal(8,2) | Cost of this component |
| `is_base` | bool | Whether this is the base fee (not optional) |
| `is_optional` | bool | Whether member can opt in/out (true only for assurances) |
| `prorata_eligible` | bool | Whether the season taper applies (cotisation base only) |
| `taper_below_age` | tinyint | Age threshold for the per-component age taper (FLASSA = 18) |
| `taper_ratio` | decimal(4,3) | Multiplier below the threshold (FLASSA = 0 = free) |
| `age_anchor_date` | date | Shared prise-de-licence anchor for the age taper |
| `description` | varchar | Explanation shown in calculator |
| `sort_order` | int | Display ordering |

Seeded for season 2027 by `database/seeders/Fee2027Seeder.php` (registered in
`CepSeeder`): 6 cotisations (`membership_fees`), 4 FFESSM licences, 1 FLASSA, 7
assurances.

## Bank Transactions (`bank_transactions`)

| Column | Type | Purpose |
|--------|------|---------|
| `transaction_date` | date | When the bank processed it |
| `amount` | decimal(10,2) | Transaction amount |
| `communication` | varchar | SEPA communication/reference |
| `counterparty` | varchar | Sender name |
| `matched_payment_id` | FK | Linked payment_expected (after reconciliation) |
| `match_score` | int | Weighted match confidence from `matchScore()` (0-100) |
| `status` | varchar | unmatched, matched, confirmed, rejected |
| `statement_ref` | varchar(100) | Bank statement reference number |
| `confirmed_by` | FK | Bureau member who confirmed |

## Payment QR Codes — RETIRED (2026-09)

Payment/SEPA/EPC QR codes were removed. Rationale:
- The **EPC069-12** standard is deprecated.
- **Wero** (the EPC successor) is becoming a closed standard not suitable for open QR generation.

Dues payment now relies on the **printed IBAN + BIC + structured communication** shown on the `/dues` page and on event payment panels. Members copy the communication string into their banking app manually.

Removed routes/methods:
- `GET /qr/sepa-public` → `QrCodeController::sepaPublic` (public EPC QR)
- `GET /qr/sepa/{payment}` → `QrCodeController::sepa` (per-payment EPC QR)
- `GET /qr/payment` → `QrCodeController::signedPaymentQr` (signed-URL QR)
- `GET /pay/verify` → `QrCodeController::verifyPayment` (verification landing page)
- `QrCodeController::buildSignedUrl` helper
- Views `resources/views/cotisation.blade.php` and `resources/views/payment-verify.blade.php`

### Remaining QR Types (unchanged)
- **vCard QR** (`GET /qr/vcard`): member's contact card
- **Federation QR** (`GET /qr/federation/{licence}`): licence number QR for dive checks

## Bank Reconciliation

### Import
Bureau uploads a bank statement → `BankReconciliationService::parseXlsxStatement()` (the bank's own XLSX
account-history export — preferred, since it has typed dates/amounts, a real IBAN, and all four
communication lines, unlike the PDF export), `parsePdfStatement()`, or `parseStatement()` (plain delimited
text) → creates `bank_transactions` records.

### Matching Algorithm (`suggestMatches()` / `matchScore()`)
Rule-based weighted score per (transaction, pending payment) pair, capped at 100,
suggested only at `score >= 60` (`BankReconciliationService::matchScore()`,
`app/Services/BankReconciliationService.php:821-874`):
- communication contains the payment's reference string: +80
- amount matches exactly: +20, or within €5: +10
- member's last name appears in the communication: +30
- counterparty IBAN matches the member's stored IBAN: +50
- counterparty (IBAN or name) was previously linked to this member via `learnCounterparty()`: +50

### AI Second Pass (`aiMatchRemaining()`)
Whatever `suggestMatches()` leaves unresolved (typos, abbreviated references,
generic transfer text) is sent in one batch to Cloudflare Workers AI
(`askCloudflareToMatch()`), which proposes matches for the rest. Every result —
rule-based or AI — lands as `status = 'suggested'`, never `'confirmed'`: a
bureau member always reviews before a match is final.

### Confirmation Flow
```
Bureau views suggested matches → clicks Confirm
  → BankReconciliationService::confirmMatch(BankTransaction)
    → Links transaction to payment_expected
    → Updates payment_expected.status = 'paid' (or 'partial')
    → learnCounterparty(): remembers this IBAN/name for the member, so a
      future transfer from the same account scores the "known account" +50
      without needing an exact communication match
    → AuditLog entry
```

### Backfill & Family Payments
`proposeBackfill()`/`createAndConfirmBackfill()` handle a transaction that
arrived with no matching `payment_expected` at all (e.g. paid before the dues
record existed) by resolving the payer from the communication or counterparty
and proposing one. `proposeFamilyBackfill()` additionally tries to explain a
single transfer that covers several family members' dues at once, searching
fee-amount combinations that sum to the transaction amount.

## Event Deposits

Events can have up to 3 deposit stages:
- `deposit_1_date` + `deposit_1_amount`
- `deposit_2_date` + `deposit_2_amount`
- `deposit_3_date` + `deposit_3_amount`

On registration, `PaymentExpected` auto-created with total of configured deposits.

## Dues Calculator

`/dues` (`dues.show`) — bank-transfer preparation screen. Four option groups:
Cotisation CEP (user-chosen, constrained to the member's status_set), Licence
FFESSM + FLASSA (derived, read-only), Assurance Individuelle (optional, gated by
the derived licence). Guests can preview; authenticated members can commit
(`dues.commit` → `payment_expected`, provisional when unclassified). Live
recompute via `resources/js/dues-live.js` (progressive enhancement; the Calculate
button works without JS). Read-only payment summary (Titulaire/IBAN/BIC/Banque/
Montant/Mention) from `ThemeSetting`.

Legacy alias: `/cotisation` redirects to `dues.show`.

## Communication Format

`FeeCalculationService::buildCommunication()` (`app/Services/FeeCalculationService.php:319-326`)
builds the SEPA communication from plain words, not a machine slug:
`{LASTNAME} {FIRSTNAME} Cotisation {YEAR} {STATUS} [{INSURANCE TIER}]`
— e.g. `DUPONT JEAN Cotisation 2027 Externe Loisir 1 Top`. Deliberately
human-readable rather than coded, because the member has to read and type this
string back into their banking app — the same wording is also what
`LedgerClassificationService::deriveCotisationDetails()` parses back out of a
bank statement, so most members type it back almost verbatim.

## Key decisions

- **The cotisation base is tapered; the derived licence/insurance are not.** `FeeCalculationService::calculate()` only applies `taperPercentage()` to `baseAfterTaper` (`app/Services/FeeCalculationService.php:58-60`) — FFESSM/FLASSA/assurance amounts are federation-set, not the club's to discount.
- **FLASSA/licence selection is derived, never a user choice.** `LicenceResolver` computes the FFESSM band and FLASSA state from status + age at a shared anchor date (`app/Services/LicenceResolver.php`); the only member-facing override is the Honoraire "no licence" pseudo-option (`FeeCalculationService::declinesLicence()`, line ~104) — this keeps the dues calculator from needing per-member federation-rules knowledge.
- **The reconciliation communication is prose, not a parseable code, by design.** See "Communication Format" above — optimizing for what a human retypes correctly, accepting that `LedgerClassificationService` has to parse free text back out instead of a fixed format.
- **Matching never auto-confirms.** Both the rule-based pass and the Cloudflare AI pass only ever set `status = 'suggested'` (`app/Services/BankReconciliationService.php:310-346, 357-406`) — a bureau member must click Confirm; money is never marked paid without a human in the loop.
- **Re-importing the full bank export is expected, so duplicates must be detected by content, not by "new row since last import."** The bank's XLSX export is always the complete account history, not a diff; `alreadyImported()` checks (date, amount, communication, counterparty) before inserting, checking both current and legacy-blank-IBAN counterparty shapes (`app/Services/BankReconciliationService.php:82-90`).
- **SEPA/EPC QR codes were deliberately removed (2026-09)**, not merely unimplemented: EPC069-12 is deprecated and its successor Wero is becoming closed, so the club reverted to printed IBAN/BIC/communication that the member copies manually — see "Payment QR Codes — RETIRED" above.

## Test coverage

- `tests/Unit/FeeCalculationServiceTest.php` — pure calculation unit tests for `calculate()`'s formula pieces.
- `tests/Feature/DuesWorkedExamplesTest.php`, `tests/Feature/DuesCalculatorTest.php`, `tests/Feature/DuesCalculatorControllerTest.php`, `tests/Feature/DuesPipelineE2ETest.php` — end-to-end dues scenarios through the `/dues` controller and commit flow.
- `tests/Feature/MinorClubFeeTest.php` — under-18 cotisation taper at the age anchor.
- `tests/Feature/FeeTaperTest.php` — season `fee_taper_tiers` percentage schedule resolution.
- `tests/Feature/MembershipFeeAliasTest.php` — fee-alias statuses (Famille/Associé/Assimilé) falling back to Membre de droit's fee.
- `tests/Feature/AdminFeeComponentTest.php` — bureau CRUD on `membership_fee_components`.
- `tests/Feature/ProfileCotisationLinkingTest.php` — linking a member's profile to their cotisation record.
- `tests/Feature/PaymentQrRetiredTest.php` — asserts the removed QR routes/views are gone and the remaining vCard/federation QR types still work.
- `tests/Unit/BankReconciliationServiceTest.php` — pure parsing/scoring unit tests (date parsing, IBAN normalization) that don't touch the database.
- `tests/Feature/BankReconciliationXlsxImportTest.php` — XLSX statement import, header validation, duplicate detection.
- `tests/Feature/BankReconciliationIdentifyMemberTest.php`, `tests/Feature/BankReconciliationCounterpartyLearningTest.php`, `tests/Feature/BankReconciliationManualOverrideLearningTest.php` — rule-based matching and `learnCounterparty()` behavior.
- `tests/Feature/BankReconciliationAiMatchTest.php` — the Cloudflare AI second pass, asserting it only ever produces `'suggested'` (never `'confirmed'`) matches.
- `tests/Feature/BankReconciliationBackfillTest.php`, `tests/Feature/FamilyPaymentBackfillTest.php` — backfilling a payment record for an unmatched transaction, including the family-combination search.
- `tests/Feature/AdminPaymentTest.php`, `tests/Feature/DuesBankSettingsTest.php`, `tests/Feature/PaymentActionChecklistTest.php` — bureau payment admin screens and settings.
- `tests/Unit/LedgerCotisationDerivationTest.php` — parsing the communication string back into cotisation details for reconciliation.
