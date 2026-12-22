# gdpr-data-inventory.md — Field-by-field data inventory

### Why this exists

GDPR's purpose-limitation and data-minimization principles (Art. 5(1)(b)/(c))
require being able to say, for any personal-data field collected, *why* it's
collected and *how long* it's kept. This is also most of what a Record of
Processing Activities (Art. 30) requires. This document is that inventory —
it complements [`gdpr.md`](gdpr.md), which covers the consent/export/erasure
*mechanism*; this covers *what data exists and why*, table by table.

**This is a draft built from the schema and code, not a legal sign-off.**
Fields marked ⚠️ under "Needs confirmation" (§8) are ones where the code
doesn't state a purpose or legal basis — I've guessed the likely reason from
context, but the Bureau should confirm or correct them, not take my guess as
settled.

### Legend

- **Legal basis**: `MC` membership contract (Art. 6(1)(b)) · `LI` legitimate
  interest (Art. 6(1)(f)) · `LO` legal obligation (Art. 6(1)(c) — Luxembourg
  a.s.b.l./accounting law, federation insurance requirements) · `CO` consent
  (Art. 6(1)(a), tracked in `gdpr_consents`)
- **SC** = special category data (Art. 9) — health/medical. Needs an Art.
  9(2) condition, not just an Art. 6 basis; currently relies on the member's
  `data_processing` consent, which is Art. 9(2)(a) (explicit consent) — worth
  the Bureau explicitly confirming that's the intended basis, since Art. 9 is
  stricter than ordinary consent.
- **Retention**: references the periods already stated in the public privacy
  policy (`resources/views/legal/privacy.blade.php` §5/§7) where one exists;
  flagged `undefined` where no automated or documented period exists yet.

---

## 1. Identity & contact — `users`, `member_details`, `user_emails`

| Field(s) | Purpose | Basis | Retention |
|---|---|---|---|
| `users.username`, `primary_email`, `password` | Account/login | MC | 3yr post-lapse (`PurgeExpiredMemberData`) |
| `users.preferred_locale`, `status_id`, `role_id` | Localization, membership state, access control | MC | 3yr post-lapse |
| `member_details.first_name`, `last_name` | Identification | MC | 3yr post-lapse |
| `member_details.phone_private/office/mobile`, `club_email` | Contact | MC | 3yr post-lapse |
| `member_details.address_line1/2`, `city`, `postal_code`, `country` | Contact, mailed correspondence | MC | 3yr post-lapse |
| `member_details.avatar_path` | Profile display | CO (member uploads it) | 3yr post-lapse; deleted immediately on erasure |
| `user_emails.*` | Secondary/verified emails | MC | 3yr post-lapse; deleted outright on erasure (not anonymized) |
| `member_details.family_id` | Groups household members for shared billing/registration | MC | 3yr post-lapse |

## 2. Special-category — health & medical (⚠️ Art. 9)

