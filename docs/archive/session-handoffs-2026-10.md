# Nakhoda — session handoffs (archive, 2026-10)

Superseded handoff sections, moved here verbatim on 2026-10-26 when the handoff became a
cursor file. They are dated history: where an older section contradicts `docs/progress.md`,
the current state file wins. Keep this file append-only.

---

## Previous handoff — the backup write path was fixed and the restore path proved (superseded by the section above)

### State

- `main` = `c2f83c44` — PR #87 is **merged and live**: Forge release **81192131** finished 08:04:39Z at that commit (rollback target `81187506` at `a24a7aa`), nine changed backend files byte-identical to the merge-SHA blobs, all four required checks green on the merge SHA, and the post-deploy probes unchanged (`/up` 200, both auth pages 200, anonymous `GET …/llm/chat` 307, `POST` with the indicator cookie only 409).
- **The new path has run in production once:** `backups/scheduled/nakhoda-20261026-080710.dump`, 6,584,546 bytes, sha256 `88127b53…`, exit 0 in 4.9 s, manifest captured in snapshot `00000012-00007590-1` (46 tables, `vector 0.8.6`, 319 indexes).
- **PR #88 is merged and live:** `main` = `b1b3123d`; Forge release **81198388** finished 09:18:54Z at that commit, the changed file's deployed sha256 equals the merge-SHA blob, all four required checks green, probes unchanged. It fixes the `backup.legacy_orphans` report the first run showed never firing (the predicate tested the name, not the namespace).
- **The manifest-based restore drill has now passed on a verified artifact:** 46/46 tables with zero mismatches, 319/319 indexes, identical constraint and extension counts, `vector(1536)`, 41 sequences ahead of their data, downloaded bytes equal to the manifest sha256, restore exit 0 with no ignored errors. Scratch database and temp file verified gone.
- **Only backup work left:** move the 10 legacy objects out of the bare `backups/` prefix (copy, verify, delete) — the run now reports them as `backup.legacy_orphans`.
- **Merge is not requested and not performed.** It needs its own approved window. Backend-only, no migration, no schema change, so no Vercel pause and no maintenance: Forge becomes current in seconds while Vercel's build takes minutes, and the runbook/ADR commits are docs.
- Production is untouched by this session: no deploy, no migration, no write. The probes created two throwaway databases (`bkexp_*`, `nakhoda_drill_*`) and dropped both; verified absent afterwards, along with 0 `/tmp` leftovers.
- Production facts unchanged: 576 servable chunks / 54 versions, `failed_jobs` 44 (oldest 2026-08-18, 0 from the backup class — a count that proves nothing, see below), R2 `backups/` 10 objects (6 weekly + 4 manual snapshots), Postgres 18.6, DB 29.6 MB.

### What this session established

1. **The defect was real and silent.** `backup:database` reported success from the dump step, deleted the local copy, and never looked at the artifact; retention deleted from a filename list it never verified. Deployed file sha256 = `main` blob, so this is what production runs.
2. **`failed_jobs` is not a surface for scheduled commands** — it is queue-owned. The earlier "0 backup rows in `failed_jobs` means it never failed" is withdrawn; nothing replaced it as evidence, which is why the fix carries its own `backup.failed` marker and a daily freshness assertion.
3. **`pg_restore --list` is not a completeness gate** — measured on a 60 % truncated archive (lists exit 0, data read exits 1).
4. **The first restore ever run succeeded** on `backups/nakhoda-20261025-083032.dump` (sha256 `5113271b…`, matching the release record) into a `template0`-derived scratch database with `--exit-on-error`: 46/46 tables, `vector(1536)`, 0 null embeddings, sequences ahead of data, every delta explained by growth since the dump. Details and the exact numbers are in the newest `docs/progress.md` entry.
5. **Three reviews changed the design materially** (metadata-as-identity, ETag-as-identity, `failed_jobs`-as-surface all rejected), and the ADR records why each was rejected rather than only what was chosen.

### Next session

