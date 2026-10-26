# Nakhoda — current state

Last updated: **2026-10-26** (session 5). This file is **rewritten each session**, not
appended: it answers "where are we, what is true, what is left". The history lives in
[progress-log.md](progress-log.md); decisions live in [adr.md](adr.md); the document
ownership and change rules live in [development-workflow.md](development-workflow.md).

## Where we are

- `main` = `9d73f45` (PR #97). Working tree clean; every app deploys from `main`
  automatically (Forge for `backend/`, Vercel for `frontend/`).
- This week's releases, all proved after deploy: ADR-099 backup integrity (#87/#88), the
  bare-prefix backup move (#90), ADR-093 phase 2 (#91), the completion model pin (#92), a
  failed-job surface (#93), the model rate entry (#94), log retention (#95), and the
  status-vocabulary contract (#96). SHA + deployment pairs are in the newest log entry.
- Backend deploy identity is proved by sha256 against the merge-SHA blob; the frontend's is
  the served `data-dpl-id`. A deploy can fail on a network fetch during the Vite asset
  step (seen once, 2026-10-26) and the recovery is the next merge, because the Forge token
  in `C:/Users/User/.config/nakhoda/.env` has no deploy scope.

## What is true in production (measured 2026-10-26, read-only)

- Knowledge index: **576 servable chunks / 57 versions**; `approved_content` max 600
  characters with 0 over target; 14 `question_variations` and 17 `customer_response_example`
  rows still above 600 (see open items).
- Chat volume: ~7 assistant rows/day over the last 7 days (chat + builder together).
- `unanswered_questions`: **148 open**, 15 of them new in the last 7 days, and only 5 ever
  published as knowledge — content debt is the dominant product gap.
- `failed_jobs`: **44**, all on the `default` queue, nothing since 2026-09-29 (pre-ADR-091
  history, triaged and deliberately not retried). `queue:assert-clean` covers new ones.
- Recordings: 27 completed, 16 ready_for_review, 2 failed (a 2026-08-18 provider 401), 1
  `analyzing` since 2026-09-09 whose token predates ownership — excluded from automatic
  reconciliation by design.
- Backups: 8 scheduled artifacts + 1 manifest under `backups/scheduled/`, 3 operator
  checkpoints under `backups/manual/`, 0 legacy objects. The newest artifact was restored
  and verified against its own manifest (46/46 tables, 319/319 indexes).
- Logs: `llm_usage_logs` 1,844 and `re_ranker_logs` 219, both pruned at 180 days (0 rows due
  today; the first real deletion is months away).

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

## Open items (ranked by what a customer would notice first)

1. **Content (owner).** 148 open gaps; the recurring ones are how a hibah is valued (4
   phrasings), faraid shares per state and per heir, eligibility for a client with no
   assets, the post-presentation closing script, and Life First surrender values for
   RM300/RM350 over 20 years — that last one needs a policy illustration, and inventing a
   figure is worse than an unanswered question.
2. **Deploy hardening (code, small).** The Vite build fetches a remote font; vendor it or
   disable remote resolution so a deploy cannot fail on the network.
3. **Gatekeeper class (needs one measurement).** 7 of 40 classified turns were not knowledge
   questions yet still paid for retrieval and re-ranking. Measure the share over 7 days
   before deciding on an extra model call per turn.
4. **Item 42 duplicate (content).** "FWD Life First — Faedah Kemalangan…" produces two
   identical `question_variations` chunks; a content edit, not a code change.
5. **Chunking of the two non-`approved_content` fields.** Only if a measurement shows a
   fragmentation loss; ADR-096 measured 0.0 points between 600 and 2,000 characters.
6. **Decisions not yet taken:** R2 tamper resistance (a scoped token without delete, or
   Object Lock) and a fresh-cluster restore (roles, tablespaces, `pg_hba` — outside
   `pg_dump -F c`).

## Not proved

- No authenticated chat turn has been run against the post-#91/#94 code; the answer path is
  proved by tests plus provider probes, not by a real turn.
- The frontend release is identified by the served `data-dpl-id`, not by a source hash.
- OCR has never been exercised end to end (no local Imagick), and source-binary backup
  coverage off the droplet is unproven.
- The ADR-095 baseline predates the reliability releases, so the 46 % answered figure is a
  floor. Re-capture with `chat:report-turns --days=7` after a week on this code.

## Next order

1. The owner's content list above — it is the only thing that changes an agent's day.
2. Deploy hardening (item 2), which needs no decision from anyone.
3. Re-capture the chat baseline, then decide the gatekeeper class on that number.

## How to update this file

Rewrite the affected blocks; do not append. A normal build changes exactly two files: this
one (the state blocks) and one new entry in [progress-log.md](progress-log.md). An ADR
changes only when a decision changes, a runbook only when a procedure changes, and the
handoff only when a session pauses mid-work. The full rules and the trigger matrix are in
[development-workflow.md](development-workflow.md).
