# Nakhoda — handoff replaced on 2026-11-03

The handoff below is preserved verbatim as history. Current state lives in
[../progress.md](../progress.md); the active cursor is
[../SESSION-HANDOFF.md](../SESSION-HANDOFF.md). Links inside the preserved section
retain their original `docs/` base; its dated state is not current verification.

---

## Cursor replaced 2026-11-03 (session close after the restore drill)

Preserved verbatim. Its drill evidence is still current; its "next session" list is not —
see [../progress.md](../progress.md) and the active cursor.

# Nakhoda — session handoff

Updated: **2026-11-03 (UTC+08), session close after the production restore drill**.
Current state: [progress.md](progress.md). The replaced cursor is archived verbatim in
[November archive](archive/session-handoffs-2026-11.md).

## Current cursor — drill done; next session builds the pre-migration checkpoint

### Already complete — do not repeat

- Production drill executed 2026-11-03 15:35 UTC+08 from release `81900099` with
  instrument fingerprint `a2da7184e45c664d9a76a7cbfa809702f07e196e441d8cc122e73d242799d59d`:
  artifact `backups/manual/nakhoda-20261103-073539.dump` (6,648,926 bytes, sha256
  `7f5134e9…`), same-snapshot manifest (46 tables, 319 indexes, `vector 0.8.6`), restored
  into scratch `nakhoda_drill_20261103153220_782f198fbaa54ba2` (oid 27830), verified
  against that manifest, then dropped. Readback: `nakhoda_drill_*` count 0, staging empty,
  instrument and receipt directories removed, `defaultdb` oid 16472 unchanged
  (46 tables, 576 chunks, 107 users).
- Evidence: `C:/Users/User/.config/nakhoda/audits/2026-11-03-restore-drill/`
  (`drill-result-summary.json`, `drill-receipt.jsonl`, `EXECUTION-PLAN.md`,
  `parent-verification/`). Harness: 37 lifecycle tests on Windows and Linux WSL, two
  provider-boot/fatal privacy scenarios, 13 lints, six release-hash pins, negative-checkout
  regression. DBRE, lifecycle and AppSec reviews each closed their findings first.
- Documentation recorded locally as commit `26df7a1` on `docs/record-backup-s1-release`
  (progress.md state blocks rewritten, one progress-log entry, dated ADR-099 Status
  outcome). **Not pushed, no PR, no second deploy.**
- Limits that still stand: same-cluster restore only (roles/tablespaces/`pg_hba`),
  `sslmode=prefer` rather than `verify-full`, provider recovery history not erased, no
  concurrent-load restore, no tamper-resistance claim.

### Owner decision taken this session — lock it before coding

The pre-migration checkpoint is **fail-closed**: if the verified manual checkpoint fails,
the deploy stops instead of continuing to `migrate --force`. Chosen deliberately over
"warn and continue"; the accepted cost is that an R2 outage blocks releases, which is
preferable to a migration with no restore point.

### Next session — in this order

1. Make `Backup snapshot consistency (PostgreSQL)` a required context. Read the current
   branch-protection settings first and change only that; it passes but is not enforced.
2. One PR, ADR-100 slice 1: the deploy runs `backup:database --manual` and halts before
   `migrate --force` when the artifact fails verification. Use the product command — never
   the drill harness, which stays a test instrument outside the repo. Fold `26df7a1`'s
   documentation into this PR so one release carries one evidence set. Prove the gate by
   mutation: remove it and watch the named test fail.
3. Then measure, before deciding new behaviour: `chat:report-turns --days=7` on the current
   code, and choose the gatekeeper class on that number rather than the pre-fix 46 %.
4. After the number: decide the leader-visible "published but not indexed" surface.

### Explicit non-goals for the next session

- The rest of ADR-100 (artifact service, orchestration, retention, process lock), content
  debt, staging (ADR-065), R2 Object Lock, fresh-cluster restore, and the OCR-purpose enum
  migration are unchanged and out of scope.
- No deploy, migration, settings change or R2 deletion without separate approval in that
  session.

# Nakhoda — session handoff

