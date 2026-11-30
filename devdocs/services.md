## services.md — Business Logic Services (43 classes in `app/Services/`, plus 5 more under `app/Services/Homogeneity/` — see `devdocs/homogeneity.md`)

## Core Domain Services

### FeeCalculationService
Computes annual membership fees. Formula: `base_amount × status_modifier × age_discount + optional_components`.
- `calculate(User, seasonYear, optionalSlugs)` → {total, components[], communication}
- `breakdown(User, seasonYear, optionalSlugs)` → detailed line items
- `createPaymentExpected(User, seasonYear, optionalSlugs)` → persists the expected payment
- `buildCommunication(User, seasonYear, optionals)` → SEPA communication string

### MedicalComplianceService
Enforces per-federation medical certificate rules, independently per active federation (compliant if ANY active federation considers the cert valid). See `devdocs/medical.md`.
- `isCompliant(User, ?atDate)` → bool (can they dive on that date?)
- `getStatus(User, ?atDate)` → {status, badge, label, days, cert, warnings}
- `evaluateCertificate(Document)` → processes an uploaded medical cert, updates expiry tracking (demotes any earlier `is_current` doc first)

### EventRegistrationService
Handles event registration, cancellation, and waiting list promotion. Extracted from EventController.
- `registerMember(Event, User target, User actor, ?comment, ?transitMode)` → {success, message, warning}
- `registerNonMember(Event, name, ?comment, User actor)` → {success, message}
- `cancel(Event, EventRegistration, User actor, ?cancelComment)` → {success, message}
- `recheckLicence(EventRegistration)` → re-evaluates the federation-licence gate for a `pending_licence` registration
- Internally handles: medical compliance warning (does not block registration), federation-licence gate (`pending_licence` status), waiting list, deposit payment generation, trip participant sync

### TripSettlementService
5-step cost-splitting for long trips. See `devdocs/trip-settlement.md`.
- `calculate(Event)` → {global_pool, transit_pool, local_subsidy, driver_bounties, participants[]}

### BankReconciliationService
Matches bank statement lines to expected payments using fuzzy string matching on communication fields.
- `parseStatement(text)` → array of parsed transactions
- `parsePdfStatement(pdfPath)` → same, from PDF
- `suggestMatches()` → proposed transaction↔payment matches
- `confirmMatch(BankTransaction)` → marks as reconciled

### DiveGroupProposalService
Auto-generates buddy palanquées respecting `DiveGroupRule` records (cert level gaps, depth limits, leader requirements) — DB-driven and configurable per federation via admin, not a fixed code list; currently 40 seeded rules, loaded with no scope filter. See `devdocs/dive-groups.md`.
- `propose(Event, ?maxDepth)` → array of suggested groups

### SwapSuggestionService
Suggests member swaps between dive groups to improve homogeneity.
- `suggest(Event)` → array of {from_group, to_group, member, improvement_score}

## Email & Communication

### MailBalancer
Load-balances outbound email across 4 providers (Resend primary + secondary, Mailjet via local Postfix relay, Brevo), picked by lowest usage-today among those configured and under their daily cap. See `devdocs/email.md`.
- `nextProvider()` → provider name with remaining quota
- `configureForNext()` → configures Laravel's mailer for next send
- `todayCounts()` → sends per provider today
- `totalRemaining()` → total sends still available today

### MailAliasService
Resolves inbound email aliases to recipient lists. See `devdocs/email.md`.
- `resolve(alias)` → {emails[], label, auth_level}
- `resolveMultiple(aliases)` → merged result across multiple aliases
- `isAuthorized(senderEmail, alias)` → can this person send to this alias?
- `eventMailto(eventId)` → generates the mailto address for an event

### InboundMailFilter
Strips signatures, quoted replies, corporate disclaimers from forwarded emails. Three-tier: DOM-based HTML stripping, config dictionary anchors, standard delimiters.
- `filter(body, ?eventId, ?senderEmail)` → {body, needs_review, review_reason}

### PushNotificationService
Web push notifications (VAPID/PWA).
- `sendToUser(User, title, body, ?url, ?icon)` → delivers push
- `sendToRole(roleSlug, title, body)` → all users with that role
- `sendToBureau(title, body)` → bureau members

