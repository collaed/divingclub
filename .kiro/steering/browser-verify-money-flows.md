# Browser-Drive + DB-Verify for Payment/Reconciliation Changes

Any change touching `BankTransaction`, `PaymentExpected`, `MemberAccountEntry`,
or `LedgerCounterparty` — matching, confirming, splitting, crediting, linking
— must be exercised through the real UI on staging, not just covered by
PHPUnit, before it's considered done. Feature tests prove the code does what
you told it to; they can't catch a UI path that silently never reaches that
code, or a shared helper (like `learnCounterparty()`) behaving correctly in
isolation but clobbering state when called twice in sequence the way a real
user session actually calls it.

## The pattern

1. Deploy the change to staging (`deploy/deploy-staging.sh`).
2. Drive the actual flow with a real browser — Playwright
   (`npm install -g playwright` + `playwright install chromium` on this box)
   when no interactive browser tool is available, or the user clicking
   through manually when it is. Either way, use the real rendered page and
   real routes, not a direct service-method call.
3. After each step, independently query the staging DB (`tinker`) for the
   exact rows the action should have touched — status, foreign keys, amounts,
   `reconciled_by`/`confirmed_by`, and any side-table row (`LedgerCounterparty`,
   `MemberAccountEntry`) it should or shouldn't have created. Compare against
   what the UI claims happened; don't take a flash-message "Linked!" as proof.
4. If a throwaway account is needed to drive the browser (e.g. a bureau
   login), create it on staging only, with a clearly-tagged `username`
   (`qa_*`), and delete it once done.

This caught a real bug the first time it was used: `learnCounterparty()`
matches by counterparty name string and unconditionally overwrites
`member_id` — fine for one person per bank account, but when two family
members share a payer name, linking the second transaction silently
reassigns the first person's learned counterparty to the second. PHPUnit
alone didn't surface it because no existing test called the method twice
with the same counterparty string for two different members.

## Why

Found during the Keran/Louis Chaussard investigation (2026-12): a bank
transaction can end up fully resolved from the bureau's point of view
(flash message said "Linked") while actually clobbering unrelated state,
and nothing short of checking the DB after the fact reveals it.