Updated: **2026-10-26 (session 5 close, UTC+08)** — six releases landed (PRs #90-#96), each proved after deploy. This file is now a **cursor only**: the current section is rewritten when a session pauses, and every earlier section lives in [archive/session-handoffs-2026-10.md](archive/session-handoffs-2026-10.md).

> Read `docs/progress.md` for state, this file for what to do next. History is archived, not deleted; when this section is replaced, move it to the archive file rather than stacking another section here.

## Current handoff — five system fixes shipped, and the decisions that are still the owner's

### State

- `main` = `a51e5fc1` (PR #106). Every merge this session is proved by the Forge deployment
  record at the merge SHA plus the post-deploy probes — not by a release label:

  | PR | merge SHA | deployment | what a user noticed |
  | --- | --- | --- | --- |
  | #102 priced model label | `0eb95ef9` | Forge `81326110` | OCR and web-search spend stops reading as $0 |
  | #103 publish keeps chunks | `3c8c53b6` | Forge `81331706` | a failed re-index no longer empties a published item |
  | #104 OCR coverage | `a50a055c` | Forge `81345688` | a partly-read scan says so; a broken scanner stops blaming the file |
  | #105 no empty success | `ef961203` | Forge `81349376` | an empty answer is never saved as a finished one |
  | #106 sweep fails loudly | `a51e5fc1` | Forge `81356042` | the convergence job reports its own failures |

- Probes after every release: `/up` 200, `/signin` 200, `/llm/chat` 307 anonymous and 409 with
  the indicator cookie. **No content-hash readback** was done this session — no SSH window was
  opened, so no deployed file was compared to its merge-SHA blob. Say that plainly rather than
  letting the release id stand in for the files.

### What this session established

1. **A cost label without a rate prices at 0.0.** Two producers wrote `gpt-4o-mini`; the rate
   table had three other labels. The old guard test iterated two of the four labels the app
   writes, which is why this survived review.
2. **Publish deleted the old chunks before the replacement existed.** With no `failed()` on the
   chunk job, an embeddings outage left the item published with zero servable rows. Deletion now
   belongs to the job, after the write.
3. **The OCR fallback reported coverage nowhere.** A 45-page scan read to page 30 arrived as a
   complete transcription; an unavailable scanner arrived as "your file has no text". Rendering
   moved behind `PdfPageRenderer` so the behaviour could be tested at all — Imagick is absent on
   this box.
4. **Three empty-answer paths and four silent fail-open paths in chat.** `respondInstantly()`
   now refuses blank content; quota, history, credential and chunk-refetch branches log their
   status without changing their fail-open policy.
5. **The convergence job reported health during an incident.** It skipped rows, printed
   "Marked 0" and exited 0 with no scheduler marker. Now it exits non-zero and marks the run.

### Next session — the queue is now decisions, not defects

1. **Content (owner), unchanged and still the biggest gap:** 148 open questions; hibah valuation,
   faraid shares per state/heir, eligibility with no assets, the post-presentation closing
   script, and Life First surrender values that need a policy illustration (never invent a
   figure). Drafting blocks come from the `nakhoda-production-resume` skill's
   `references/knowledge-content-authoring.md`.
2. **Font self-hosting (no decision needed).** `backend/vite.config.js` uses
   `laravel-vite-plugin/fonts`' `bunny()` and `frontend/src/app/layout.tsx` uses
   `next/font/google`; both fetch during a build, and one release has already died that way.
3. **Decide the pre-deploy dump (ADR-100 proposal).** The deploy script runs `migrate --force`
   with no dump first; the newest verified artifact can be six days old. Do this before the next
   migration-bearing feature.
4. **Decide, separately:** a leader-visible "published but not indexed" surface (schema), an OCR
   `purpose` value (enum migration), and whether an instant-reply failure should write its marker
   immediately instead of waiting for the sweep.
5. **Re-capture the baseline** with `chat:report-turns --days=7 --bucket=day` after a week on
   this code, then decide the gatekeeper class on that number.

### Do not

- Do not claim a deploy by release id alone, and do not call this session's releases
  content-hash proved.
- Do not raise the OCR page cap without a cost decision; the cap is ADR-090's.
- Do not add a model label anywhere without a `token_models` rate and the label in the guard test.
- Do not delete a superseded version's chunks at publish time again — the job owns that, after
  the write.
- Do not treat ADR-065 #8 (no staging) as a gap to close silently; reversing it is a new ADR.
- Do not retry the 44 historical `failed_jobs` rows.

### Start here next session

1. Read `AGENTS.md`, `docs/progress.md` (state), then this section; `docs/progress-log.md` only
   when you need the reasoning trail, and `docs/adr.md`'s index when you need a decision.
2. Inspect git state and the real remote head before any pull or checkout; never reset or stash
   someone else's work, and never overwrite the ignored env files.
3. Local gates: `vendor/bin/phpunit -c phpunit.xml` in `backend/` (1219 tests today), then
   `npx next typegen && npx tsc --noEmit && npm run lint && npm run build` in `frontend/`.
   PHPUnit's default config is SQLite in-memory, so the Postgres-specific suites only run in CI.
4. A normal build touches two files: `docs/progress.md` (state blocks) and one new entry in
   `docs/progress-log.md`. Do not append a new section to this file unless the session pauses
   mid-work.

---

## Superseded 2026-11-03 — local S1 / pre-publication cursor

# Nakhoda — session handoff

Updated: **2026-11-03 (UTC+08)**. Current state: [progress.md](progress.md).
Replaced historical cursor: [archive/session-handoffs-2026-11.md](archive/session-handoffs-2026-11.md).

## Current cursor — S1 verified; push + PR approved, merge still gated

- Branch `fix/backup-snapshot-target`, base `9761b1a6` (released #108); no publication
  or production change. Prior #108 docs edits are preserved on this branch.
- Owner approved narrow LOCAL S1 under ADR-099, with no patchwork. Snapshot and pg_dump
  now use one catalog-owned explicit PostgreSQL source, resolved URL/endpoint/TLS settings,
  and repeatable-read/read-only snapshot. Early close and fail-closed lifecycle guards
  have regression coverage. ADR-100/retention/locking/Forge policies remain draft.
- Corrected gates: full SQLite 1242/4936, real PostgreSQL 5/17, backup group 56/170,
  scoped Pint/diff; seven mutations fail as intended and revert green. Full source
  fingerprint `e952855530a5846b83898f7bab55a28422d3e8f89f061e8537b637ff08caa854`;  later docs updates only. New dedicated CI job exists locally,
  not run or made required; existing four required names remain unchanged.
- Round 1's introduced test cleanup/alternate-env blocker was reproduced and fixed by
  separate context `deleg_cb3b45e8`; parent verified receipts and final full/PG gates.
  Cleanup now requires owned resources; pure lifecycle tests have their own synthetic
  guard root and also pass with a nonempty outer dotenv. No production code change from
  this review fix. Guard still runs; it is not stubbed or disabled.
- Independent round 2 `deleg_d59c7ad5` passed with no security/logic blockers or
  suggestions. Parent verified reviewed-diff SHA256
  `f419468943c48dff5bffcc21036a1de33c17d9ced88d22d7e4fd9543ccce1248`
  and matching functional gate bytes. No further review loop required.
- Owner subsequently approved **push branch + create PR for CI only**. Do not ask for
  those two actions again, and do not interpret that approval as merge/production or
  changing required checks. This is the pre-publication checkpoint: read the existing
  branch PR and exact-head checks for final publication/CI evidence on resume.
- Next owner gate is merge/release approval after green CI. One in-flight release:
  close S1's approved release before S2/Forge hook work. See `review-round-2.json`,
  `corrected-gates-index.json`, `corrected-mutation-summary.json` in the evidence directory.
- Evidence/proposal/harness outside Git:
  `C:/Users/User/.config/nakhoda/audits/2026-11-03-pre-migration/`.
  The local PostgreSQL test database is `nakhoda_backup_test` inside the existing container;
  no production env/storage copied. The owned empty database was dropped and its absence
  verified; `run-s1.py` recreates it when the PostgreSQL suite is rerun.
- Not proved: real dump/restore/upload, live TLS or production behavior. No production
  artifact failure has been established; the earlier successful restore remains evidence.
- Content separate owner work; staging remains ADR-065's accepted deferral. No retries of
  historical failed jobs, paid calls, production SSH or implicit release permission.

## Handoff replaced 2026-11-03 (session close after production restore drill)

## Current cursor — #109 live; next session is the real backup/restore drill

### Already complete — do not repeat the release

- Production code SHA `000254334d7f789920d2422659c108a5a790dd9b` (merged #109).
  Forge `81900099`: three changed runtime hashes match, repeatable-read marker active;
  four workers point at current and scheduler/shared storage remain present.
- Both frontend aliases resolve to READY production `dpl_H72MjPtC29UBAKYpC8mRydWqdPmW`
  at that SHA and served HTML ids match. Five main CI jobs passed (`41507273293`);
  API/agent/console200, anonymous chat307 and indicator-only/no-protocol409.
  These are the release observations recorded at 03:17 UTC+08, not a future live check.
- No new production dump/restore/R2 or live TLS round trip has been exercised. Existing
  Nov1 dump/manifest has positive matching size, not new integrity/restore proof.

### Owner's chosen next step — not performed in this session

Owner: update records now, then close; **real backup and restore in a new session**.
A production drill means a real backup **from** production restored into a separate,
new, owned scratch database on approved infrastructure. Never overwrite, drop, clean
or recreate the active application database. No production operation is approved for
this records-only close; confirm exact targets and execution/cleanup scope on resume.

1. Read [backup-runbook.md](backup-runbook.md) and the backup/restore verification
   reference in `nakhoda-production-resume`; re-check live release identity and access.
2. Inspect the deployed backup command, manual namespace, snapshot/target resolution,
   available disk/clients and retention/concurrency side effects before any write.
   Preserve existing objects. Stop for approval if that requires a new policy/flag/path.
3. Create the real backup and its same-snapshot manifest through the approved path;
   record exact keys, exit/output, sizes, hash and archive/data-section checks. The newest
   listed object may be a `.dump.json` manifest: select the actual `.dump` and pair it.
4. Retrieve through configured private storage; verify the exact pair before restoring.
   Create a uniquely named guarded scratch DB from `template0`, different from the app DB;
   prove actual target identity and ownership. Never use restore `--create` or `--clean`.
5. Restore fail-fast, compare against **that artifact's manifest**, not live production;
   check per-table rows, indexes, constraints, extensions/vector and sequence positions.
6. Remove only this run's successfully created/owned scratch DB and temporary files,
   with target guards even on failure; verify absence. Keep the original R2 pair intact.
   Record attempt/artifact/restorable separately and what the drill still does not prove.

### Local checkpoint / remaining boundaries

- Branch `docs/record-backup-s1-release`, based on released `00025433`: documentation
  checkpoint only, committed locally; not pushed, no docs PR/merge or second deploy.
  Publishing/merging it is a separate permission, not a reason to rerun S1.
- Backup CI job passed but is not required; no branch settings changed. ADR-100 pipeline,
  hook, retention, lock and automatic-restore policies remain unaccepted; decide S2 after
  the chosen drill, not before it. Content remains owner work; staging stays ADR-065.
- Evidence: [release readback](https://github.com/farresyh/nakhoda/pull/109#issuecomment-6586166007),
  `C:/Users/User/.config/nakhoda/audits/2026-11-03-s1-release/00-release-evidence-index.json`.
  `readonly-runtime-probe.php` there is read-only (no app bootstrap/DB connection/write).
  Build/review/proposal receipts remain in `2026-11-03-pre-migration/`.

---

### Cursor replaced 2026-11-04 (after ADR-101 release)

# Nakhoda — session handoff

Updated: **2026-11-03 (UTC+08), after the first gated deployment and the chat-turn
measurement**.
Current state: [progress.md](progress.md). The replaced cursor is archived verbatim in
[November archive](archive/session-handoffs-2026-11.md).

## Current cursor — gate proven on the skip path; gatekeeper question closed; next real test is a schema release

### Already complete — do not repeat

- Production drill (2026-11-03 15:35 UTC+08) executed and read back; artifact
  `backups/manual/nakhoda-20261103-073539.dump` (6,648,926 bytes) restored into a scratch
  database and matched its own manifest, then dropped. Evidence index:
  `C:/Users/User/.config/nakhoda/audits/2026-11-03-restore-drill/`.
- **Branch protection now requires five contexts**, including
  `Backup snapshot consistency (PostgreSQL)` (set 2026-11-03, read back; before/payload/after
  receipts in `C:/Users/User/.config/nakhoda/audits/2026-11-03-branch-protection/`). Every
  other setting was left as it was. Do not re-run this.
- **ADR-100 slice 1 was built and released** (branch `feat/pre-migration-checkpoint`, merged as
  #110): `BackupArtifactCreator`
  owns artifact creation and returns a receipt; `backup:pre-migration` locks, skips when no
  migration is pending, writes one verified checkpoint into `backups/pre-migration/` inside a
  180 s budget and exits non-zero; `backup:prune-checkpoints` owns retention outside the
  release path; per-attempt staging replaces `basename($key)`. ADR-100 is written as accepted.
- Gates on that tree: backend full suite **1260/1260, 4997 assertions, exit 0**; Feature
  1057/1057; focused backup suites 13/13; scoped Pint clean; six deliberate mutations each
  turned their named test red and the reverted tree is green
  (`C:/Users/User/.config/nakhoda/audits/2026-11-03-premigration-gate/mutation-summary.json`).
- **Released as #110**: squash merge `76bc5870`, Forge deployment `81978746` finished at that
  commit, five of five post-merge CI checks passed on the merge SHA, and `refs/heads/main` was
  read back equal to it.
- **The deploy script is gated**: 16 lines read back, with
  `$FORGE_PHP artisan backup:pre-migration || exit 1` on line 11 and `migrate --force` on line
  12. The API token cannot write that script (`PUT` → 403), so it was a dashboard edit and the
  readback is the proof. The owner's `php artisan list | grep -c backup:pre-migration` returned
  `1`, so the command exists in the live release.
- **The gate has run in production once**: deployment `81992776` (merge `74fd16d7`) printed
  `no pending migrations — no checkpoint needed`, then `Nothing to migrate.`, then activated.
  The skip branch is proved; the branch that creates a checkpoint is not, and neither is the
  branch that stops a deploy.
- **Chat measurement taken** on that release: 21 turns created / 21 terminal / 0 leftover /
  0 failed / no unknown statuses; statuses 15 `answered`, 5 `disambiguation`, 1
  `gatekeeper_match`; answered rate 0.75 (`15/20`); median 23 s, max 43 s over the 15 answered
  turns, and the printed `slow_share=0.38` divides those by all 21 terminal turns — 8 of 15
  answered turns were over 20 s (0.53), recorded as an open item. Gatekeeper decision: **no
  extra model call per turn** — 1 non-knowledge turn of 21 against 5 disambiguation turns.

### Owner decisions locked this session — do not re-litigate without new evidence

- The gate is **fail-closed**: a failed checkpoint stops the deploy before `migrate --force`.
  Accepted cost: an R2 or database outage blocks releases.
- The gate is a **dedicated entry point**, not `backup:database --manual`. Rejected because
  that call writes to a namespace retention never prunes (one full dump per deploy), prunes
  scheduled artifacts as a release side effect, shares a staging basename across namespaces,
  and is invisible to the scheduler's `withoutOverlapping`.

### Next session — in this order

1. **The next release that ships a migration is the first real exercise of the gate's artifact
   branch.** Watch its deployment log for `Checkpoint backups/pre-migration/…` with its sha256,
   and confirm the deploy still activates inside the 180 s budget. That is the only remaining
   production proof for ADR-100 slice 1; do not manufacture a dummy migration to get it.
2. The gatekeeper question is closed: **no extra model call per turn** (1 non-knowledge turn of
   21, against 5 disambiguation turns and a 23 s median). The lever is disambiguation and the
   library, so the next product work is content (148 open gaps) unless the owner redirects.
3. Re-run `chat:report-turns --days=7` once a week carries real volume (`n ≥ 100`) before
   treating 0.75 as a rate rather than a reading of two active days.
4. Fix the latency denominator (open item 11) with a RED test before any latency work: the
   printed share is 0.38 while 0.53 of answered turns were actually slow.

### Explicit non-goals for the next session

- The rest of ADR-100 (abandoned-attempt sweep, second-host coordination, artifact
  orchestration), content debt, staging (ADR-065), R2 Object Lock, fresh-cluster restore and
  the OCR-purpose enum migration are unchanged and out of scope.
- No deploy, migration, settings change or R2 deletion without separate approval in that
  session. A checkpoint is a recovery point at snapshot time, not a zero-loss guarantee.