1. ~~**Move the 10 legacy objects** into `backups/scheduled/` and `backups/manual/`~~ → **Done 2026-10-26** by `backup:relocate-legacy` (PR #90, Forge release `81210197`): 7 weekly + 3 checkpoints moved, `legacy_bare=0` on readback.
2. **Then the previously recorded order:** ADR-093 phase 2 (reject the legacy non-versioned `answered` write), triage the 44 stale `failed_jobs`, and the unscheduled ADR-095 S1/S3/S4 items.

### Do not

- Do not re-open chunk size, the sweep, or the retracted "preparation is unbounded" claim.
- Do not use `failed_jobs` as evidence about a scheduled command.
- Do not restore with `-C` or `--clean`, and never into production; the runbook now carries the guarded recipe.
- Do not claim tamper resistance from this change: the R2 key that writes customer audio can still rewrite a backup.
- Do not treat the same-cluster drill as proof that a fresh cluster can be rebuilt — roles, tablespaces and `pg_hba` are outside a `pg_dump -F c`.

### Instruments preserved

`C:\Users\User\.config\nakhoda\audits\2026-10-26-backup-integrity\` — `brief.md` (the stress-test input), `adr099.md` (ADR text as appended), `preconditions.php` (read-only probe with `--selftest`), `bkexp.sh` (the 60 % truncation experiment), `bkext.sh` (`template0` extension creation), `drill.sh` (the restore drill that ran), `cleanup-check.sh`.

## Previous handoff — two releases live (superseded by the section above)

### State

- `main` = `bb516a7` (squash of PR #85, ADR-098). Backend Forge release **81187103** finished `2026-10-26T06:29:55Z` at that commit; three deployed files proved by sha256 against the merge-SHA blobs. Previous release this session: **81183252** at `49248e6` (ADR-097).
- Working tree clean on `main`. Production index: **576 servable chunks / 54 versions**. All four required checks green on every merged head; branch protection enforces them.
- Nothing is left uncommitted, undeployed or half-verified from this session except where this file says so.
- **SSH is available from this host again:** `tailscale ssh forge@100.127.99.98` (a `login.tailscale.com/a/…` URL needs the owner's browser approval once per session). That is how this session proved deployed files by sha256 against the merge-SHA blobs, so every "no SSH" or "Forge record only" note in the dated sections below is history, not a current limitation.

### What this session established

1. **The disambiguation loop is content, not verdict.** 40 latest `disambiguation` turns classified: **A (library lacks the answer) 29 (72.5%)**, E (not a knowledge question at all) 7, R (content exists, not retrieved) 2, C (verdict wrong on a set that contained the answer) 1, B (unit incomplete) 1, D 0. Corpus proof: the exact phrases needed (`nilai serahan`, `cash_value`, `bahagian isteri`, `faraid isteri`, `tanya suami`, `harga saja`, `tutup insurans`, `soalan susulan`) return **zero** rows across all servable chunks. The re-ranker was factually right in 29 of 40.
2. **The re-ask figure needed re-reading.** Of 31 follow-ups inside 15 minutes, **15 are option picks** (all became `answered`) and 16 are genuine re-asks. The flow converts when the option set matches.
3. **10 content items are live** (ids 57–66, 54 chunks; index 510 → 576). On the same 40 questions (baseline 0/40 answered): 3 now answered at zero cost by the gatekeeper's variation match and **14 of 37** pass the re-ranker — **17/40**. A new item is in the top-5 for 18 questions and 10 of those are the sufficient ones.
4. **ADR-097 (PR #83) fixed a live regression**: the two AI builder modes could not persist their reply since ADR-093 (`creationViolation` allows only `in_progress` + null content; a builder turn has no sources to complete with). Every builder turn saved the leader's message, paid for generation, then 422'd. Now a mode-scoped exemption (one status wide) plus `chat:report-turns` filtered to chat conversations. Verified in production by a real paste: conversation 253 holds agent/assistant/agent/assistant with the two answers `answered` and non-empty, and the report counts 2 chat turns, not 4.
5. **ADR-098 (PR #85) closed the ways a turn's fate could be lost or faked**, after three independent read-only reviews (SRE, architecture, security/scalability) agreed on the root cause: a terminal fact produced by a request allowed to die without recording it, with the sweep as the only durable owner. Fixed: persistence no longer shares the request budget; the stream cannot renew the deadline past sweep eligibility; a disconnect during persistence is not a failure; the failure marker is bounded, ack-verified and no longer delays the error frame; the sweep is cross-tenant explicit, batched, per-row isolated, single-clock (`created_at`) and cannot overlap; every chat error log line now carries `message_id`.
6. **One claim in this session was wrong and is retracted in the record:** "preparation is unbounded, users hang for five minutes" — ADR-092 already shipped that bound with tests, and the 22 production `sync_failed` rows (2026-10-15/19/20) all predate it. Their 311–598 s ages are sweep lag. ADR-098's context says so explicitly.

### Next session — system work first, content later

1. ~~**Backup/restore drill.** Never run; objects exist with sizes but no restore has been validated.~~ → **Done 2026-10-26:** the write path was fixed (ADR-099, PRs #87/#88) and a production artifact was restored and verified against its own manifest. See the current section at the top of this file.
2. **ADR-093 phase 2** — reject the legacy non-versioned `answered` write; the frontend that writes only protocol 1 is live, so the gate condition is met. Small, testable, no migration.
3. **Triage the 44 stale `failed_jobs`** (41 are `TranscribeRecordingAnalysis` MaxAttemptsExceeded, Aug–Sep; retry_after 1920 s > worker timeout 1800 s, so this is not a config misalignment — the jobs genuinely exceeded their attempts). Decide whether the affected recordings are stuck in their lifecycle and whether a failed-job alert belongs in the schedule.
4. **Deferred with a written trigger (ADR-098):** a `failure_stage` column on `messages` — do it when per-turn attribution must outlive log retention (or when ADR-095 S3 lands), not before.
5. **Still open, unscheduled:** ADR-095 S1 (vocabulary artifact + divergence tests), S3 (`chat_turn_metrics` — needs a fresh justification now that the report already answers most of it), S4 (retention + report integrity: `re_ranker_logs` 216 rows, `llm_usage_logs` 1,831 rows, both unpruned), the gatekeeper class (7 of 40 turns are not knowledge questions yet still cost a retrieval + re-ranker), `provider.ts` pinning `deepseek-chat`, the 2,697-character `question_variations` chunk, and the one duplicate chunk-text pair.
6. **Content topics that still fail and need the owner's source documents:** faraid shares per heir and state, the method for valuing hibah, Life First surrender/cash value for RM300 and RM350 over 20 years (needs a policy illustration), the official FWD cancellation procedure, and eligibility rules for a client with no assets.

### Do not

- Do not re-litigate chunk size, or run the 800 rung.
- Do not re-open "the sweep is missing" or "preparation is unbounded" — both are settled and tested; the sweep is the only convergence owner.
- Do not add a lease/heartbeat table, a second sweeper, a client-side abort deadline, or a `sync_failed → answered` recovery edge (all rejected in ADR-098 with reasons).
- Do not count builder conversations in any chat metric.
- Do not backfill `failure_stage` onto historical rows; it is unknowable.

### Instruments preserved

- `C:\Users\User\.config\nakhoda\audits\2026-10-26-disambig-classify\` — classification table (40 turns), the corpus phrase probe, and the 10 knowledge drafts that were published.
- `C:\Users\User\.config\nakhoda\audits\2026-10-26-builder-fix\` — builder bug evidence, replay_step1.php / replay_step2.mjs, `replay_results.json` (full 40-question result), mutation receipt.
- `C:\Users\User\.config\nakhoda\audits\2026-10-26-system-backlog\` — system state probe (sweep/queue/chunk/retention), `sync_failed` diagnosis, and the ADR-098 design brief the three reviewers worked from.

## Previous handoff — builder chat fixed; content measured (superseded by the section above)

### State

- `main` = `015ccc7` (PR #81). Backend release built from it; the additive chunk-identity migration ran as **batch 14**. Production index: **510 chunks / 44 versions** at 600/80.
- Rebuild verified after the fact: `approved_content` 423 chunks (min 204, **max 600**), over-target 0, duplicate identities 0, max 25 per version, unique index present.
- Branch protection requires four checks: `Backend (Laravel)`, `Frontend (Next.js)`, `Recording concurrency (PostgreSQL + Redis)`, `Chat completion replay (PostgreSQL)`.
- Tests: full backend **1,149 / 4,605**, Pint clean, all four checks green on the PR head and the merge commit.

### Evidence pack (everything below is measured, not assumed)

1. **Chunk size does not move the decision.** Two arms, one model, one run, 167 paired questions: `0.6467` sufficient at 2,000 characters, `0.6467` at 600 — **0.0 points**, 12 flips up and 12 down. The 2,000 arm was rebuilt in memory and produced exactly the 223 chunks the old index held.
2. **Similarity barely moves either.** Best cosine `0.5407 → 0.5476` (+0.005 median), and that comparison is generous to the new index: it searched 510 chunks against the old side's five.
3. **The verdict itself is the constraint.** The re-ranker calls a retrieved set *insufficient* **35%** of the time on 167 real questions, whatever the chunking.
4. **Agents pay for it twice.** 34% of turns end in disambiguation, and **79%** of those are followed by a re-ask inside fifteen minutes. 30-day baseline: 131 turns, 60 answered, 45 disambiguation, 22 `sync_failed`.
5. **The flips are structural, not noise.** Single-passage questions gain (`contoh skrip jualan Life First`, tax-relief categories); comparison and section-spanning questions lose (`hibah takaful dengan wasiat, mana lebih penting dulu`, `terangkan lanjut pasal 7 Door Opener` — the 600 window caught the heading, not the explanation under it).

### Next session — step 1 is classification, not code

Read 30–40 real disambiguation turns (question, the five chunks given, the verdict and its reasoning, the options shown, and the follow-up question). Sort each into exactly one bucket; the bucket decides the fix, and nothing is built before the sort is done:

- **A. The library genuinely lacks the answer** → content work on the 157 open gap rows. Not code.
- **B. The answer exists but the retrieved unit was incomplete** (heading without body, comparison split in two) → the boundary rules are the defect, and this is where 600 demonstrably hurt.
- **C. The answer was retrieved and the model still said insufficient** → the prompt's *exclude when unsure* instruction or the judgement itself. The only bucket that justifies touching the re-ranker.
- **D. Genuine ambiguity, several items plausible** → the disambiguation flow is working as designed; improve the options, not the retrieval.

Only after the distribution is known: write one ADR for the single dominant bucket. Two changes at once would repeat the attribution mistake this session avoided.

### Do not

- Do not tune chunk size again, and do not run the 800 rung — it sits between two arms that measured identically.
- Do not edit ADR-023's text. ADR-096 decision 8 supersedes #3/#4's numbers; that is the mechanism.
- Do not treat cosine as the outcome metric; the verdict is the gate.

### Open items, unscheduled

- `question_variations` still carries one **2,697-character** chunk (fields other than `approved_content` were a stated non-goal).
- `frontend/src/lib/ai/provider.ts` pins the literal `deepseek-chat`; upstream now serves that alias as **`deepseek-flash`**. Production works because the alias still resolves — pin an explicit model id before it stops.
- One duplicate chunk-text pair exists (not a duplicate identity; the unique index holds).
- 157 gap rows are an owner-side content action.

### Instruments preserved

The read-only replay tools that produced this evidence are in `tools/analysis/adr096/` with a README: corpus simulation, similarity replay, two-arm re-ranker replay. They read `.env` for keys, write nothing to any table, and self-test before spending a provider call — rerun them rather than rebuild them.


- **State:** `main` = `015ccc7`, `015ccc7`'s rebuild stands (510 chunks / 44 versions at 600/80), migration batch 14 ran, unique chunk index in place.
- **Settled:** two arms, one model, 167 paired questions — `rate_2000 0.6467` vs `rate_600 0.6467`, delta **0.0**, 12 up / 12 down. Similarity replay: +0.005 across an eight-times larger search space. Both instruments say granularity is not the bottleneck.
- **Why 600 stays:** it is neutral on the sufficient verdict and cuts the answer-model context from ~10,000 to ~3,000 characters per turn. That is an efficiency claim, not a quality claim.
- **Next defect:** the re-ranker judges insufficient 35% of the time regardless of chunking, and 34% of turns end in disambiguation with 79% re-asked within fifteen minutes. Start from the prompt's exclude-when-unsure instruction, the absence of a "the library does not cover this" path, and the disambiguation options themselves.
- **Do not** run the 800 rung: it sits between two arms that measured identically.
- **Small follow-ups, unscheduled:** `question_variations` carries a 2,697-character chunk; `provider.ts` pins `deepseek-chat`, which upstream now serves as `deepseek-flash`.

## Previous handoff — 600/80 is live; the decisive measurement is the re-ranker verdict

- **State:** `main` = `015ccc7` (PR #81), migration batch 14 ran, production index = 510 chunks / 44 versions at 600/80, rebuilt with `applied=44 skipped=0`.
- **Measured:** paired similarity replay over 165 logged questions — `0.5407 → 0.5476`, median delta **+0.0051**, improved 93 / declined 44; top-5 collapse in 4.8% of questions.
- **Interpretation:** a flat cosine across an eight-times larger search space means chunk size is not the constraint. Comparison questions (`beza dua benda`, `apa beza wasiat dan hibbah`) lost 0.07–0.15 and were previously sufficient, because a comparison needs both halves in one unit.
- **Next, decisive:** replay the same 165 questions through the real re-ranker and compare the sufficient-rate to the recorded flags. Pre-registered rule: ≥15 points up → keep 600; flat or down → revert to 800 and re-measure once; still flat → stop touching granularity, fix the disambiguation→re-ask loop.
- **Do not:** tune chunk size again without that number, and do not treat cosine as the outcome metric.

## Previous handoff — ADR-096 built locally; publish, then rebuild with approval

- **State:** `main` = `e4c46820201a3b53dadccd24484841b3ffdd9609`, backend Forge release **81143953**, Vercel `dpl_4khxpV3HTsnNhi9ZEPoJmQMTwXZM`. Working branch `feat/knowledge-rechunk-600` (based on the `docs/pr80-released` checkpoint), not pushed.
- **What changed:** knowledge chunk target 2,000 → **600 characters with 80 overlap**, one owner (public constants), one atomic write path used by both the publish job and the new `knowledge:rechunk` command, a unique `(version, field, index)` index, a policy-representability guard, a tail-window replacement rule, and `$timeout = 120` on the chunk job.
- **Why:** production evidence — 74% of `approved_content` chunks were 1,500–2,000-char blobs (39/44 versions over the cap), retrieval similarity capped at ~0.54 for both answered and disambiguation turns, 34% of turns ended in disambiguation and 79% of those were followed by a re-ask within 15 minutes.
- **Gates:** 21 focused tests / 63 assertions, full backend **1,149 / 4,605**, Pint clean. Simulation: 221 chunks at 2,000 (matches the 223 live) versus **505 at 600**, ~74k embedding tokens.
- **Next:** publish the branch as a PR; then, with explicit spend approval, run `php artisan knowledge:rechunk` (dry-run first) in a low-traffic window, confirm `chunks_after` ≈ 480–530, and run the paired replay to decide the rung.
- **Boundaries:** the rebuild is a paid provider operation and a data change; merging needs its own window, and the migration is additive but still runs on deploy.

## Previous handoff — S0 released; capture the baseline, then S1

- **State:** `main` = `e4c46820201a3b53dadccd24484841b3ffdd9609` (squash of PR #80, exact-head guard on `5537725`). Backend Forge release **81143953** finished 12:03:39Z at that commit; rollback target **81139807** (`c03d014`). Vercel production `dpl_4khxpV3HTsnNhi9ZEPoJmQMTwXZM` (frontend source unchanged).
- **Gates:** four required checks green on the merge SHA, enforced by branch protection. Post-deploy: `/up` 200, both auth pages 200, `POST /llm/chat` 409 with only the indicator cookie, anonymous GET 307.
- **Baseline captured (2026-10-25):** 131 turns/30 days (4.4/day); answered 60 (46% of the 129 retrieval cohort), disambiguation 45 (34% of all turns), sync_failed 22 (17%), leftover 0. Failures are concentrated: 0 in the first three weeks, then 9/14 (week of 2026-10-12) and 13/49 (week of 2026-10-19). `slow_share` is entirely failure-driven (no answered turn over 20 s). The window predates ADR-092, so treat it as a floor and re-capture after about a week on the new code.
- **Recommended next:** a bounded read-only investigation of the 22 `sync_failed` and 45 `disambiguation` turns using `re_ranker_logs` + `messages` (there is a live problem, not only a future-visibility gap), then S1 — one checked-in vocabulary artifact asserted by a PHPUnit and a Vitest, landed before any emit exists so today's drift is not frozen into the contract. Then S2 (timing-boundary refactor in `completion.ts`/`streaming.ts`, plus the stale `reliability.ts` comment claiming the stuck sweep is "not built yet"), then S3 (`chat_turn_metrics` + `internal`-guarded endpoint + three emit funnels) only if the baseline justifies a per-turn table, then S4 (config-driven chunked prune + report integrity check).
- **Not proved:** no production run of the report yet, no content-hash readback of deployed files (no SSH), no dashboard/alerting by design.
- **Boundaries:** merge/release, migrations, paid provider calls and infrastructure changes each need explicit scope. `re_ranker_logs` retention remains a separate decision.

## Previous handoff — serving invariant shipped; observability is next

- **State:** `main` = `c03d014013f786089a650ccca33dea606dff7e2e` (squash of PR #79, exact-head guard on `7512f3b`). Backend Forge release **81139807** finished 10:28:28Z at that commit; rollback target **81135495** (`b118f64`), retention 4. Vercel production `dpl_FpELUV9P4AEuv4UcszPYdtsjFkNW` (frontend source unchanged — a rebuild of identical code).
- **Gates:** all four required checks green on the merge SHA, enforced by branch protection rather than by memory. Post-deploy at 10:32Z: `/up` 200, both signin/login pages 200, `POST /llm/chat` 409 with only the indicator cookie and no protocol header, anonymous GET 307. Pre-merge probes at 10:27Z gave the same pair.
- **Users:** an answer can no longer cite content a leader withdrew and then fail to save; retrieval stops serving archived/unpublished/soft-deleted content (gatekeeper included); the chunking job refuses to recreate servable rows after the item stopped being published/current.
- **Not proved:** no authenticated chat turn in production, no **content-hash** readback of deployed files (no SSH this session: Tailscale not running, no key or `known_hosts` entry), no restore drill, retrieval never exercised on real PostgreSQL. If content-hash proof matters for a later release, re-establish the SSH path first; the Forge deployment record only proves the commit, not the files.
- **Next work order:** (1) chat outcome metrics/SLO — `frontend/src/lib/chat/diagnostics.ts` already holds the allowlisted stage vocabulary, only counts/aggregation are missing; (2) ADR-093 phase 2 (reject legacy non-versioned `answered`) once a frontend build that writes only protocol 1 is live; (3) backup/restore drill and OCR.
- **Docs state:** this release record sits on local branch `docs/pr79-released` (based on `c03d014`), unpublished — carry it into the next task's PR rather than pushing a docs-only PR.
- **Boundaries:** merge/release, migrations, paid provider calls, legacy replay, restore and infrastructure changes each need explicit scope.

## Previous handoff — PR #79 published; merge next, then observability

- **State:** `main` = `b118f64` (backend release `81135495`, Vercel production `dpl_GxFH9tnvrpShBFdAwkTqTmNZ3wX3`) — unchanged, nothing deployed or migrated this session. Branch `fix/retrieval-visibility-invariant` head `7f6efed…`, published as [PR #79](https://github.com/farresyh/nakhoda/pull/79), non-draft, base `main`, auto-merge off; it carries the local `docs/adr094-released` checkpoint plus this session's progress/handoff.
- **What it changes for users:** the assistant can no longer answer from content a leader withdrew and then fail to save that answer. Before, archived/unpublished leftovers from a publish→unpublish race were still served, the citation was then rejected at completion, and the turn surfaced as "Could not confirm the saved reply." with nothing persisted; the gatekeeper could also return a canned customer response from a soft-deleted item without any embedding call. After this change retrieval and citation visibility agree, and the chunk job refuses to recreate servable rows.
- **Gates on this tree:** RED first (4 retrieval + 3 job-skip tests), then `RetrievalTest` 15/15 (42 assertions), `ChunkKnowledgeVersionJobTest` 5/5 (6 assertions), full backend Unit,Feature **1,125 / 4,525**, Pint clean. No migration, no schema change, frontend untouched. **PR CI on the exact head is the outstanding gate — read it, do not assume it.**
- **Branch protection is live** (applied and read back this session): four required checks including `chat-integration`, force-push/deletion off, `enforce_admins` false so the owner keeps a deliberate admin bypass, no required reviews. Merging PR #79 therefore requires green checks on its final head.
- **Next work order:** (1) CI on the final PR head, then an explicitly approved merge window — backend-only, Forge becomes current in seconds, no Vercel pause, no maintenance, no migration; (2) chat outcome metrics/SLO — `frontend/src/lib/chat/diagnostics.ts` already holds the allowlisted stage vocabulary, only counts/aggregation are missing; (3) ADR-093 phase 2 (reject legacy non-versioned `answered`) once a frontend build that writes only protocol 1 is live; (4) backup/restore drill and OCR.
- **Boundaries:** merge/release, migrations, paid provider calls, legacy replay, restore and infrastructure changes each need explicit scope. This session touched no production data, provider, deployment or migration.

## Previous handoff — chat stack complete; next is observability, not another fix

- **State:** `main` = `b118f64`, backend release `81135495` (rollback `81134307`), Vercel production `dpl_GxFH9tnvrpShBFdAwkTqTmNZ3wX3`. Pre-migration checkpoint `backups/nakhoda-20261025-083032.dump` (sha256 `5113271b…`). Migration 96 applied and the `published_at` backfill matched the inventory exactly (44 published + 2 archived stamped, 0/7 drafts).
- **Chat's write path is now consistent:** ADR-092 (truthful streaming, atomic completion) → ADR-093 (one writer, state machine) → ADR-094 (source visibility mirrors retrieval). All three are released, and the PostgreSQL replay suite guards the storage contract on every PR.
- **Next work order:** (1) chat outcome metrics/SLO — allowlisted stage-level codes and counts, no customer text, so a future degradation is visible without reading transcripts; (2) `RetrievalController`'s join has no `deleted_at` filter, so a soft-deleted published item may still be retrievable — its own scoped decision; (3) ADR-093 phase 2 (reject legacy non-versioned `answered`) once frontend adoption is confirmed; (4) backup/restore drill and OCR.
- **Not proved for ADR-094:** no authenticated chat turn exercised the accept path after release, and no restore drill was run. Treat the release as deployed, schema-verified and gated — not as behaviour-verified end to end.
- **Boundaries:** merge/release, migrations, paid provider calls, legacy replay, restore and infrastructure changes each need explicit scope. Docs checkpoints stay local (`docs/adr094-released`) until a PR carries them.

## Previous handoff — lock the source-visibility decision, then implement it

- **State:** `main` = `03e3775`, backend release `81134307` (rollback `81133507`), Vercel production `dpl_E7zmEsP5XBAKSuMZprgofxrt2UNm`. The new `chat-integration` CI job runs on every PR and push, but branch protection does not yet require it.
- **Next decision (not yet locked):** `MessageWriter::assertVisibleSources` accepts any version owned by the org or by a sharing-group sibling, while retrieval exposes a sibling's content only when the knowledge item is `published`. Proposed rule: source visibility mirrors retrieval visibility — own org any version (an archived-in-flight version must still be citable), sibling org only when the item is published. Error message stays the single indistinguishable one, so the check cannot become an existence oracle.
- **After that:** chat outcome metrics/SLO (stage-level allowlisted codes, no customer text), then ADR-093 phase 2 (reject legacy non-versioned `answered`), then backup/restore and OCR.
- **Boundaries:** merge/release, paid provider calls, legacy replay, restore and infrastructure changes each need explicit scope. Docs checkpoints stay local (`docs/chat-integration-merged`) until a PR carries them.

## Previous handoff — chat stack released; pick up the hygiene pillars

- **State:** `main` = `2e4b52a`, backend release `81133507` (rollback target `81132863`), Vercel production `dpl_2V5XySSCB5XS8xGX5LqfCR5EVFLK`. Both releases are verified as deployed, healthy, gated and schema-identical; neither was verified by an authenticated conversational turn (no paid provider call was made).
- **Identity discipline that worked:** prove a deploy by content hash, not by release id or commit label — every touched file's deployed sha256 was compared with the git blob at the merge SHA (see progress for the exact hashes).
- **Ordering discipline that worked:** no Vercel pause and no maintenance for either release. Forge becomes current in seconds; Vercel takes minutes. A pause would only add a site-wide 503. Use it only when a migration or an incompatible write contract actually needs traffic stopped.
- **Probe detail worth keeping:** the `/llm/chat` protocol gate cannot be observed anonymously — `frontend/src/proxy.ts` redirects any non-public path without the `nakhoda_authed` indicator cookie. Send only that cookie and no `X-Chat-Protocol` header to see the real 409 without touching auth or providers.
- **Next order:** (1) PostgreSQL-backed completion/replay integration job for chat, reusing the `recording-integration` pattern (real PostgreSQL + Redis + competing processes, fail-closed test-database guards); (2) allowlisted chat outcome metrics/SLO (stage-level codes, no customer text); (3) the ADR-093 follow-ups, starting with the sharing-group source-visibility edge because it is a privacy edge; (4) ADR-093 phase 2 (reject legacy non-versioned `answered`) once frontend adoption is confirmed; (5) only then backup/restore and OCR.
- **Boundaries:** merge/release, paid AI calls, legacy job replay, restores and infrastructure changes each still need explicit scope. The docs checkpoint for these releases is local on `docs/adr093-release` (the #75-only checkpoint on `docs/pr75-chat-release` is superseded by it) — not pushed.

## Previous handoff — implement ADR-092, integrate and verify before closing

- Owner's `setuju` approves the preceding local correction plan, not push/PR/merge/deploy or paid smoke. Branch `fix/chat-reliability` started at `005760f`; the finished implementation is a local-only checkpoint commit with a clean tree. ADR-092 was appended before product code. Preserve all older branches/checkpoints and ignored env files.
- Builder batch `deleg_6993f554` completed and parent inspected the integrated code/evidence. Independent review `deleg_1573431c` returned **failed**: request cancellation/deadline starts too late to stop preparation re-ranking; versioned answer whitespace is trimmed before its exact acknowledgement; PDO float round-trip breaks identical source-score replay. Backend failure receipts and vendor middleware/binding source were read back. No security findings were reported, but all three correctness findings block closure.
- Correction pass one is integrated. Backend (`deleg_369f0cfd` task 0) delivered strict RED→GREEN for three defects: exact version-1 content preservation via a scoped `trimStrings` skip, PDO-precision-stable source-score normalization for identical replay, and blank/Unicode-blank rejection; evidence in `backend-fix/` (`fix-01`…`fix-08`, `final-proof.json`). Its frontend sibling died on a provider usage limit after `frontend-fix/01`–`09`; parent completed the cycle: selected-chunk body shares the budget, web-search sanitize/OpenAI stages carry the same signal, aborts propagate instead of becoming `insufficient`, and a closure narrowing error was fixed (receipts `frontend-fix/10`–`13`).
- Second independent review `deleg_569e8116` **passed** frontend and backend with no security/logic findings; it reproduced the gates plus its own adversarial probes. Its non-blocking suggestions stay open as follow-ups, notably: make `failurePolicy` explicit instead of derived from a passed signal; skip the failure marker after an acknowledged complete; avoid retrying permanent 4xx acknowledgements; require the request budget on the production path; extract one shared predicate for the TrimStrings skip and the controller's versioned branch so they cannot drift; add PostgreSQL-backed completion/replay coverage. Evidence: `review2-frontend/`, `review2-backend/`.
- **Pre-existing (not introduced, not fixed here):** the legacy unversioned message update can downgrade `answered` or store answered-with-null-content; `POST /api/messages/{id}/sources` and legacy `exists:knowledge_versions,id` accept a foreign-tenant version id with no visibility check; `store()` accepts an answered assistant message with zero sources. These need a separate scoped decision; do not fold them into this change or report them as fixed.
- Contract hygiene landed after review: explicit billing policy, required request budget, one shared `ChatCompletionRequest` predicate for the trim skip and controller branch, transient-only persistence retry, and no failure marker after an acknowledged complete. Backend Unit,Feature **1,069 / 4,089**; frontend chat **74**, recording **27**, typegen/TypeScript/zero-warning lint/build green; receipts `frontend-fix/14`–`18`, `backend/hygiene-*`, `final/gates.json`.
- Published as [PR #75](https://github.com/farresyh/nakhoda/pull/75); CI green on `130913f` (run 40163941189). **Do not merge without a separately approved release window** — `main` auto-deploys Forge and Vercel, so activation is backend-first (capability `chat_completion_version: 1`), then frontend.
- **ADR-093 is implemented on `fix/message-writer` and published as draft [PR #76](https://github.com/farresyh/nakhoda/pull/76) (base `main`).** Owner approved three of four behaviour changes; rejecting legacy non-versioned `answered` stays deferred to phase 2, after the new frontend is live. Review round 1 failed on one low-severity ack-shape defect plus two actionable suggestions; all were fixed in `0467f19` with RED→GREEN (`MessageWriterCompatibilityTest`). Round 2 then confirmed the ack shape and flagged the idempotency rule itself; fixed in `8af420a` and completed in `0aab0d6`, with the verdict recorded at `b41f900` (no longer "in flight"). Parent-verified before the rebase: backend Unit,Feature **1,112 tests / 4,492 assertions**, focused 67/67, Pint clean on touched files, CI green on `0aab0d6`. PR #75 has since merged, so this branch was rebased onto `439ffb5` and its gates re-run: backend **1,112 / 4,492**, frontend chat **74**, recordings **28**, typegen, `tsc`, zero-warning lint, sanitized build, Pint clean — see progress for the receipt paths.
- ADR-093 review round 1 also left five recorded follow-ups (details in progress): sweep adapter duplicates the transition edge instead of consulting the table; sharing-group source visibility is looser than ADR-030's published-only sharing (pre-existing, within-group existence oracle); null-status assistant rows are neither completable nor swept; `history()` limits before filtering blank rows; and legacy `answered` with zero sources still reaches memory until phase 2. Fixing (b) is the highest-value follow-up because it is the only one with a correctness/privacy edge.
- **Next-session order (updated after the #75 release):** (1) read this handoff and `docs/chat-release-plan.md`; (2) land PR #76 in its own window, backend-first, using the same ordering/probe lessons the #75 release produced; (3) the two hygiene pillars — PostgreSQL-backed completion/replay integration job (reuse the `recording-integration` pattern) and allowlisted outcome metrics/SLO for chat; (4) only afterwards revisit backup/restore and OCR. PR #75 is live at `439ffb5`; the ADR-092 release record and receipts are in progress and in `chat-release-plan.md`.
- Review repros for the first round: `backend/independent-review-{whitespace,float-replay}-final-1025.{json,txt}`. Decision detail now appended to ADR-092 as implementation clarifications. No live PostgreSQL competing-process, full browser or provider proof; publication/release still unauthorized.
- Safe build evidence: `C:\Users\User\.config\nakhoda\audits\2026-10-25-chat-fix\`. Backend must acknowledge protocol1 before new frontend provider work; final callback atomically saves sources+answer and exact-retry is idempotent. Use existing sync_failed only as durable non-answer/recovery marker, with generation/persistence distinctions in safe live terminal codes/logs; no schema migration.
- Backend-first compatible activation is a later approved release gate. Do not restart services, run live AI, replay jobs, mutate production, or bundle backup/OCR. Do not claim finished merely from the initial passing slices.

## Previous handoff — chat diagnosis complete; agree the bounded correction before code

- Read [chat-triage-2026-10-25.md](../chat-triage-2026-10-25.md) and the latest progress entry. All 16 retained historical backend HTTP-429 blocks include OpenAI embedding/retrieval frames; the subtype and association with Vercel's historical 18 chat / 11 follow-up log entries remain unproved. Do not infer a DeepSeek outage, need to top up billing, or recovery from empty recent aggregates.
- Two local defects are proven with actual route/completion/re-ranker/client and installed SDK: unsafe indices yield 502 or empty approved grounding, and structured error/partial-EOF streams become successful browser results saved `answered`, including empty content. Synthetic proof is not historical incident attribution. Intentional silent follow-up failure remains ADR-081 behavior, not automatically a main-answer outage.
- Exact no-network probes/receipts: `C:\Users\User\.config\nakhoda\audits\2026-10-25-chat-triage\`. All three commands passed again during the morning resume: 3 embedding-service cases, 7 client tests and 9 pipeline characterization cases (`resume-20261025T023653Z/verification.json`); passing assertions document current defects, not a fix. Review hypotheses were checked against source and actual execution. No app services, real sessions/providers, full suite/build/CI, production DB query or mutation in this diagnosis.
- Branch `investigate/chat-error-triage` is based on preserved `d63fd29` release-docs checkpoint. Its changes are this report plus progress/handoff only; inspect Git for its exact checkpoint commit/dirty state. Application/config/lock/CI/ADR/PRD trees must remain unchanged. Both the investigation and earlier release-docs checkpoint are local only; no additional push/PR/merge or deployment.
- Next owner decision: bounded local chat correction under existing grounding/reliability decisions, with explicit conservative invalid-verdict handling and truthful completion criteria. If the public streaming protocol or processing guarantee changes, lock the needed design decision before implementation. Safe stage-level error metadata must exclude customer text, raw provider responses and secrets. No speculative provider switch or new spend/retry budget.
- Publication/PR/CI and production release need separate permission. Document/backup recovery, OCR, legacy replay, restore and billed smoke remain outside this scope. The owner's morning resume continues closing this diagnosis, not blanket approval of the next fix.

## Previous release handoff — PR #74 released; preserve verified runtime and scope the next diagnosis

- Owner approved controlled production rollout and the exact-head merge. [PR #74](https://github.com/farresyh/nakhoda/pull/74) is merged, main/production SHA `84a19511a5b4b3af72c63a3706c3ad071a21c1c4`; [main CI run 40111296440](https://github.com/farresyh/nakhoda/actions/runs/40111296440) passed backend, frontend and recording-concurrency jobs. Do not repeat the obsolete unmerged/Forge rollout blocker below.
- Actual backend release `81107397`, ownership migration and all five columns are active. Dedicated Forge custom process `1177010` has one forge-user recordings worker, timeout 1800/tries 1/sleep 1, shutdown grace 1860 and cached reservation 1920. Default workers/config remain separate. Their cwd and the new worker cwd match the current release. Scheduler registration and an actual post-maintenance reconciler DONE marker were read back.
- Vercel production `dpl_J5nVv66hqf9AfprPEmPwUv1aLygZ` is READY at the same merge SHA; both custom aliases were verified. Intentional pause blocked the first auto-deployment; owner submitted the exact-SHA Production redeploy after unpause/backend readiness. Do not label it a build failure or silently repeat that blocked deployment. Maintenance is removed; health/login pages give 200 and unauthenticated recordings give 401.
- Pre-migration snapshot `backups/nakhoda-20261024-162204.dump` was uploaded and exact-key HEAD size/SHA metadata verified; 4,178,425 bytes with readable archive TOC, no prior-backup pruning or restore. Runtime observations remain 46 recordings/44 old failed jobs/1 unchanged tokenless analyzing; queues empty and zero tokenized active attempts at final check. No legacy replay/reset, customer audio, paid AI request or authenticated feature smoke.
- Current receipts and reviewed operation scripts: `C:\Users\User\.config\nakhoda\audits\2026-10-25-pr74-release\`. Read `release-plan.txt`, backup/merge/deployment/worker/scheduler/main-CI/HTTP evidence and final summary rather than interpreting old historical counts as fresh. The preflight audit remains a separate point-in-time record.
- Local main was cleanly fast-forwarded to `84a1951`. New local docs branch `docs/pr74-production-release` holds progress/handoff/runbook corrections only; inspect Git for its exact checkpoint commit/dirty state. No extra publication/merge is approved or performed solely to update release prose. Preserve the previous task/docs branches and ignored env files.
- Next priority: bounded read-only chat incident diagnosis under the approved workflow, using recent redacted aggregate/error metadata before choosing a remedy. Document/backup recovery and OCR follow separately. An end-to-end synthetic recording smoke needs explicit provider/storage/spend scope; no new blanket implementation, replay, restore or paid test permission is implied.
- SSH as forge worked again for rollout after an earlier timeout; root cause of the earlier timeout is unconfirmed. Do not claim permanent SSH failure or reuse an old unknown target. Browser automation encountered multiple Chrome windows and a focus-approval timeout; owner completed the Vercel redeploy manually. Prefer exact native window identity and respect tool approval refusals; no cookie copying or privilege escalation.

## Previous publication handoff — PR #74 published; exact-head CI and separate release approval

- Branch `fix/recording-lifecycle-reliability`; [PR #74](https://github.com/farresyh/nakhoda/pull/74) is verified open/unmerged, base `main`, auto-merge disabled. Code commit `23065732856c50a8c5c4f41759b924b367ef1b6e` was pushed/read back; original `be78508` docs checkpoint preserved. This follow-up is docs-only; do not change application code merely to align commit labels. No merge/auto-merge/deploy/restart/migration/paid replay authorization.
- Implementation is integrated across backend/frontend/media. Parent full backend after PostgreSQL correction: **1,041 tests / 3,807 assertions**, receipt `backend/34-full-backend-post-pg-null-order`. Frontend remains unchanged and independently reviewed: **27 tests** plus typegen/TypeScript/zero-warning lint/build passed. Its npm test command passed again this morning.
- Parent current-source integration after correction: **8 tests / 327 assertions**, Linux PHP 8.4.27/real isolated PostgreSQL/Redis/competing PHP processes/actual PCNTL timeout and mixed-overdue/null slow-failure cleanup regression. All **410** archived runtime/config/test/manifest files match current backend; only the integration README changed later (documentation only). Synthetic-only provider/local R2; compressed expiry is not a production-duration soak. Disposable containers/network removed; existing developer database untouched.
- Final backend re-review `deleg_0c140cba` passed with empty security/logic/suggestion lists. Earlier PostgreSQL NULL-last starvation was fixed by third-context `deleg_5c03abcd` with strict real-PG RED/GREEN and only lifecycle ordering/new integration test edits. Parent checked actual code/RED output/source parity and reran full affected gates. Frontend review also passed. Local acceptance is complete; do not restart the review/fix loop without new evidence.
- CI includes the bounded integration job and frontend recording tests; YAML/step ordering and exact npm command passed locally. Initial [CI run 40054929901](https://github.com/farresyh/nakhoda/actions/runs/40054929901) was in progress at code SHA `2306573`. Read [PR #74 checks](https://github.com/farresyh/nakhoda/pull/74/checks) for the actual latest head after this docs-only commit; do not claim its CI passed from an older run. Preview status is separate; no preview feature smoke or forced deployment.
- Current evidence: `C:\Users\User\.config\nakhoda\audits\2026-10-23-recording-build\completion-evidence-final.json`, `backend-review-final.json`, `static-verification.json`, `integration-final/parent-final-null-order.{json,xml,txt}`, `cleanup-null-order/` and per-app receipts. Earlier `completion-evidence.json` is a superseded pre-ordering-fix checkpoint. See current progress and recording runbook for activation prerequisites. No production action, provider/model change, paid request or legacy replay.
- Next: verify the exact latest remote/PR head and actual CI/check conclusions, saving final readback under `C:\Users\User\.config\nakhoda\audits\2026-10-24-recording-pr\` and in the PR. Avoid an endless docs/CI commit loop: this handoff intentionally links live checks instead of predicting a final-head result. Merge, coordinated migration/worker/old-worker-drain/scheduler activation, Vercel allowance and authenticated/billed production smoke require separate approval. Do not resume obsolete Forge-blocker diagnosis below; chat root cause/storage/OCR remain later work.

## Previous handoff — early ADR-091 local build checkpoint

- Branch `fix/recording-lifecycle-reliability`, based on preserved docs checkpoint `be78508`; deliberate local code/schema/tests/docs changes are not committed/pushed/released. Do not reset or switch away from them. `docs/post-merge-73-handoff` and its unpublished checkpoint remain preserved.
- The prior backend blocker was already closed in the October 23 approved recovery: Forge release `80945786`, SHA `2311007`, matches the earlier verified frontend/main. Read `C:\Users\User\.config\nakhoda\audits\2026-10-23-forge-readonly/recovery-summary.json`; do not re-open that old diagnosis merely because historical docs say incomplete.
- Owner approved local Recording Reliability implementation with maintainable/reliable/scalable design, not a timeout-only patch. ADR-091 is appended before code. Backend lifecycle and focused regressions are implemented; fresh focused **28 tests / 115 assertions** passed on PHP 8.4.25/SQLite in memory with fake providers/storage. Frontend/media/concurrency integration, full gates and independent final review are still pending parent verification at this checkpoint.
- Dedicated `recordings` queue/worker, ownership migration and frontend contract need a coordinated approved release. Read `recording-reliability-runbook.md`; no production configuration/worker change has occurred. Legacy tokenless stuck work is excluded from automatic reconciliation/replay. No paid integration or real customer-content test is authorized.
- Local Docker Desktop was started for isolated verification; the pre-existing development Postgres container started with it. Do not migrate/alter that persistent database for concurrency tests; use the isolated `nakhoda-recording-audit` environment and fail-closed test database guards. Local app servers were not started.
- Next: integrate/verify delegated frontend/media work, execute full affected gates and isolated PostgreSQL/Redis concurrency tests, resolve independent review findings, then replace this in-progress checkpoint with actual results. No commit/push/PR/merge, production deploy/restart/migration or legacy replay is authorized by this local-build scope. Evidence: `C:\Users\User\.config\nakhoda\audits\2026-10-23-recording-build\`.

## Previous handoff — PR #73 initially merged, backend rollout incomplete at that observation

- **Merge/main CI verified:** owner merged [PR #73](https://github.com/farresyh/nakhoda/pull/73) at **October 22, 2026 00:44:20 UTC+08**. Merge/remote-main SHA `2311007a4055b5458b7e11a66bec5b1556776a16`; [post-merge main CI run 39637466231](https://github.com/farresyh/nakhoda/actions/runs/39637466231) passed both backend and frontend. Earlier statements that merge/Node 22 CI were pending are superseded.
- **Frontend:** Vercel production `dpl_GGHrt1AhNHmdRz5ppsE5oz6C4J1s` is READY at the merge SHA; account/console aliases verified. **Backend:** repeated forge SSH observations still show `current` → release `77434344`, SHA `fb81c466f1c3046fb6a8a7307303e83ea089e08d`, with old installed dependencies including Laravel 13.24.0. The bounded newest-release listing showed no new release. Do not mark the backend patch or entire release production-verified.
- **Do not assume a missing webhook:** active Forge hook `667258105` accepted the exact main/merge-SHA push with HTTP 200 at 16:44:27 UTC (delivery `3849581478822305792`). HTTP acceptance is not proof of a completed Forge job. The 16:49:18 UTC delivery was deletion of the old feature branch, not a new main deployment attempt. Root cause of the stale backend remains unconfirmed; no hook toggle/redelivery or deployment action was attempted.
- **Next-session first priority:** refresh backend SHA and diagnose the Forge deployment gap using bounded read-only job/script/config/log evidence. Historical webhook repair in `docs/deploy-runbook.md` is not proof of today's cause. Present evidence and obtain explicit deploy/recovery/infrastructure scope **before** triggering any deploy, restart, webhook mutation, migration, rollback or privileged command. No sudo/root escalation.
- **Only after the backend release is reconciled:** resume the planned recording reservation/timeout/shutdown/idempotency correction, then chat triage, document/backup recovery and OCR. Follow `docs/development-workflow.md`, lock ADR decisions only when substantively needed, use focused tests/PRs, and never blanket-retry old failed transcription jobs or invoke paid features by default. No next-fix code/new ADR was started in this closing session.
- **Local checkpoint:** local main was cleanly fast-forwarded to `2311007a4055b5458b7e11a66bec5b1556776a16`; current branch is `docs/post-merge-73-handoff`, based on it. Only progress/handoff docs are updated in this unpublished checkpoint; inspect Git log/status for its exact commit. No extra push/PR/merge was requested/performed. Carry this local evidence forward deliberately; do not discard it or assume it already exists on GitHub while starting the next branch. Old local feature branch was not forcibly removed.
- Public backend/account/console GET checks returned 200; local ports 3000/8000 were not connectable. Workers/cron remain active on the old backend release; Redis retry_after 90 and Supervisor stopwaitsecs 15 are unchanged observations, not fixes. GET reachability does not prove feature/auth health. No production commands that mutate state, database/customer-content export, storage write or paid API call occurred.
- Sanitized evidence: `C:\Users\User\.config\nakhoda\audits\2026-10-22-postmerge-73\` (merge/CI, Vercel metadata, backend installed/release/config/process metadata, exact webhook correlation and HTTP checks). The October 21 audit snapshot remains unchanged. Its error/failed-job/backup counts were not requeried in this closing task; no new local application tests/build or authenticated production flow was run.

## Previous PR publication checkpoint (before the owner merged)

- PR [#73](https://github.com/farresyh/nakhoda/pull/73), `fix/local-bootstrap-security` → `main`, was created and independently read back open/unmerged with auto-merge disabled. Reviewed security/bootstrap commit: `5e44cf76afe60064f1257d6cbe275ac65c8cd40f`. The documentation checkpoint is included separately in this same PR; read actual Git/remote HEAD rather than treating the older base SHA as the current task head.
- Fresh October 22 local gates: PHP 8.4.25 direct PHPUnit 993/993 tests and 3492 assertions; Composer strict validation; frontend typegen, TypeScript, zero-warning lint and build on Node 24.14.1 passed. Tests used process-only fake/test targets and blank provider/tracking keys. Independent diff review and added-line secret scan passed; actual env files stay ignored/untracked.
- **Read latest [PR checks](https://github.com/farresyh/nakhoda/pull/73/checks) before release.** This documentation checkpoint was prepared before those latest-head CI results, so it makes no pre-emptive green claim. Required CI uses Ubuntu/PHP 8.4/Node 22 and clean installs; local tests do not substitute for it. Do not assume historical pending/pass states still describe the current head.
- Next: verify CI/checks on the exact final PR head, then obtain explicit owner merge/release approval. Opening/pushing this PR does not authorize merge, auto-merge, production promotion, SSH operations, restart/migration/restore, storage writes, job replay or paid AI calls. Only preview builds may be triggered by task-branch publication; no production promotion was requested.
- Scope remains the existing dependency/local-bootstrap patch plus setup/audit/workflow docs. Queue/chat/storage/backup/OCR remediation is **not** included. No new ADR or product feature was introduced. Follow `docs/development-workflow.md`; don't manufacture five ADRs or bundle unrelated fixes into this PR.
- October 21 production evidence remains in `docs/production-baseline-2026-10-21.md`; it was not rewritten or refreshed by this local/PR task. Full npm's five high development-only entries remain tracked; runtime lock audits were clean for the matching patch. Recheck advisories before any later release if the evidence is stale.

## Previous owner decision — workflow adopted (historical documentation-only scope)

- The owner agreed to `docs/development-workflow.md`: discuss → lock significant decisions in ADR → build in verifiable slices → record real verification/progress → PR/CI → explicitly approved merge/release → verify backend/frontend deployments separately. Root `AGENTS.md` links the workflow.
- PRD owns requirements; ADR owns accepted decisions; progress owns current implementation/verification/release state; this handoff owns the resume cursor; runbooks own procedures; dated audit reports retain their observations. Routine fixes/dependency maintenance need traceability, not automatically a new ADR.
- Documentation is local/uncommitted on `fix/local-bootstrap-security`. Existing code/config/dependency changes are deliberate and retained. Current task adds the workflow plus root AGENTS/progress/handoff updates; no ADR/PRD/audit rewrite or application implementation is included.
- This approval is **not** permission to implement/release all five audit recommendations, start local workers against production credentials, push/open a PR/merge, replay jobs, alter infrastructure or make paid calls. Next: obtain the owner's first remediation scope, then apply the workflow's decision/verification gates. No new product feature/final roadmap has been agreed.
- Fresh documentation-only verification passed: relative links/ADR references, `git diff --check`, unchanged protected-file hashes and preserved root non-negotiable rules/branch/HEAD. No app tests/build, CI or production checks ran for this task. Do not present older test/build/audit results as newly executed; link the historical production report instead of duplicating it.

## Previous follow-up — read-only production baseline (historical observations)

- Full audit: `docs/production-baseline-2026-10-21.md`. Sanitized evidence/probe scripts are outside Git at `C:\Users\User\.config\nakhoda\audits\2026-10-21\`; no customer text, secret values or unrestricted raw logs were exported.
- Both deployed apps and freshly read remote main match local base `fb81c466f1c3046fb6a8a7307303e83ea089e08d`. Vercel's aliased production deployment is `dpl_4Kx29y52GxG8iPGxw12AyEJ689Cf`; backend current release is `77434344`. Original local changes remain uncommitted; this report and documentation updates are additional pending files. No release occurred.
- Operational audit is now performed, not still awaiting initial SSH/bootstrap access: workers and cron active; queue empty at inspection; Redis retry_after 90 seconds versus recording timeout 1800, Supervisor stopwaitsecs 15. All 44 existing failed jobs classify as transcription; 41 are max-attempt failures. No replay. One downstream recording is still analyzing since September 9.
- Current error signal: 29 Vercel chat/follow-up error log entries in the preceding 24-hour window; cause unconfirmed and these are not unique-request counts. Backend's existing October 19–20 log has 16 generic HTTP 429 headers. No paid reproduction.
- Backups are no longer unobserved: complete R2 metadata listing found eight weekly dumps through October 18, latest 4,052,960 bytes at 03:00:08 UTC. No fresh restore proof or DO-managed-backup inspection. Source binaries remain local/shared (two files); off-droplet backup coverage is unproven. Upload-result handling in the backup command needs hardening; lifecycle-config read got 403, so policy remains unknown.
- Fresh isolated lock audits: committed production npm runtime 7 affected package entries (1 critical/6 high), Composer runtime 9 advisories; current local patched runtime locks zero in both. Full patched npm retains five high dev-only entries. Audit matches are not confirmed exploits. GitHub phpdotenv relocation/provenance concern was checked and resolved. CI Node 22 remains unrun; Vercel project Node setting is 24.x.
- Production media prerequisites are present, unlike local Imagick. OCR end-to-end is untested and its job inherits the 60-second worker timeout. Keep development provider/bucket isolation unresolved until explicitly agreed; do not start local workers against supplied production credentials.
- **Next actions require owner-selected scope:** security patch PR/CI/release gate; redacted chat incident investigation and recording reservation/shutdown/idempotency fix; source-document recovery plus robust backup success handling/isolated restore approval; OCR limits/testing. No product feature or final product roadmap has been agreed.
- No code/env changes, production writes, sudo/root escalation, restart, migration, seed, backup/restore trigger, storage upload/delete, paid AI request, commit, push, PR or merge occurred. Local ports 3000/8000 were not connectable at final check. Only audit documentation and local sanitized evidence were written.

Earlier sections below retain the setup session's historical state. Their statements such as "not yet audited" describe that earlier session; use this follow-up and the audit report for the current evidence and remaining gates.

## Start here next session

1. Load the `nakhoda-production-resume` skill.
2. Read `AGENTS.md`, the current entry in `docs/progress.md`, this handoff and `docs/development-workflow.md`, then task-relevant PRD/ADR sections and app AGENTS files. Do not rescan the whole codebase to rediscover this setup.
3. Inspect Git status and the actual local/remote task head before any pull/checkout. Older sections describe previously uncommitted work; do not assume they remain current after PR checkpoints. Preserve any deliberate dirty work. Do not reset, clean, stash, overwrite env files, reclone, or merge into main blindly.
4. Start from the current backend-rollout blocker and `C:\Users\User\.config\nakhoda\audits\2026-10-22-postmerge-73\`; use the October 21 baseline for historical context, not a fresh verification claim. The next correction is deferred to the new session: diagnose the deployment gap read-only first, then obtain explicit action scope. No deploy, restart, migration, seed, infrastructure changes, failed-job replay, backup/restore run or paid AI request without approval.

## Checkout and pending changes

- Repo: `C:\Users\User\Desktop\Work\Project\nakhoda`.
- Remote: `https://github.com/farresyh/nakhoda.git`.
- Current local branch: `docs/post-merge-73-handoff`, created from verified merged main `2311007a4055b5458b7e11a66bec5b1556776a16`. Main was updated by fast-forward only from a clean checkout; the old local feature branch was retained. Inspect Git for the exact unpublished docs checkpoint HEAD/status before starting the next task.
- Old checkout `C:\Users\User\nakhoda` was moved, not copied; it no longer exists.
- PR #73 is merged by the owner. Frontend auto-deploy is verified at the merge SHA; backend current release is still old, so rollout is incomplete. This closing task did not trigger or repair a deployment, alter production, or reopen the merged PR.
- The dependency/bootstrap and original setup/audit/workflow docs are already in merged main. This separate local post-merge checkpoint changes only `docs/progress.md` and this handoff, and has not been pushed/opened as another PR. Carry it forward safely; actual env/credentials remain ignored/untracked and unchanged.
- Main auto-deploys Forge + Vercel to real client traffic. Keep task branch → PR → CI → approved merge discipline. Do not confuse local patches with production fixes.

## Local baseline already verified

- PHP 8.4.25 and Composer 2.10.3 installed per-user; Node 24.14.1 / npm 11.11.0 used locally. Configured Node 22 CI passed for PR #73 and its merged-main revision; future changes still require their own CI. These are earlier local/CI results, not reruns in the closing verification task.
- Docker Postgres/pgvector is a separate local database on `127.0.0.1:5433`. It was still running at session close. 94 migrations, vector + pg_trgm extensions, and four demo users were verified.
- Backend, after the dependency patches: **993 tests, 3492 assertions, zero failures/errors/skips**, using SQLite in memory. Postgres was separately exercised by migration, seed and real HTTP authentication; this is not a full Postgres test suite.
- Frontend: clean `npm ci`, route type generation, TypeScript, zero-warning lint and production build (60/60 static pages) passed.
- Real Next.js-proxied cookie auth passed CSRF → login → me → logout → unauthenticated 401.
- Independent Agency DevOps review found no new security/logic regressions in the diff. This does not replace CI or production feature testing.
- Final audits at verification: Composer zero advisories; npm runtime-only zero vulnerabilities. Full npm audit retains **five high findings from one unpatched development-only braces chain**; no incompatible `audit fix --force` downgrade was applied.
- PHP local installation paths/startup details and bounded version changes are in `docs/windows-local-setup.md`.

## Environment and services — important changes after the first setup

- Owner subsequently supplied production/provider credentials to the ignored local app env files. Presence was checked **without printing values**; validity and live integrations were not tested.
- Backend has nonblank DeepSeek, OpenAI embedding/transcription, ElevenLabs and R2 credential variables. Frontend has nonblank DeepSeek, OpenAI role-play and transcription variables. Absence of a provider variable in the other app is not itself a defect: inspect its actual consumer.
- Last metadata-only check: backend APP_ENV=local, DB_HOST=loopback, no DB_URL/DATABASE_URL override, MAIL_MAILER=log; frontend BACKEND_URL is local. Keep these safe targets. Never migrate/seed against production or inadvertently use real R2 objects for development tests.
- Do not regenerate APP_KEY/INTERNAL_API_SECRET or replace the owner's env files as part of resuming. Inspect presence/target metadata only. Both actual env files remain ignored/untracked.
- Both local app servers were deliberately stopped. Ports **3000 and 8000 were confirmed closed** at session close. Docker Postgres remains running; Tailscale remains connected. Do not assume the frontend is currently served just because its earlier smoke test passed.
- Local Imagick/PDF rendering is still missing/unverified. Live AI/R2/OCR workflows and background worker/scheduler behavior have not been exercised. Owner approval is needed before potentially billable calls or writes to production storage.

## Production access established

### Vercel

- Hosted connector slug: `vercel_mcp`; active connection verified at session close.
- Actual authenticated reads succeeded for team **JW Brothers**, project **nakhoda**.
- Team ID: `team_i9p6dY1gacYi2zjKEtI5dFe3`.
- Project ID: `prj_tlSGiuVae8AWkjThSmhoJCipmns2`.
- Discover tools on demand; use list/get/log operations only. Do not call project creation/deployment tools merely to inspect this existing project.
- Current production deployment SHA/aliases were verified at merged main as recorded above. The October 21 runtime-error audit remains historical; no authenticated feature/provider test was performed in this closing task.

### Tailscale / SSH

- Windows client installed at `C:\Program Files\Tailscale\tailscale.exe`, version 1.104.2. It is authenticated to the same tailnet as `nakhoda-prod`.
- Verified target metadata lives **outside Git**: `C:\Users\User\.config\nakhoda\ssh-target.json`. Read it for the exact peer IP/DNS and verified username; do not infer the target from unrelated project config.
- Local status Running; exact peer online; direct Tailscale ping succeeded; TCP 22 returned `SSH-2.0-Tailscale`.
- Original login proof used only `id -un; hostname`, returning `forge` and `nakhoda-prod`. Subsequent authorized read-only baseline/post-merge probes inspected cached allowlisted configuration, installed versions, release paths and process metadata without sudo or application-command execution; see the dated evidence rather than treating original login-only scope as the latest inspection.
- Use the `tailscale ssh` wrapper so the server host key is checked against Tailscale coordination metadata; do not disable host-key checking.
- No private key was copied/generated. Although the browser SSH dialog defaulted to root, root login was not attempted. Continue with forge first.
- The forge account is **not technically guaranteed read-only**. Restrict commands by task; do not use sudo, restart, deploy, mutate files or database records without explicit approval. A forge-user permission denial does not authorize silently escalating to root.
- No persistent SSH shell is running; each terminal SSH invocation is independent. Recheck Tailscale state/peer identity in the next session.

### Forge dashboard/API

- User reported dashboard trouble; the Chrome tab displayed **502 Bad gateway**. Do not label that as a solved Cloudflare issue or claim its root cause is known.
- Private token template: `C:\Users\User\.config\nakhoda\.env`, variable `FORGE_API_TOKEN`, protected by Windows user/SYSTEM ACLs. It was **still blank** at session close.
- Forge API access has therefore **not** been verified. SSH can support the server audit without waiting for the dashboard. Do not guess API scopes or credentials.

## Original setup-session next steps (historical; superseded by latest owner decision)

1. Reconfirm access without writes. Compare the backend's actual deployed SHA and Vercel's production deployment SHA against the repository. Current live versions are unknown; do not deploy the local security patch yet.
2. Through forge SSH, inspect the actual app path/release symlink, PHP/extensions (particularly Imagick/PDF), process/supervisor state, queue configuration/timeouts, scheduler evidence, failed jobs and bounded error summaries. Avoid dumping `.env`, customer data or unrestricted raw logs. Validate command safety before running Artisan commands; some commands write even when they sound diagnostic.
3. Establish backup/storage evidence: latest successful backups and off-provider coverage, source-document storage location and persistence, restore evidence. Do not initiate backup/restore jobs or download production data without approval.
4. Validate source-code concerns against runtime overrides: recording timeout versus retry_after; scanned-PDF job execution/extension support; source documents stored locally versus expected R2 coverage. These are investigation targets, not confirmed production incidents.
5. Agree a development credential/storage policy before live AI/R2/OCR tests. Run the existing patch through CI, then obtain an explicit PR/release decision; do not upgrade unrelated dependencies or fix the remaining lint chain via a breaking downgrade.
6. Convert the evidence into a prioritized restart roadmap with the owner: operational/security blockers first, then product/UX/AI improvements driven by actual client needs. No new product feature or final roadmap was agreed in this session.

## Browser and specialist notes

- Agency Agents plugin is operational; DevOps Automator was successfully used for bounded read-only reviews. Search/load specialists on demand, rather than injecting the entire roster.
- Owner's actual Chrome was used to read DigitalOcean/Tailscale. The Browser Use tool opened a separate blank session, not that logged-in profile; never copy cookies between them.
- Owner manually completed Tailscale login. No passwords, private keys or 2FA codes belong in chat or docs. Native browser control needs an exclusive window; stop if tabs unexpectedly change to unrelated projects.
- Durable procedures are in the `nakhoda-production-resume` skill and repo workflow, not global user memory. Current post-merge progress/handoff updates are an unpublished local docs checkpoint; older setup/audit/workflow docs are already merged. Inspect Git rather than assuming all documentation remains uncommitted.

---

## Previous handoff — six releases: the backup item closed, the legacy write closed, and four blind spots named (superseded 2026-10-27)

### State

- `main` = `d35c8ad` (PR #96). Every merge this session is proved, not labelled:
  | PR | merge SHA | deployment | proof |
  | --- | --- | --- | --- |
  | #90 backup legacy move | `10d47ca` | Forge `81210197` | 1 changed file, sha256 = merge-SHA blob |
  | #91 ADR-093 phase 2 | `d5844bd` | Forge `81213383` | 2 changed files, both sha256-matched |
  | #92 model pin | `df6cd38` | Vercel `dpl_G4rsjmifRZvQXUJ61JF1Jqjwr9Cc` | served HTML `data-dpl-id`; SHA-level not read |
  | #93 queue failure surface | `43fcbd3` | Forge `81234054` **failed** | Vite asset build could not fetch a remote font (`ConnectTimeoutError`) — not code; see below |
  | #94 model rate entry | `7f0f03c` | Forge `81235094` | 3 changed files sha256-matched; also activated #93's code |
  | #95 log retention | `8333dc6` | Forge `81236857` | 2 changed files sha256-matched |
  | #96 vocabulary contract | `d35c8ad` | Forge `81238198` | finished 15:18:10Z at that SHA |
- **Production, measured this session (read-only):** 12 R2 objects (now 8 scheduled dumps + 1 manifest + 3 manual checkpoints, 0 legacy); `failed_jobs` 44, all `default` queue, nothing since 2026-09-29; `unanswered_questions` 147 open (57 Aug / 60 Sep / 31 Oct); `recording_analyses` 27 completed, 16 ready_for_review, 2 failed, 1 `analyzing` since 2026-09-09 (tokenless legacy); `knowledge_chunks` 576 across 57 versions; `llm_usage_logs` 1,837; `re_ranker_logs` 216.
- **Two live runs are the evidence, not the tests:** `backup:relocate-legacy --apply` reported `relocated=10 already=0 failed=0 bytes=38955836` and the readback showed `legacy_bare=0`; `logs:prune` reported 0 rows older than 180 days; `queue:assert-clean` reported "no failed jobs in the last 24h".

### What this session established

1. **The last backup work item is a command, not a shell session.** `backup:relocate-legacy` classifies each legacy object by its own timestamp against the weekly clock and deletes the source only after the destination's byte count matches. The 10 objects are now in `backups/scheduled/` (7 weekly) and `backups/manual/` (3 checkpoints); the runbook's "6 weekly + 4 manual" was a miscount.
2. **ADR-093 phase 2 shipped.** The unversioned `answered` write is rejected with 409 `completion_version_required` and leaves the row open, because the deployed frontend writes every answer through versioned completion. Tests that asserted the compatibility window were converted to assert the rejection, not deleted.
3. **A failed job now has a surface.** `queue:assert-clean` (daily, 24 h window) fails and logs `queue.failed_recent`. The triage of the 44 historical rows concluded from data that the recordings are *not* stuck: the queue name (`default`) dates them before ADR-091, and `recording_analyses` shows only the two 401 failures and one tokenless `analyzing` row.
4. **The model id is pinned — and that exposed a cost regression within the hour.** Pinning `deepseek-flash` left the cost table keyed on the retired alias, and `LlmCostEstimator` returns **0.0** for an unkeyed label; #94 added the rate entry plus a guard on each side. Two one-token probes proved the alias already served `deepseek-flash`.
5. **The two log tables have an owner for their age.** `config/retention.php` + `logs:prune` (dry-run default, id-chunked, deliberately cross-tenant). Verified live: 0 rows past 180 days today.
6. **The status vocabulary is a contract.** `contracts/chat-status-vocabulary.json`, asserted exactly by PHPUnit against `MessageTransitions`/`ChatTurnMetricsReport` and by a node test that fails if the client writes an undeclared status.
7. **A Forge deploy can fail on the network, not the code.** Release `81234054` died in `laravel-vite-plugin` fetching a remote font. The Forge API token in `C:/Users/User/.config/nakhoda/.env` **cannot deploy** (403 "Invalid scope(s)"), so the recovery was the next merge, which re-ran the same build green.

### Next session — the remaining work is the owner's content, not code

1. **Content (tier 5), the only thing standing between the corpus and the "this is basic and it is in the library" complaint.** Priority list measured from the open gap queue: (a) how a hibah is valued — 4 phrasings of the same question, newest 2026-10-22; (b) faraid shares per state and per heir (`apa beza prosedur faraid antara negeri`); (c) eligibility for a client with no assets (`kalau cikgu tu takde 1 sen harta macam mana`); (d) closing script after a presentation (`apa ayat yang aku boleh guna … tak nampak macam menjual`); (e) Life First surrender/cash value for RM300 and RM350 over 20 years — **needs a policy illustration, do not invent a figure**. Paste-ready drafting blocks are described in the `nakhoda-production-resume` skill (knowledge-content-authoring reference); publish through the leader UI so nothing bypasses the draft rule.
2. **Re-capture the baseline.** `php artisan chat:report-turns --days=7 --bucket=day` after roughly a week on the post-ADR-092/097/098 code, so the 46 % answered figure stops being a pre-fix floor.
3. **Decide the gatekeeper class only with a number.** 7 of 40 classified turns were not knowledge questions yet still paid for retrieval and re-ranking. Measure the share over 7 days; only then decide whether a pre-retrieval gate is worth an extra model call.
4. **Item 42 has a duplicated variation line** — "FWD Life First — Faedah Kemalangan, Keilatan & Jadual Pampasan Anggota" produces two identical `question_variations` chunks. A content edit, not a code change.
5. **Trim `question_variations` / `customer_response_example` only if a fragmentation loss is measured.** ADR-096's paired replay said unit size moves the verdict by 0.0 points; 14 variations rows and 17 example rows exceed 600 characters today. Revisit only with the same instrument.

### Do not

- Do not rebuild or re-tune chunking without a paired re-ranker replay on the same questions.
- Do not retry the 44 historical `failed_jobs` rows: a tokenless or finished row either no-ops or bills a paid re-run.
- Do not prune evidence a triage cites, and do not read `failed_jobs` as a surface for a scheduled command (it is queue-owned).
- Do not add a completion model literal outside `provider.ts` — the node test fails, and an unkeyed model prices at 0.0.
- Do not treat the 180-day retention as a report change: the analytics default stays 30 days.
- Do not claim the frontend release by content hash: its identity came from the served `data-dpl-id` only.

### Instruments preserved

`C:\Users\User\.config\nakhoda\audits\2026-10-26-tiers\` — `nakhoda_diag.php` (backups, failed_jobs, gap queue, chunks, logs, schedule; read-only, section-isolated), `nakhoda_diag2.php` (recording lifecycle), `nakhoda_content_gaps.php` (duplicate chunk group, repeated gap questions, insufficient questions missing from the queue). All read-only, aggregate or owner-visible identifiers only.

### Start here next session

1. Read `AGENTS.md`, `docs/progress.md` (state), then this section; `docs/progress-log.md` only when
   you need the reasoning trail behind a decision, and `docs/adr.md`'s index when you need a decision.
2. Inspect git state and the actual remote head before any pull or checkout; never reset or stash
   someone else's work, and never overwrite the ignored env files.
3. Pick up the open items in `docs/progress.md` in their order. Content work is the owner's; deploy
   hardening and the gatekeeper measurement need no approval; merge/release follows the usual gate.
4. A normal build touches two files: `docs/progress.md` (state blocks) and one new entry in
   `docs/progress-log.md`. Do not append a new section to this file unless the session actually pauses
   mid-work.
