# Nakhoda — read-only production baseline, 2026-10-21

> **Snapshot, 2026-10-21 — frozen.** Not current state; that is [`progress.md`](progress.md). Read it for the method and the patterns it found (worker/cron shape, backup inventory, advisory counts); its numbers have since moved, and the ordered actions it recommended were all taken in the following days.

## Decision summary

Production is reachable, both applications point at the expected commit, workers/cron are running, and weekly R2 database backup objects are present. This is **not** a clean bill of health: the deployed dependency baseline still matches advisories, the recording queue has a confirmed reservation/timeout mismatch, chat-related errors are present, and source-document disaster recovery is not demonstrated.

Recommended order: (1) release-gate the existing dependency patch, (2) triage current chat errors and fix recording queue reliability, (3) close source-document/backup recovery gaps, (4) validate OCR under realistic worker limits, then prioritize product work with the owner. No new product feature or release was approved by this audit.

## Scope, method and evidence

- Observation date: **October 21, 2026**; SSH evidence captured approximately 15:15–15:27 UTC, final endpoint/ref checks at approximately 15:31 UTC (23:31 UTC+08).
- Agency specialists: **DevOps Automator** reviewed source-level operational risks; **Application Security Engineer** reviewed the pending dependency/config diff. Both performed read-only reviews. Parent independently checked the material source claims and exclusively handled production access.
- SSH: verified `forge` identity and expected server, using the Tailscale SSH wrapper. No sudo/root escalation. Supervisor control-socket access was denied; readable Supervisor configuration and exact `/proc` worker metadata supplied independent evidence instead.
- Laravel configuration was read from the deployed cached configuration with an explicit output allowlist. No `.env` dump, application bootstrap, Artisan command, scheduler/job execution, backup trigger, migration or seed was used.
- Database reads used direct PDO inside `BEGIN READ ONLY`; PostgreSQL reported `transaction_read_only=on`. Only aggregate operational state and allowlisted job/error classifications were returned. No customer text, transcript, document contents or individual record identifiers were exported.
- Redis checks used queue-length/cardinality reads only. R2 access listed `backups/` metadata and attempted a lifecycle-configuration GET; no object contents were downloaded, no storage objects changed.
- Dependency audits ran against **isolated copies** of manifests/lockfiles: `npm audit --package-lock-only --omit=dev --ignore-scripts --json` and Composer `audit --locked --no-dev --format=json` with plugins/scripts disabled. The production comparison uses the committed lockfiles at the verified deployed SHA, not a package installation on production.
- Sanitized raw probe results, dependency reports, probe scripts and a file index are outside Git at `C:\Users\User\.config\nakhoda\audits\2026-10-21\`. `vercel-observations.json` is explicitly a curated record of successful connector reads, not a fabricated raw API response. No secrets or raw customer logs belong in this directory/report.
- These are point-in-time checks. Historical test/build totals in earlier docs were **not rerun** during this audit.

## Freshly verified baseline

| Area | Evidence |
| --- | --- |
| Git | Local HEAD, freshly read remote `main`, backend deployed release and Vercel production commit all equal `fb81c466f1c3046fb6a8a7307303e83ea089e08d`. |
| Backend release | `current` resolves to release `77434344`; `backend/storage` points to shared storage outside the release. Tracked deployment differences were storage `.gitignore` removals consistent with that relocation, not observed application-code edits. |
| Vercel | Production deployment `dpl_4Kx29y52GxG8iPGxw12AyEJ689Cf`, `READY`, source `redeploy`, created **September 24, 2026 16:27:10 UTC**; account/console aliases verified. Project Node setting is **24.x**, whereas checked-in CI uses 22. |
| Public endpoints | Backend `/up`, account `/signin`, and console `/platform/login` each returned HTTP 200. This proves GET reachability, not authenticated feature correctness. |
| PHP/media | Worker executable `/usr/bin/php8.4`; CLI PHP **8.4.24** with Imagick, PCNTL, PDO PostgreSQL, Redis and BCMath enabled. Imagick advertises PDF format; Ghostscript **10.02.1**, ffmpeg/ffprobe **6.1.1**, pg_dump **18.6** are available. No actual PDF was rendered. |
| Database | `vector` **0.8.6** and `pg_trgm` **1.6** are installed; diagnostic transaction confirmed read-only. |
| Workers/queue | Three running PHP Redis queue workers, on the current release. At observation: pending **0**, reserved **0**, delayed **0** on the default queue. Process existence/empty queue is not proof of long-job correctness. |
| Scheduler | System cron service active. A system crontab invokes `schedule:run` every minute as forge against `current/backend`; scheduler output-file modification was current to the minute. The latest overwritten log said no commands were due. |
| Backups | Complete R2 prefix listing returned **8** positive-size weekly database dumps, August 30 through October 18, 2026. Latest: `backups/nakhoda-20261018-030004.dump`, **4,052,960 bytes**, last modified **October 18, 2026 03:00:08 UTC**. No backup was manually initiated. Object timestamps align with weekly scheduling; independent cron history was not available to prove the initiator of every object. |
| Local safety | Local ports 3000/8000 were not loopback-connectable at final check; no local app server was started. Original dirty task-branch changes were preserved. |

## Prioritized findings

### P0 release priority — dependency patch is still local, not deployed

Fresh metadata audits of the committed baseline returned:

- npm runtime dependency graph: **7 affected package entries** (**1 critical**, **6 high**). `next@16.3.0` is among them. These are package-level advisory matches, not seven proven reachable production exploits.
- Composer runtime lock: **9 advisories**, across Laravel, CommonMark, Flysystem and HttpFoundation. Installed backend versions independently match the old lock: Laravel **13.24.0**, CommonMark **2.9.0**, Flysystem **3.35.2**, HttpFoundation **8.1.2**.
- Existing local patched locks: npm runtime audit **0** vulnerabilities; Composer runtime audit **0** advisories. Full patched npm audit retains **5 high package entries** in the single development-only braces chain. No breaking force-fix/downgrade was applied.

Next.js critical advisory metadata was independently checked against GitHub's public advisory API and the upstream Next.js security advisory descriptions. Applicability is conditional: the Windows-hosted issue is not evidence of exposure on Vercel; the `next/og` issue requires particular attacker-controlled SVG input, and no `next/og`/`ImageResponse` references were found in `frontend/src`. Actual deployment-artifact/reachability assessment remains incomplete. The version matches still justify prioritizing the existing patch; they do **not** establish compromise.

AppSec found no confirmed new exploitable regression in the pending six-file security/config diff. Its provenance question is resolved: GitHub's API for the old phpdotenv repository redirects to the same repository ID with canonical name `phpdotenv/phpdotenv`; the lock retains version `v5.6.4` and commit `416df702837983f8d5ff48c9c3fee4f5f57b980b`.

**Gate:** branch → reviewed patch commit/PR → both configured CI jobs on Node 22 → explicit release decision. Node 24 local verification does not replace Node 22 CI, nor does a Vercel `READY` state prove the patch deployed. This audit did not create a commit/PR or run CI.

Evidence: `dependency-audit-summary.json`, `committed_*_runtime.json`, `patched_*_runtime.json`, `patched_npm_all.json`, `official-advisory-metadata.json`; local `.github/workflows/ci.yml:59–95` and pending lockfile diff.

### P1 — active chat/follow-up error signals need focused triage

Vercel production aggregation for the deployment and rolling preceding 24 hours returned **29 error log entries**: **18** grouped under `/llm/chat`, **11** under `/llm/chat/follow-ups`. A separate `DeepSeek` text-filtered aggregation returned **23** error entries.

These are **log entries**, not unique requests, affected users or a failure-rate denominator. Keyword matches do not prove the provider, credentials, quota, model, or application logic is the root cause. Bounded queries for several common failure signatures did not establish a cause. No new LLM request was made and no raw user prompt was retrieved.

Separately, the existing backend log contained **16** error headers on October 19–20, 2026, all matching the generic `HTTP request returned status code 429` signature. This proves historical HTTP rate-limit responses in that log, not that the Vercel errors have the same cause. Raw error messages/provider responses were not exported.

**Next:** authorize a narrow, redacted incident investigation using existing request/error metadata and provider account health. Do not automatically rotate keys, top up accounts, replay requests or invoke a paid feature to diagnose it.

Evidence: `vercel-observations.json`, `final_metadata_probe.result.json`; logging call sites `frontend/src/app/llm/chat/route.ts:35` and `frontend/src/app/llm/chat/follow-ups/route.ts:45–50`.

### P1 — confirmed recording reservation/timeout mismatch and short shutdown grace

- Cached production Redis `retry_after` is **90 seconds**.
- `TranscribeRecordingAnalysis` has a job timeout of **1800 seconds**, two attempts, and no exclusion for another execution while status is already `transcribing` (`backend/app/Jobs/TranscribeRecordingAnalysis.php:24–46`).
- Three workers consume the same queue. Worker commands do not specify a timeout; the installed framework CLI default is **60 seconds**, but a job-specific timeout takes precedence. Therefore the recording job is not protected by that 60-second worker default.
- Supervisor has `stopwaitsecs=15`, shorter than the long-running job budget.
- All **44** existing failed-job rows were classified as `TranscribeRecordingAnalysis`: **41** `MaxAttemptsExceededException`, **1** `ModelNotFoundException`, **2** HTTP `RequestException`. The 41 max-attempt failures span **August 26–September 29, 2026**. None were retried or deleted.

The production configuration permits expired reservations to be picked up while the initial recording job still runs, risking duplicate provider spend, racing state changes and audio cleanup. Historical max-attempt failures support investigating this path, but this audit did not trace each failure to one cause.

A separate aggregate shows one recording still `analyzing`, last updated **September 9, 2026 14:37:16 GMT**. That is downstream analysis state, **not** proof of a currently reserved Redis transcription job; the queue was empty at inspection.

**Next:** align reservation, job/worker timeout and graceful shutdown budgets; add robust ownership/idempotency protection and tests for duplicate delivery/timeouts. Consider dedicated long-job queue handling only if needed. Do not solve this by retrying all 44 failed jobs: that can incur spend and touch retained/deleted audio.

Evidence: `runtime_probe.result.json`, `data_health_probe.result.json`, `followup_probe.result.json`, `final_metadata_probe.result.json`; `backend/config/queue.php:38–44,67–73`.

### P1 — source documents are local; disaster-recovery coverage is not demonstrated

The deployed shared storage contains **2** source-document binaries totaling **662,884 bytes**. The upload path explicitly chooses the `local` disk (`SourceDocumentController.php:53`), and extraction explicitly reads it (`ExtractSourceDocumentText.php:41`). Default `FILESYSTEM_DISK=r2` does not override those explicit choices.

Shared storage protects these files from ordinary release-directory replacement, not from loss of the droplet/storage. The database dump command does not include source binaries. ADR-029 assumes source documents moved to R2 and therefore calls the app server stateless (`docs/adr.md:481–482`), while current code/config comments still treat that migration as future work (`backend/config/filesystems.php:63–69`).

**Conclusion:** local storage is confirmed; absence of every possible external snapshot/backup is **not** proved. No inspected evidence demonstrates source-binary recovery coverage. Do not infer that documents are safely in R2 from the default disk setting or the database-backup objects.

**Next:** choose and document explicit source-document persistence/recovery coverage (R2 migration or independently verified filesystem backup), with a reversible plan, retained originals, and isolated restore validation. No files were moved or deleted.

### P1/P2 — backup objects are real, but success reporting and restore assurance have gaps

The eight real weekly objects close the previous handoff's uncertainty about whether scheduled-era off-provider dumps ever appeared. They do **not** prove that each dump is complete/restorable or that a whole service can be recovered.

`BackupDatabaseToR2.php:51–58` ignores the result of `Storage::disk('r2')->put()`, removes the local dump and reports success before pruning. Production R2 config has `throw=false`; the installed filesystem adapter can return false on a write failure. Thus success output/exit status alone is not a reliable upload guarantee. No missing upload was reproduced or claimed in this audit.

**Next:** fail closed on unsuccessful upload; verify metadata/integrity before local cleanup and retention pruning; add a failure-path test; establish freshness monitoring and an authorized isolated restore drill. Define owner-approved RTO/RPO and incident contacts. DO-managed backup status/retention was **not** independently inspected through the provider dashboard/API. The old runbook's local restore example is not a fresh production-scale restore test.

R2 lifecycle-configuration GET returned **403 AccessDenied**. This means lifecycle/audio-retention policy could not be inspected with this identity; it does **not** prove a policy is absent. No privilege escalation was attempted.

Evidence: `data_health_probe.result.json`; `backend/app/Console/Commands/BackupDatabaseToR2.php:29–71`, `backend/config/filesystems.php:70–79`, `docs/backup-runbook.md`, PRD §18.

### P2 — OCR prerequisites exist; execution budget and completeness remain unproven

Unlike the local Windows setup, production has Imagick/PDF-format registration, Ghostscript and media tools. The inspected policy file does not contain an active PDF-coder deny rule, but format registration and a file inspection are **not** an end-to-end render/provider test. The `convert` CLI is absent; that alone does not imply the PHP Imagick extension is unusable.

`ExtractSourceDocumentText` has no job timeout override and therefore inherits the verified **60-second** worker default. OCR loops through up to 30 pages, with each HTTP call allowed 60 seconds (`OpenAiVisionOcrService.php:51–69`). It has no repeated-execution completion guard, and draft creation is unconditional (`SourceDocumentDraftService.php:29–47`). Some unsuccessful page responses are skipped, and non-empty collected output may still be accepted as extraction success (`OpenAiVisionOcrService.php:95–127`).

At inspection, source-document status aggregates were **1 completed**, **1 failed**; the failed row's allowlisted category was `no_extractable_text`. This is insufficient to attribute that failure to the worker timeout, rendering, provider credentials or partial extraction.

**Next:** align OCR execution limits with bounded realistic work, add idempotency and page-completeness/error reporting, then use a synthetic/non-customer sample plus approved development credentials for an explicit live test. No rendering, upload or OCR request occurred in this audit.

## Development/release policy and open limits

- Do not start local workers/AI features against the owner's supplied production/provider credentials until development-only key/bucket isolation and a spending scope are agreed. This session did not change environment files or inspect their secret values.
- Full npm's remaining braces chain is development-only according to the AppSec static traversal and the fresh production-only audit. It still warrants tracking; npm's suggested downgrade to 14.x is not an acceptable automatic fix.
- No fresh functional suite, authenticated production smoke, CI run, restore, deployment or infrastructure change was performed. Prior 993-test/build results remain historical.
- No evidence here proves compromise, comprehensive absence of security flaws, complete backup coverage, or a guaranteed production feature success rate.
- Detailed backend payloads, original documents, transcripts and unrestricted raw logs were intentionally not exported. Deeper root-cause/restore work remains separately scoped.

## Proposed next work packages — not executed

1. **Security patch release gate:** preserve the existing diff, clean up documentation accuracy, open a narrowly scoped PR after owner approval and require CI. Merge remains an explicit production release decision.
2. **Reliability investigation/fix:** redacted chat-error triage; test and correct recording reservation/shutdown/idempotency; investigate the stale downstream analysis separately. No blanket failed-job replay.
3. **Recovery:** source-document coverage decision, robust backup upload success handling, independently observed freshness, authorized isolated restore drill.
4. **OCR hardening:** bounded timeout strategy, safe retries and partial-page reporting, approved non-customer E2E test.
5. **Product roadmap:** only after operational blockers and development credential policy, based on current client needs rather than inferred feature work.

## Reference checks

- Laravel 13 queue documentation, job expiration/timeouts: `https://laravel.com/docs/13.x/queues#job-expirations-and-timeouts` (official documentation search corroborated against installed framework source).
- Upstream Next.js advisory `GHSA-2xp9-vwfh-vxw4`: `https://github.com/vercel/next.js/security/advisories/GHSA-2xp9-vwfh-vxw4`.
- Upstream Next.js advisory `GHSA-vcvr-r3jv-pc5j`: `https://github.com/vercel/next.js/security/advisories/GHSA-vcvr-r3jv-pc5j`.
- Braces advisory metadata `GHSA-vfj7-8cjw-p6xm`: no patched version listed in the fresh GitHub advisory metadata response. Treat the issue source/ranges as dependency-risk evidence, not proof of a production execution path.

## Change discipline

Only audit documentation and local sanitized evidence were written. No application-code changes, environment changes, production writes, sudo/root sessions, restarts, deployments, migrations, seeds, backup/restore runs, storage uploads/deletions, paid AI calls, commits, pushes, PRs or merges were performed.
