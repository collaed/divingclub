# DivingClub-Manager — TODO

## Social Login Providers

- [ ] **Yahoo OAuth** — Add Yahoo as social login provider (covers 11 members: yahoo.com, yahoo.fr, yahoo.co.uk)
- [ ] **EU Login (CAS)** — Code is ready (`EuLoginController`, routes, button, `apereo/phpcas`). **Blocked: ECAS restricts service URLs to European institution domains by default.** External URLs like `test.clubcep.eu` need explicit approval from the ECAS service team. Use `laxValidate` endpoint (not `proxyValidate`) to allow external users. Contact: `EC-IAM-SERVICE-DESK@ec.europa.eu` or SMT ticket to `DIGIT NUPS IAM BO`. Realistically may not be approved for a non-EU-institution site. Covers 8 members (ec.europa.eu, curia.europa.eu, eib.org, eif.org). Official PHP lib: `ecphp/cas-lib` at code.europa.eu.

## Infrastructure

- [ ] **DNS fix** — Submit GreatHeberg support ticket: .eu registry delegates to topdns.com but zone transfer from heberg.ch master is broken (~1 year)
- [ ] **GitHub deploy key** — Add Hetzner ed25519 key to GitHub repo deploy keys (`ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIMxLCl4Q47VL3CFnISw1vw6KW1IXwvEyBYH+M6kRD8BB hetzner-deploy`)

## Voting Experience

- [ ] **Save-in-progress ballots** — `resources/views/vote/group.blade.php` / `VoteGroupPublicController`: let a voter save partial choices and resume later via the same token link, still fully anonymous (no new identifying state beyond what the token already carries).
  - Live summary near the bottom of the form, updated as choices change (e.g. "3 yes, 1 no, 2 abstains + 5 selections across 3 option sets").
  - Three distinct actions, not one generic submit:
    - **Save** — persists the in-progress state against the token for later resume; copy must make unambiguous that this is *not* a submission.
    - **Reset** — clears all choices made so far in the current session.
    - **Submit** — final; copy must make unambiguous that once submitted the link becomes invalid and the vote can never be viewed or amended again.
  - Button colors should follow standard semantic/impact conventions (e.g. neutral for Save, cautionary for Reset, and Submit styled to stand apart given its irreversibility) rather than three same-colored buttons.
  - JS `confirm()` before any irreversible action (Reset, Submit) where the impact warrants it.
  - Must work well on both mobile and desktop viewports.
  - All new button labels, confirm-dialog text, and the live-summary copy need `__()` translation keys across every supported locale — not just hardcoded French/English strings.

## Code Quality (P2)

- [ ] N+1 eager loading audit
- [ ] Remove `$guarded = []` on 3 models
- [ ] Set `SESSION_SECURE_COOKIE=true` in production
- [ ] Review CORS config
