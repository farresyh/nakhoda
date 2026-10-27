# Nakhoda — current state

Last updated: **2026-10-27** (session 6). This file is **rewritten each session**, not
appended: it answers "where are we, what is true, what is left". The history lives in
[progress-log.md](progress-log.md); decisions live in [adr.md](adr.md); the document
ownership and change rules live in [development-workflow.md](development-workflow.md).

## Where we are

- `main` = `a51e5fc1` (PR #106). Working tree clean; every app deploys from `main`
  automatically (Forge for `backend/`, Vercel for `frontend/`).
- This session shipped five fixes, one release at a time, each proved after deploy:

  | PR | merge SHA | deployment | what changed for a user |
  | --- | --- | --- | --- |
  | #102 | `0eb95ef9` | Forge `81326110` | OCR pages and web-search answers stop costing $0 on the usage report |
  | #103 | `3c8c53b6` | Forge `81331706` | publishing an edit can no longer leave the item with nothing to answer from |
  | #104 | `a50a055c` | Forge `81345688` | a partly-read scanned PDF says so; a broken scanner is no longer reported as a bad file |
  | #105 | `ef961203` | Forge `81349376` | an empty answer is no longer saved as a finished one; four fail-open paths log their status |
  | #106 | `a51e5fc1` | Forge `81356042` | the stuck-message sweep exits non-zero and marks the scheduler when a row cannot be converged |

  Identities are the Forge deployment record at the merge SHA (release id, commit hash,
  `finished`) plus the post-deploy HTTP probes: `/up` 200, `/signin` 200, `/llm/chat` 307
  anonymous and 409 with the indicator cookie. **Content-hash readback was not performed**
  this session — no SSH window was opened, so no deployed file was compared against its
  merge-SHA blob.
- A Forge deploy can still fail on a network fetch during the Vite asset step (observed
  2026-10-26); the recovery is the next merge, because the Forge token in
  `C:/Users/User/.config/nakhoda/.env` has no deploy scope. The cause is still present —
  see open item 2.

## What is true in production (measured 2026-10-26, read-only — **not re-measured 2026-10-27**)

- Knowledge index: **576 servable chunks / 57 versions**; `approved_content` max 600
  characters with 0 over target; 14 `question_variations` and 17 `customer_response_example`
  rows still above 600.
- Chat volume: ~7 assistant rows/day over the last 7 days (chat + builder together).
- `unanswered_questions`: **148 open**, 15 of them new in the last 7 days, and only 5 ever
  published as knowledge — content debt is the dominant product gap.
- `failed_jobs`: **44**, all on the `default` queue, nothing since 2026-09-29 (pre-ADR-091
  history, triaged and deliberately not retried). `queue:assert-clean` covers new ones.
- Recordings: 27 completed, 16 ready_for_review, 2 failed (a 2026-08-18 provider 401), 1
  `analyzing` since 2026-09-09 whose token predates ownership.
- Backups: 8 scheduled artifacts + 1 manifest under `backups/scheduled/`, 3 operator
  checkpoints under `backups/manual/`, 0 legacy objects. The newest artifact was restored
  and verified against its own manifest (46/46 tables, 319/319 indexes).
- Logs: `llm_usage_logs` 1,844 and `re_ranker_logs` 219, both pruned at 180 days.

## What is guaranteed now (shipped invariants)

- An assistant row reaches `answered` only through the versioned completion contract, with
  at least one visible source; the unversioned write is rejected with 409
  `completion_version_required`.
- Retrieval and citation visibility share one predicate; a publish→unpublish race cannot
  leave servable chunks behind.
- A turn's fate is recorded by one owner: persistence has its own budget, the sweep is the
  only convergence path, and a failure marker cannot fake an answer.
- A backup is only a backup when its artifact is verified (listing + data-section read +
  table count + stored byte count), and retention cannot delete an unverified object.
- A failed job is visible daily, and both log tables age out on a configured cutoff.
- The chat status vocabulary is a contract asserted by both apps.
- **Every model label the app writes has a rate**, and the test iterates all four labels
  rather than the two it used to; the OCR service exposes its label so a model change goes
  red instead of pricing at 0.0.
- **A publish either serves the new version or keeps the old chunks**: they are deleted by
  the chunk job only after the replacement is written, and an exhausted job logs
  `knowledge.chunk_failed` with the item and version ids.
- **A partially read scanned PDF says so on the row the leader reviews**; an unavailable
  scanner is reported as unavailable, not as an unreadable file, and parser failures are
  logged with the exception class.
- **A chat turn cannot be persisted as a successful empty answer**, and the quota, history,
  credential and selected-chunk paths log their status while keeping their fail-open policy.
- **The stuck-message sweep fails loudly**: it counts rows it could not converge, returns
  FAILURE and carries an `onFailure` marker on its five-minute schedule.

## Open items (ranked by what a customer would notice first)

1. **Content (owner).** 148 open gaps; the recurring ones are how a hibah is valued,
   faraid shares per state and per heir, eligibility for a client with no assets, the
   post-presentation closing script, and Life First surrender values for RM300/RM350 over
   20 years — that last one needs a policy illustration, and inventing a figure is worse
   than an unanswered question.
2. **Build-time font fetch in both apps (code, small, no decision).** `backend/vite.config.js`
   resolves `Instrument Sans` through `laravel-vite-plugin/fonts`' `bunny()` helper and
   `frontend/src/app/layout.tsx` uses `next/font/google` (Outfit). Both download during a
   build; one Forge release has already died this way.
3. **Gatekeeper class (needs one measurement).** Measure the share of non-knowledge turns
   over 7 days on the post-#105 code before deciding on an extra model call per turn.
4. **Item 42 duplicate (content).** "FWD Life First — Faedah Kemalangan…" produces two
   identical `question_variations` chunks.
5. **A verified dump before `migrate --force` (needs a decision, proposed as ADR-100).** The
   Forge deploy script creates the release, builds, runs `migrate --force` and activates —
   with no dump first. The newest verified artifact can be six days old (weekly, Sunday
   03:00), so a bad migration on a live table has no same-day recovery point.
6. **A "published but not indexed" surface for the leader (needs a decision).** Today the
   only trace of a failed chunk job is the daily `queue:assert-clean` count and the
   `knowledge.chunk_failed` marker; a leader cannot see it on the item.
7. **OCR spend still lands in the chat row.** `purpose` is a DB enum without an OCR value,
   so giving it its own line needs a migration plus the validation/label ripple.
8. **An empty instant reply fails the turn, but the marker is not immediate.** The guarded
   rejection bypasses the handler's `try/catch` (the branches `return respondInstantly(...)`,
   a promise), so the row converges through the five-minute sweep instead of at once.
