## voting.md — Voting System

### Why this exists

Diving clubs run statutory AG (general assembly) votes — approve accounts, elect the board — and informal polls (pick a trip destination). Both need to work for members who can't attend in person: a token-based link stands in for a physical ballot. Elections legally need secrecy (`token_hash = null`, irreversible) while routine approvals don't, so the two modes exist to match the right amount of ceremony/anonymity to the decision, instead of forcing every vote through heavyweight anonymous-election machinery.

## Overview

Two voting modes: **simple** (public, changeable) and **election** (anonymous, irreversible). Token-based access allows embedding votes in trip proposals or sending links via email. Auto-open/close via scheduled job. Votes can stand alone (a single question, `VoteController`/`VotePublicController`) or be bundled into a `VoteGroup` — one AG session with several questions sharing one token (`VoteGroupController`/`VoteGroupPublicController`).

## Data Model

| Table | Purpose | Key Columns |
|-------|---------|-------------|
| `votes` | Vote definitions | id, vote_group_id (nullable FK), title, description, mode (simple/election), allow_multiple, allow_change, num_positions, min_vote_pct, is_public, status, opens_at, closes_at, created_by, deleted_at |
| `vote_groups` | Bundles several votes under one cycle (e.g. a multi-position election) | id, title, description, status, opens_at, closes_at, created_by |
| `vote_options` | Choices for a vote | vote_id, label, sort_order |
| `vote_tokens` | Per-user access tokens | vote_id, vote_group_id (nullable FK), user_id, token (unique 128-char), is_consumed, consumed_at |
| `vote_ballots` | Cast votes | vote_id, vote_option_id, token_hash (SHA-256 of token, or null for elections) |

## Modes

### Simple Mode
- `token_hash` stored on ballots — links ballot to voter (non-anonymous)
- `allow_change = true` → voter can update their choice until closes_at
- `allow_multiple = true` → voter can select multiple options
- Live results visible to bureau

### Election Mode
- `token_hash = null` on ballots — completely anonymous, no link back to voter (`VotePublicController::cast`, app/Http/Controllers/VotePublicController.php:69)
- `is_consumed` flag on token prevents re-voting (irreversible) — checked before any ballot is written, not just before the final submit
- `num_positions` defines how many candidates a voter can select (e.g. elect 3 from 8)
- Once consumed, cannot be changed

## Status Flow

```
draft → open → closed
  ↘       ↘
   cancelled (manual, any time before closed)
```

Transitions:
- `draft` → `open`: manual or auto via `opens_at` timestamp
- `open` → `closed`: manual or auto via `closes_at` timestamp
- `draft`/`open` → `cancelled`: manual, via `VoteController::cancel()`

## Controllers

### `Admin\VoteController` (Bureau)

| Method | Route | Purpose |
|--------|-------|---------|
| `index` | `GET /admin/votes` | List all votes with stats |
| `create` | `GET /admin/votes/create` | Create form |
| `store` | `POST /admin/votes` | Save vote + options |
| `show` | `GET /admin/votes/{vote}` | Results view |
| `generateTokens` | `POST /admin/votes/{vote}/tokens` | Generate access tokens for every eligible (verified, non-`former`) member who doesn't already have one |
| `sendTokens` | `POST /admin/votes/{vote}/send-tokens` | Queue the voting-link email to every token holder |
| `open` | `POST /admin/votes/{vote}/open` | Manually open |
| `close` | `POST /admin/votes/{vote}/close` | Manually close |
| `cancel` | `POST /admin/votes/{vote}/cancel` | Cancel a vote (sets status to `cancelled`) |

A vote cannot currently be edited or deleted once created — there is no `edit`/`update`/`destroy` on this controller.

### `Admin\VoteGroupController` (Bureau) and `VoteGroupPublicController`

Mirrors `VoteController`/`VotePublicController` but operates on a `VoteGroup` and its child `Vote` rows as one unit: `store` creates the group plus one `Vote`+options per `questions[]` entry in a single request; `open`/`close` cascade status to `$voteGroup->votes()->update(...)`; `generateTokens` issues one `vote_group_id`-scoped token per eligible member (shared across all questions in the group) rather than per-vote. Routes: `GET/POST /admin/vote-groups...`, public ballot at `GET/POST /vote-group/{token}` (`routes/admin.php:340-346`, `routes/web.php:480-481`).

### `VotePublicController` (Token-based, no auth required)

| Method | Route | Purpose |
|--------|-------|---------|
| `show` | `GET /vote/{token}` | Display ballot form |
| `cast` | `POST /vote/{token}` | Submit vote |

