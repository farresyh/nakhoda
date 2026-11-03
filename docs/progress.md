# Nakhoda — current state

Last updated: **2026-11-03** (PR #109 released; production backup/restore drill executed and verified). This file is **rewritten each session**, not
appended: it answers "where are we, what is true, what is left". The history lives in
[progress-log.md](progress-log.md); decisions live in [adr.md](adr.md); the document
ownership and change rules live in [development-workflow.md](development-workflow.md).

## Where we are

- `origin/main` = `00025433` (PR #109), freshly read after the owner-approved release
  on 2026-11-03 UTC+08. All **five** post-merge CI jobs completed/success. Forge release
  `81900099` finished at that SHA; non-root SSH readback proves all three changed runtime
  files match the merge blobs, with the repeatable-read marker absent before/present after.
- Both frontend production aliases resolve to READY deployment
  `dpl_H72MjPtC29UBAKYpC8mRydWqdPmW` at the same SHA; both served sign-in pages carry that
  deployment id. `/up`, agent sign-in and console login return 200; chat remains 307
  anonymous and 409 at the no-protocol gate with only the indicator cookie. No paid call
  or authenticated feature smoke was made.
- Every app deploys from `main` automatically (Forge for `backend/`, Vercel for
  `frontend/`). The previous session shipped five fixes, one release at a time, then
  #108 removed build-time font downloads; #109 corrects backup source/snapshot ownership:

  | PR | merge SHA | deployment | what changed for a user |
  | --- | --- | --- | --- |
  | #102 | `0eb95ef9` | Forge `81326110` | OCR pages and web-search answers stop costing $0 on the usage report |
  | #103 | `3c8c53b6` | Forge `81331706` | publishing an edit can no longer leave the item with nothing to answer from |
  | #104 | `a50a055c` | Forge `81345688` | a partly-read scanned PDF says so; a broken scanner is no longer reported as a bad file |
  | #105 | `ef961203` | Forge `81349376` | an empty answer is no longer saved as a finished one; four fail-open paths log their status |
  | #106 | `a51e5fc1` | Forge `81356042` | the stuck-message sweep exits non-zero and marks the scheduler when a row cannot be converged |
  | #108 | `9761b1a6` | Forge `81359233` | both builds stop depending on a remote font download; the frontend keeps Outfit locally |
  | #109 | `00025433` | Forge `81900099` | dump and manifest use one resolved source and one repeatable-read snapshot; unsupported/missing state fails closed |

  Rows #102–#108 retain their historical evidence. #109 has fresh deployment-file
  hash readback (3/3), both alias/HTML identities and HTTP probes. Four queue workers
  point into the new current release; the scheduler and shared storage remain present.
  This proves activation/process layout, not completion of every queued job.
- The font-download failure observed on 2026-10-26 was resolved by #108 (merged
  2026-10-28, UTC+08). Both local builds passed in that session; the served frontend
  preloaded the two vendored Outfit files and its latin font returned 200 / 32,292
  bytes. Those runtime observations are historical, not re-run on 2026-11-03. This
  removes the font dependency, not every network dependency in a deployment.

## Slice S1 — released #109; production backup/restore drill executed and verified

- Owner approved local S1, then push/PR and finally production release. This restores
  ADR-099's existing same-source/same-snapshot invariant; no new ADR was needed.
  ADR-100, retention, process locking and the Forge hook remain unaccepted proposals.
- Code checkpoint `9efdb83`, published head `6ed6cc3`, squash merge `00025433` (PR #109).
  Publication and post-merge CI evidence are recorded in the PR; the follow-up here is
  documentation only and must not be mistaken for another unshipped S1 code change.
- `BackupCatalog::configuration()` owns the same explicit, cached PostgreSQL source used
  for snapshot/counts; pg_dump uses its Laravel-resolved settings and TLS options rather
  than reading a second raw configuration. Snapshot is explicitly REPEATABLE READ READ
  ONLY; missing snapshot/ambiguous target fails closed, callers' transactions are not
  nested, and the snapshot closes after dump+counts, before validation/storage.
- Corrected-tree local gates: SQLite Unit/Feature **1242 tests / 4936 assertions**
  (unchanged-code baseline 1219 / 4867), separate PostgreSQL 16.15 suite **5 / 17**,
  focused backup group **56 / 170**, scoped Pint and diff checks passed. Seven deliberate
  mutations fail their named tests; reverted copy passes again. Tests run from sanitized
  copies on isolated `nakhoda_backup_test` in the existing local container. No new
  container/package. The initial baseline copy omitted views/contracts; corrected before
  attributing failures. Full dirty-tree fingerprint `e952855530a5846b83898f7bab55a28422d3e8f89f061e8537b637ff08caa854` identifies the corrected
  functional gates; subsequent docs updates do not change those application/test bytes.
- Review round 1's introduced harness blocker is corrected: runtime identity and successful
  probe creation gate destructive cleanup; caller-owned resources survive failed setup;
  alternate dotenv/cache paths fail before bootstrap. New pure lifecycle tests also pass
  with a synthetic nonempty outer `.env`, as in CI. Default tests use their own synthetic
  checkout root without bypassing the guard. Parent verified child RED/GREEN receipts and
  reran full/focused/Postgres gates. Independent review **round 2 passed**, no security/logic blockers or suggestions.
  Parent verified the exact reviewed diff still matches executed functional gates.
- The dedicated PostgreSQL backup CI job passed both the PR head and merge SHA,
  alongside the four existing jobs. Branch protection now requires **five** contexts,
  including `Backup snapshot consistency (PostgreSQL)` (set 2026-11-03, read back after the
  change); force-push, deletion and review settings were untouched.
- Drill S1 (2026-11-03, 15:35 UTC+08) ran the released path for real: one manual dump,
  restored into scratch database `nakhoda_drill_20261103153220_782f198fbaa54ba2`
  (oid 27830) and verified against its own manifest, then dropped. Result: attempt,
  artifact, restore, file-cleanup and database-cleanup all true, `unknown_creation`
  false, exit 0. Independent readback: `nakhoda_drill_*` count 0, scratch oid absent,
  staging empty, instrument/receipt directories removed. `defaultdb` identity unchanged
  (oid 16472, 46 tables, 576 servable chunks, 107 users).
- Drill limits: same cluster, so roles, tablespaces and `pg_hba` stay a fresh-cluster
  exercise; configured TLS is `prefer` (an encrypted session was observed, not
  `verify-full`); the provider may retain the dropped scratch copy in its own
  recovery history; no restore under concurrent load.
- R2 listing read after the drill: the new manual pair `backups/manual/
  nakhoda-20261103-073539.dump` (6,648,926 bytes) and its `.json` manifest is now the
  newest artifact; its manifest hash matches the receipt and the bytes verified before
  restore. The earlier 2026-11-01 scheduled dump is unchanged and nothing was pruned.
- Evidence: [production release readback](https://github.com/farresyh/nakhoda/pull/109#issuecomment-6586166007),
  [post-merge CI](https://github.com/farresyh/nakhoda/actions/runs/41507273293); local index
  `C:/Users/User/.config/nakhoda/audits/2026-11-03-s1-release/00-release-evidence-index.json`.
  Local build/review receipts remain under `2026-11-03-pre-migration/`.

## Historical production aggregates (2026-10-26; not re-measured by the #109 release)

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
  **Proved on 2026-11-03:** a production-source artifact with a same-snapshot manifest
  was restored into an isolated scratch database and matched that manifest exactly.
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
2. **Closed — build-time font fetch, PR #108.** The backend removed its unused remote
   font integration; the frontend uses vendored Outfit through `next/font/local`.
   Retained here to reconcile the previous handoff, not as pending work.
3. **Gatekeeper class (needs one measurement).** Measure the share of non-knowledge turns
   over 7 days on the post-#105 code before deciding on an extra model call per turn.
4. **Item 42 duplicate (content).** "FWD Life First — Faedah Kemalangan…" produces two
   identical `question_variations` chunks.
5. **A verified dump before `migrate --force` — ADR-100 accepted, slice 1 built, not
   released.** The Forge deploy script creates the release, builds, runs `migrate --force`
   and activates — with no dump first (deploy script re-read 2026-11-03), and the previous
   release keeps serving while the data has already moved. The owner chose fail-closed on
   2026-11-03. On `feat/pre-migration-checkpoint`: `backup:pre-migration` takes a
   process-lifetime lock, writes one verified checkpoint into `backups/pre-migration/` only
   when a migration is pending, and exits non-zero so the deploy stops before the schema
   moves; `BackupArtifactCreator` is the one producer of a verified artifact, so the gate
   does not inherit the weekly command's namespace or retention policy;
   `backup:prune-checkpoints` owns checkpoint retention outside the release path. The
   deploy script itself is unchanged: its two added lines are a separate Forge-side write
   awaiting approval. **Prerequisite closed:** the same-snapshot/resolved-target correction
   shipped in #109 and its deployed bytes are verified — do not rebuild or re-release S1.
   Still open from ADR-100: the abandoned-attempt sweep, a second backup host's
   coordination, and every artifact-pipeline question the four design reviews raised.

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

- The drill proves a same-snapshot dump restores on the *same* cluster. It does not prove
  fresh-cluster recovery, a `verify-full` TLS policy, or that provider-side recovery
  history no longer holds the dropped scratch copy.
- No authenticated chat turn has been run since #105; the guard and the logging are proved by
  tests that run the real route with synthetic I/O, not by a real turn.
- OCR has still never run against a host with Imagick. Every new OCR test injects a fake
  renderer, so the page cap, the per-page failure count and the unavailable-scanner branch are
  proved; the `ImagickPdfPageRenderer` itself is not.
- The frontend release is identified by the served `data-dpl-id`, not by a source hash.
- Backend hash readback covers all three changed runtime files, not every vendor/build
  asset in the release. HTTP probes do not prove authenticated business behavior.
- The ADR-095 baseline predates the reliability releases, so the 46 % answered figure is a
  floor. Re-capture with `chat:report-turns --days=7` after a week on this code.

## Next order

1. **Release ADR-100 slice 1** (`feat/pre-migration-checkpoint`): code, ADR and the
   documentation checkpoint travel as one PR. **Order matters:** merge first, then add
   `$FORGE_PHP artisan backup:pre-migration || exit 1` immediately above `migrate --force` in
   the Forge script — the gate line must not precede the release that defines the command, or
   the merge's own deploy calls a missing command and fails. The gate then applies from the
   next deployment, and that release's log names its checkpoint. The remaining ADR-100 pieces
   (abandoned-attempt sweep, second-host coordination, tamper resistance) stay proposals until
   their own decision.
2. **Backup CI is now a required context** (set 2026-11-03): main requires five checks, and
   `Backup snapshot consistency (PostgreSQL)` is registered on every PR.
3. The documentation checkpoint is carried by the slice-1 PR rather than its own merge —
   merge remains a production deploy action and needs explicit approval.
4. Re-capture the chat baseline with `chat:report-turns --days=7` on the current code, then
   decide the gatekeeper class on that number rather than on the pre-fix figure.
5. Content debt and the recorded decisions (staging per ADR-065, R2 tamper resistance,
   fresh-cluster restore) are unchanged and still need their own decisions.

## How to update this file

Rewrite the affected blocks; do not append. A normal build changes exactly two files: this
one (the state blocks) and one new entry in [progress-log.md](progress-log.md). An ADR
changes only when a decision changes, a runbook only when a procedure changes, and the
handoff only when a session pauses mid-work. The full rules and the trigger matrix are in
[development-workflow.md](development-workflow.md).