9. **Decisions not yet taken:** R2 tamper resistance (a scoped token without delete, or
   Object Lock) and a fresh-cluster restore (roles, tablespaces, `pg_hba` — outside
   `pg_dump -F c`).
10. **Staging remains a recorded decision, not a gap.** ADR-065 #8 accepted "no staging
    environment"; reversing it is a new ADR, not a cleanup.

## Not proved

- No authenticated chat turn has been run since #105; the guard and the logging are proved by
  tests that run the real route with synthetic I/O, not by a real turn.
- OCR has still never run against a host with Imagick. Every new OCR test injects a fake
  renderer, so the page cap, the per-page failure count and the unavailable-scanner branch are
  proved; the `ImagickPdfPageRenderer` itself is not.
- The frontend release is identified by the served `data-dpl-id`, not by a source hash.
- Backend deploy identity this session is the Forge record plus HTTP probes; no deployed file
  was compared to its merge-SHA blob.
- The ADR-095 baseline predates the reliability releases, so the 46 % answered figure is a
  floor. Re-capture with `chat:report-turns --days=7` after a week on this code.

## Next order

1. The owner's content list above — it is the only thing that changes an agent's day.
2. Font self-hosting (item 2), which needs no decision from anyone.
3. Decide item 5 (pre-deploy dump), then build it; it is the one gap that grows with every
   future release.
4. Re-capture the chat baseline, then decide the gatekeeper class on that number.

## How to update this file

Rewrite the affected blocks; do not append. A normal build changes exactly two files: this
one (the state blocks) and one new entry in [progress-log.md](progress-log.md). An ADR
changes only when a decision changes, a runbook only when a procedure changes, and the
handoff only when a session pauses mid-work. The full rules and the trigger matrix are in
[development-workflow.md](development-workflow.md).