`VoteGroupPublicController::cast` (app/Http/Controllers/VoteGroupPublicController.php:40) loops over every question in the group, applying the same per-vote `allow_change`/election-cap rules as the single-vote path, and marks the one shared token consumed only after all questions are processed.

## Scheduled Job: `AutoOpenCloseVotes`

Runs **every minute**. Opens votes where `opens_at <= now()` and status is `draft`. Closes votes where `closes_at <= now()` and status is `open`.

## Article Integration

Articles have a nullable `vote_id` FK. Trip proposals (`article_type = 'trip_proposal'`) can embed a vote directly in the article view, allowing members to vote on trip destinations inline.

## Token Generation

Tokens are **not** generated automatically on create or open — bureau explicitly triggers `generateTokens`, then `sendTokens` to queue the voting-link email. The token URL (`/vote/{token}` or `/vote-group/{token}`) is sent via email or linked from the article. Eligibility is "verified + not inactive" in both controllers, but implemented two different ways that currently produce the same result since `MemberStatus::INACTIVE_SLUGS = ['former']` (app/Models/MemberStatus.php:34):
- `VoteController::generateTokens` hardcodes `status.slug != 'former'` (app/Http/Controllers/Admin/VoteController.php:80).
- `VoteGroupController::generateTokens` goes through the shared `MemberStatus::inactiveIds()` helper (app/Http/Controllers/Admin/VoteGroupController.php:94) — the more future-proof path if more statuses are ever marked inactive.

## Validation

- `VoteController::store` and `VoteGroupController::store` validate inline (`$request->validate([...])`) rather than via a Form Request — title required, mode in [simple, election], options array min 2, opens_at/closes_at as dates; election additionally requires `num_positions` (min 1, max 20).
- `app/Http/Requests/StoreVoteRequest.php` exists but is **not referenced anywhere** in `app/` or `routes/` — its field names (`type`, `max_choices`) don't even match the current schema (`mode`, `num_positions`). Treat it as dead/stale code, not as the real validation path.

## Key decisions

- **Election vs simple mode as a stored enum, not two models**: `votes.mode` (`simple`/`election`) branches behavior inside one controller/model pair (`VotePublicController::cast`, app/Http/Controllers/VotePublicController.php:49 and :77) rather than splitting into separate classes — keeps the shared plumbing (token lookup, option-ownership check, open/closed guard) in one place since the only real differences are anonymity and changeability.
- **Anonymity is enforced by what's written, not by access control**: election ballots store `token_hash = null` (app/Http/Controllers/VotePublicController.php:69) so there is no column in the database that could ever be joined back to a voter — anonymity survives even a full DB dump/admin query, not just the UI.
- **`is_consumed` makes elections irreversible independent of `token_hash`**: simple-mode "no change allowed" is enforced by checking for an existing ballot row (app/Http/Controllers/VotePublicController.php:79), but election mode uses a dedicated boolean checked *before* any ballot write (app/Http/Controllers/VotePublicController.php:50) — needed because an anonymous ballot can't be looked up by voter to detect "already voted".
- **Options are vote-scoped at validation time**: `Rule::exists('vote_options', 'id')->where('vote_id', $vote->id)` (app/Http/Controllers/VotePublicController.php:46) stops a crafted request from recording a ballot against an unrelated vote's option — covered by `test_cannot_cast_ballot_for_an_option_from_another_vote` and `test_election_ballot_rejects_option_from_another_vote`.
- **`VoteGroup` wraps `Vote` rather than `Vote` growing a "multi-question" mode**: an AG session (accounts + board election in one sitting) is modeled as one `VoteGroup` owning several ordinary `Vote` rows with their own `mode` each (app/Http/Controllers/Admin/VoteGroupController.php:59-80) — lets a single token (`vote_group_id` on `vote_tokens`) grant access to a mixed ballot of simple and election questions without a parallel data model.
- **Status transitions are a plain string column, no state machine package**: `status` moves `draft → open → closed`/`cancelled` via direct `update(['status' => ...])` calls in both the admin controllers and `AutoOpenCloseVotes` — adequate because the only automated transitions are time-based opens/closes on a 1-minute cron tick (app/Jobs/AutoOpenCloseVotes.php:18).

## Test coverage

- `tests/Feature/VoteWorkflowTest.php` — single-vote path: simple cast/change, election irreversibility and anonymity (`token_hash` null), cross-vote option-ownership rejection for both modes, closed-vote rejection, token generation.
- `tests/Feature/VoteGroupTest.php` — grouped-vote path: creating a multi-question group, `generateTokens` excluding former members, casting a mixed simple+election ballot in one submission, rejecting over-selection on a grouped election question.
