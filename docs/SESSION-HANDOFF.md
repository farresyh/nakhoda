# Nakhoda — session handoff

Updated: **2026-10-26 (session 5 close, UTC+08)** — six releases landed (PRs #90-#96), each proved after deploy. This file is now a **cursor only**: the current section is rewritten when a session pauses, and every earlier section lives in [archive/session-handoffs-2026-10.md](archive/session-handoffs-2026-10.md).

> Read `docs/progress.md` for state, this file for what to do next. History is archived, not deleted; when this section is replaced, move it to the archive file rather than stacking another section here.

## Current handoff — six releases: the backup item closed, the legacy write closed, and four blind spots named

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