### ArticleTranslationService
Auto-translates articles to all enabled locales via Cloudflare Workers AI (M2M-100), falling back to DeepL if Cloudflare fails (DeepL is skipped for `lb`, which it doesn't support).
- `translate(Article, targetLocale, sourceLocale, force: bool)` → ArticleTranslation
- `translateAll(Article, locales, sourceLocale)` → translates to all
- `markStaleIfChanged(Article)` → flags existing translations as needing re-translation

### SocialPublishService
Auto-publishes event photos to Facebook/Instagram. See `devdocs/social-publishing.md`.
- `isEligible(EventPhoto)`, `isEligibleForFacebook(EventPhoto)`, `isEligibleForInstagram(EventPhoto)` → platform-specific eligibility checks (quality, faces, recency)
- `publishToFacebook(EventPhoto)` / `publishToInstagram(EventPhoto)`
- `processQueue()` → processes pending eligible photos

## Payments & Ledger

### MembershipRenewalService
Season cotisation renewal: outstanding balances, proposals, manual payment recording, honoraire auto-paid, federation-licence-pending queue.
- `hasPaid(User, year)`, `outstanding(year)`, `proposal(User, year)`, `priceList(User, year)`
- `markPaid(User, year, amount, components)` / `markPaidManually(...)` → PaymentExpected
- `recordSeasonPaid(PaymentExpected)` → appends the season to `cotisation_years`
- `markHonorairesPaid(year)` → used by the scheduled `members:mark-honoraires-paid` command
- `pendingLicenceMembers()` / `clearLicencePending(userIds, federationAcronym)` → the `pending_licence` registration-status queue (see `EventRegistrationService`)

### LedgerClassificationService / LedgerStatementImportService
Bank-statement ledger import and auto-classification (separate from the older `BankReconciliationService`/dues-matching flow above).
- `LedgerStatementImportService::import(path, originalName, uploader)` → imports a statement file
- `LedgerClassificationService::classify(LedgerTransaction)` / `reevaluate(...)` → categorizes a transaction
- `matchMember(name)` → fuzzy name match to a `MemberDetail`
- `parseCotisationText(text)` → extracts category/insurance hints from a transaction's communication

## Equipment & Facilities

### EventGearLoanService / EquipmentReturnService / GearShorthandParser
Event-page quick-entry gear lending — parses shorthand like `t14 r22 j36m 2w` (tank/regulator/BCD/weight) into loans. See `devdocs/equipment.md`.
- `GearShorthandParser::tokenize(text)` → parsed tokens
- `EventGearLoanService::preview(text, EventRegistration)` / `apply(registration, preview)` / `currentGear(registration)`
- `EquipmentReturnService::preview(text)` / `apply(preview)` → bulk-return by the same shorthand

### BackupService
Full database + files backup with manifest, retention, admin UI.
- `create(includeFiles)` → creates ZIP backup with manifest JSON
- `list()` → available backups with sizes and dates
- `readManifest(path)` → backup metadata
- `prune(keep)` → deletes old backups beyond retention count

### LicenseService
RSA-signed license verification. Free tier ≤200 members, paid above. See `devdocs/license.md`.
- `needsLicense()` → bool (member count > 200?)
- `isValid()` → bool (license signature valid and not expired?)
- `verify(licenseString)` → validates signature against public key
- `memberCount()` → current active member count

### ThemeService
6 visual presets (Ocean, Coral, Lagoon, Abyss, Tropical, Arctic) + custom colors + dark mode + 3 site layouts (Default, Professional, Minimal).
- `css()` → generated CSS variables string
- `settings()` → current theme config from DB
- `presets()` → available preset definitions

### ImageQualityService
Scores uploaded images for quality (resolution, clarity). Used by social publish eligibility.
- `score(filePath)` → integer 0-100

### FaceDetectionService
Detects faces in photos (for social media eligibility and profile photo validation).
- `hasFaces(imagePath)` → bool
- `detect(imagePath)` → array of face bounding boxes

### NewsletterStencilSlicer
Splits a newsletter artwork image into themed header/footer/separator assets.
- `slice(inputPath, outputDir)` → array of generated asset paths
- `extractPrimaryColor(inputPath)` → hex color from the artwork

## Infrastructure

### ScheduleHeartbeat
Monitors scheduled job execution. Stores last beat time and payload.
- `beat(task, ?message, ?durationMs)` → records successful execution
- `fail(task, message)` → records failure
- `all()` → all heartbeats with status

### UpdateService
Checks for and applies git-based updates.
- `checkForUpdate()` → {current_commit, latest_commit, behind_count}
- `applyUpdate()` → git pull + migrate + cache clear
- `currentCommit()` → {hash, message, date}

### UddfService
Imports/exports dive logs in UDDF (Universal Dive Data Format) XML.
- `parse(xmlContent)` → parsed dive log array
- `export(User, diveGroupMembers)` → UDDF XML string

### DanExportService
Exports dive group data for DAN (Divers Alert Network) reporting.
- `export(diveGroupMembers)` → formatted export string

### EmailStatsService
Aggregates email delivery statistics.
- `forDate(date)` → {sent, failed, bounced, by_provider}

### EventAutomationService
Rule-based automation for events (e.g. auto-actions when registration closes or an hours-before-event checkpoint is reached). Driven by the scheduled `events:evaluate-automation` command.
- `resolveRules(Event)` → applicable automation rules
- `evaluate(Event)` → runs due rules, dispatches `SendEventAutomationEmail`

### Other undocumented services (grep `app/Services/` for full list — not all 43 are written up here)
`CloudflareUsageService`, `CloudflareVisionOcrService` (Workers AI usage tracking / OCR), `ComptesRendusActionExtractionService` (kanban extraction from compte-rendu documents, see `scheduled-tasks.md`), `DocumentClassifierService`, `LicenceDerivation`, `LicenceResolver`, `LlmClient`, `MemberExportService`, `PdfTextExtractionService`, `WordTextExtractionService`, `FlassaState`, `BrevoTransport`.

## Dependencies Between Services

- `EventController` → `EventRegistrationService` (register, cancel, waitlist)
- `EventRegistrationService` → `MedicalComplianceService` (registration warning), licence gate (`pending_licence`)
- `TripSettlementController` → `TripSettlementService`
- `PaymentController` → `FeeCalculationService`, `BankReconciliationService`
- `EmailController` → `MailBalancer`, `MailAliasService`
- `PollInboundMail` → `MailAliasService`, `InboundMailFilter`
- `NewsletterController` → `NewsletterStencilSlicer`, `MailBalancer`
- `DiveGroupController` → `DiveGroupProposalService`, `SwapSuggestionService`
- `BackupController` → `BackupService`
- `ProfileDocumentController` → `MedicalComplianceService`
- `EventGearLoanService` / `EquipmentReturnService` → `GearShorthandParser`
- `LedgerStatementImportService` → `LedgerClassificationService`