| Field(s) | Purpose | Basis | Retention |
|---|---|---|---|
| `documents.cert_type`, `date_established`, `expiry_date`, `is_compliant`, `compliance_notes` | Medical fitness-to-dive certificate tracking (legally required to dive) | LO + CO(SC) | 3yr post-lapse; file deleted on erasure |
| `documents.restriction_nitrox_only`, `restriction_notes`, `restriction_depth_limit_m`, `restriction_dives_per_day`, `restriction_no_apnea` | Doctor-imposed diving restrictions, enforced at event registration | LO + CO(SC) | 3yr post-lapse |
| `member_licences.medical_cert_expiry` | Federation licence medical-validity tracking | LO + CO(SC) | 3yr post-lapse |
| `external_registrations.external_medical_valid_until` | Same, for non-member guests on a federated event | LO + CO(SC) | **undefined** — this table has no erasure/retention hook at all (guests aren't `users` rows, so `PurgeExpiredMemberData` never touches it) |

Legacy pre-`documents`-table medical certificate files (matched by folded
name, see `gdpr.md` §"Legacy medical files") are covered by the same erasure
flow, but **only when triggered by that member's own erasure** — there's no
independent sweep of orphaned legacy files for people who were never in the
`documents` table at all.

## 3. Certification & diving record

| Field(s) | Purpose | Basis | Retention |
|---|---|---|---|
| `member_details.certification_level`, `other_certifications`, `brevet_date`, `dive_count`, `total_dives`, `last_dive_date` | Diving qualification/experience, used to gate event registration and dive-group assignment | MC | 3yr post-lapse |
| `user_certification_levels.*`, `member_licences.licence_number`, `federation_key` | Federation certification/licence record | LO (federation reporting) | 3yr post-lapse |
| `licence_scans.extracted_name`, `extracted_number`, `image_path` | OCR'd federation licence card, matched to a member | LO | ⚠️ no purge job found — persists indefinitely even after the owning member is erased, since `matched_user_id` isn't cleared by `GdprErasureService` |
| `member_details.air_consumption`, `ease_level` | Self-assessed/observed dive-skill metrics, used for dive-group pairing | MC | 3yr post-lapse |
| `member_details.apnea_level`, `is_lifeguard`, `is_photographer` | Role/skill flags used for event staffing and group assignment | MC | 3yr post-lapse |

## 4. Financial

| Field(s) | Purpose | Basis | Retention |
|---|---|---|---|
| `payment_expected.*`, `member_account_entries.*` | Membership fee / event cost tracking | MC + LO | **10yr** (Luxembourg accounting law) — not anonymized on erasure, per `gdpr.md` |
| `ledger_transactions.*`, `ledger_counterparties.iban`, `bank_transactions.*` | Bank statement reconciliation | LO | 10yr |
| `member_details.iban`, `account_holder_name` | Reimbursements (trip cost-sharing, equipment deposits) | MC | 3yr post-lapse — ⚠️ this sits in `member_details` and so *is* anonymized by `GdprErasureService`, unlike the ledger/payment tables it feeds; worth the Bureau confirming that's intentional given 10yr accounting retention applies to the transactions themselves |
| `trip_receipts.amount`, `image_path` (receipt photo) | Expense reimbursement | MC | 10yr (tied to event financial record) |
| `external_registrations.external_member_iban` | Reimbursing a non-member guest | MC | **undefined** (see §2 — this table has no retention hook) |

## 5. Event participation & equipment

| Field(s) | Purpose | Basis | Retention |
|---|---|---|---|
| `event_registrations.*`, `trip_participants.*`, `dive_group_members.*` | Event/trip rostering, dive-group planning | MC + LI (safety — knowing who's underwater) | 10yr (event history, per `gdpr.md` — retained, person anonymized) |
| `instructor_availabilities.*` | Instructor scheduling | MC | 3yr post-lapse |
| `equipment_loans.user_id`, `loaned_at`, `returned_at` | Club gear checkout tracking (accountability for loaned equipment) | LI | ⚠️ no explicit retention found — follows `users` only if FK is set to cascade; worth confirming |
| `event_weight_loans.*` | Same, for dive weights | LI | same as above |

## 6. Communications

| Field(s) | Purpose | Basis | Retention |
|---|---|---|---|
| `email_log.to_email`, `subject`, `body`, `from_email` | Delivery record / troubleshooting for transactional email | LI | ⚠️ **undefined** — no purge job found; full email bodies accumulate indefinitely, including to recipients who are no longer members |
| `mail_list_contacts.email`, `name`, `subscribed` | Opt-in mailing list (non-members) | CO | undefined |
| `mail_forwarding_rules.*` (personal vanity aliases), `external_contacts.*` | Mail routing for members/external correspondents (this session's reply-routing work) | MC / LI | undefined |
| `document_dispatch_recipients.*`, `document_dispatch_opens.ip_address`, `user_agent` | Tracks delivery/opens of dispatched documents (e.g. AGM minutes) | LI | undefined |
| `newsletter_approvals.*` | Internal sign-off workflow before sending | LI | n/a (internal Bureau workflow, not member-facing) |

## 7. Security, access & technical logs

| Field(s) | Purpose | Basis | Retention |
|---|---|---|---|
| `login_records.ip_address`, `user_agent`, `country_code/name` | Login audit trail | LI (security) | ⚠️ **undefined** — no purge job found |
| `failed_login_attempts.email`, `ip_address` | Brute-force detection | LI (security) | ⚠️ **undefined** |
| `password_reset_requests.email`, `ip_address` | Abuse detection on the reset flow | LI (security) | ⚠️ **undefined** |
| `audit_logs.old_values`, `new_values` (JSON diffs), `ip_address` | Change history / compliance proof, including proof of erasure itself | LO | 24 months default (`PurgeAuditLogs`, admin-configurable via `audit_retention_months`) — **but** a diff row recorded *before* a member's erasure still contains their pre-anonymization personal data (e.g. `old_values: {"first_name":"Jane"}`) and is kept until that 24-month window expires regardless of the member's own erasure |
| `page_visits.*` | "Signed-in page views" (privacy policy §7) | LI | 3 days (`PrunePageVisits`, `tracking.retention_days`) |
| `traffic_ip_visits.*`, `traffic_ip_uri_stats.*` | "Visit counts by IP address" (privacy policy §7) | LI | 30 days with IP / 90 days aggregated (`SyncTrafficStats`) |
| `push_subscriptions.endpoint`, `p256dh`, `auth` | Web push notification delivery | CO (member opts in) | ⚠️ undefined — not covered by `GdprErasureService`; an erased member's push subscription row would persist pointing at a now-anonymous user |
| `user_social_accounts.provider_user_id`, `token`, `refresh_token` | OAuth sign-in | MC | 3yr post-lapse; deleted outright on erasure |
| `sessions.*` | Laravel's own session store | MC | Laravel session lifetime (`config('session.lifetime')`), not a GDPR-specific policy |

## 8. Minors & guardianship

| Field(s) | Purpose | Basis | Retention |
|---|---|---|---|
| `guardian_links.guardian_user_id`, `minor_user_id`, `relationship` | Links a parent/guardian account to a minor's | MC + LO (minors can't contract alone) | Follows the minor's own 3yr post-lapse record |
| `parental_consents.consent_type`, `granted`, `document_path` | Parental consent for a minor's specific activity (e.g. diving below a depth threshold) | CO | ⚠️ undefined — `document_path` (a scanned consent form) has no purge hook |

## 9. Non-members & prospects

| Field(s) | Purpose | Basis | Retention |
|---|---|---|---|
| `trial_requests.first_name`, `last_name`, `email`, `phone`, `message` | Trial-dive inquiry handling | CO (they submitted the form) | ⚠️ undefined |
| `buddy_requests.*`, `buddy_responses.message` | Member-to-member dive-buddy matching board | MC | Follows the posting member's own retention, but no explicit sweep found |
| `external_registrations.*` | Non-member guest registering via a partner club | MC (with the partner club) | **undefined** (flagged twice now — §2, §4 — this is the table most worth the Bureau's attention) |

## 10. Consent records

| Field(s) | Purpose | Basis | Retention |
|---|---|---|---|
| `gdpr_consents.consent_type`, `granted`, `granted_at`, `revoked_at` | The three consent types (`data_processing`, `marketing`, `photo_publication`) — see `gdpr.md` | n/a (this *is* the consent record) | Current-state only, no history (per `gdpr.md`'s own noted limitation) |
| `event_photos.gdpr_consent` | Per-photo flag of whether publication consent applies | CO | Follows the photo/event |
| `member_details.show_on_public_site`, `public_photos_banned` | Member-level opt-out of public directory listing / photo publication | CO | 3yr post-lapse |

---

## 11. Excluded — no personal data

Catalog/lookup/config tables with no column tying to an identifiable
person: `activity_types` config, `certification_levels`, `certification_prerogatives`,
`diving_prerogatives`, `dive_sites`, `federations`, `medical_compliance_rules`,
`member_statuses`, `status_sets`, `status_set_members`, `equipment` (the
asset itself — not a loan record), `equipment_maintenance_rules`,
`membership_fee_components`, `seasons`, `season_patterns`, `season_holidays`,
`ledger_tags`, `email_templates`, `menu_items`, `links`, `roles`,
`permissions`, `role_has_permissions`, `theme_settings`, `cache*`, `jobs`,
`job_batches`, `failed_jobs`, `schedule_heartbeats`, `migrations`,
`club_partnerships` (API credentials, not personal data), aggregate-only
traffic tables with no IP/user column (`traffic_daily_stats`,
`traffic_referrer_stats`, `traffic_uri_stats`, `traffic_user_agent_stats`,
`traffic_hourly_stats`, `menu_usage_daily_stats`, `mail_send_stats`,
`cloudflare_ai_usage_stats`), CMS content (`articles`, `article_translations`,
`article_images`, `article_comments` — authored by a member but the content
itself isn't "about" them the way a profile field is), `votes`/`vote_options`/
`vote_groups` (ballots are hashed-token anonymous by design — `vote_ballots.token_hash`),
`kanban_cards` (internal Bureau task tracking), `newsletters`,
`dive_group_rules`, `event_automation_rules`/`_fires`, `social_publish_logs`,
`sync_runs`, `document_intakes`, `library_files` (the file catalog — the
`uploaded_by` FK is a Bureau staff member acting in a work capacity, not a
data subject in the GDPR sense).

---

## Needs confirmation ⚠️

Fields where the code doesn't state *why* they're collected — my best guess
from context, for the Bureau to confirm or correct:

1. **`member_details.sex`, `nationality`, `place_of_birth`, `date_of_birth`, `birth_name`** — likely required for the official federation (FLASSA/CMAS) licence card and its insurance paperwork, not something this app's code states a reason for. Worth confirming that's the actual reason, since if it isn't, these are prime data-minimization candidates.
2. **`member_details.no_personal_email`, `ffessm_handled_externally`** — read as operational flags (member has no personal email on file; their FFESSM licence is managed outside this app) rather than data collected *about* the person for a stated purpose — confirm there's nothing else riding on them.
3. **`member_details.tshirt_size`, `bcd_size`/`bcd_notes`, `suit_brand`/`suit_size`** — clearly equipment-fitting preferences for club gear distribution (MC), but confirm retention: does club gear sizing really need to survive 3 years post-membership, or could it be purged sooner/at erasure time explicitly rather than riding along with the rest of `member_details`?
4. **`external_registrations`** (whole table, §2/§4/§9) — the one table with no retention mechanism at all and real special-category + financial data (medical validity, IBAN) for people who aren't `users` rows and so fall outside every existing GDPR mechanism (`GdprErasureService`, `PurgeExpiredMemberData`, consent tracking). This is the single biggest gap this inventory turned up.
5. **`email_log`, `login_records`, `failed_login_attempts`, `password_reset_requests`, `licence_scans`, `push_subscriptions`, `equipment_loans`, `parental_consents.document_path`** — all accumulate with no purge job. Each is individually low-sensitivity, but "undefined retention" is itself a gap against Art. 5(1)(e) (storage limitation) worth a deliberate decision (even if that decision is "keep indefinitely, documented as such") rather than being silent by omission.
