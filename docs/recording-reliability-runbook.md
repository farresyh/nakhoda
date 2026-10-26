# Recording reliability release and recovery runbook

Decision source: [ADR-091](adr.md#adr-091-recording-lifecycle-ownership-idempotent-confirmation-and-conservative-recovery). Implementation/release evidence belongs in [progress](progress.md), not this procedure. Existing app deployment remains governed by [deploy-runbook](deploy-runbook.md) and [development workflow](development-workflow.md).

## Scope and safety

These are release prerequisites/procedures, NOT evidence they have been performed and NOT authorization to run production commands. Read current progress for the actual release stage; ADR-091 activation was verified on October 25, 2026, while billed/authenticated recording smoke remains separate. No paid transcription/generation, old-job retry, legacy-record reset, restore, infrastructure change or production restart is implicitly approved.

Keep ElevenLabs/GPT models, agent-only privacy, organization isolation, transcript review, roleplay quota and immediate audio cleanup behavior. Never dump transcript, source audio, .env, provider response body or raw failed-job payload to inspect an incident.

## Release prerequisites

1. Verify the exact reviewed revision, local gates, required CI and separately approved release scope. Inspect the current backend/frontend deployment and worker identity read-only.
2. Review the additive ownership migration against a backup/recovery plan. It keeps every old row; only one oldest available row per identical object-key group gets a canonical upload hash. Missing historical object keys cannot be reconstructed. Do not delete duplicate history to pass uniqueness.
3. Inventory legacy queued/transcribing/analyzing records by aggregate metadata. Drain/isolate old recording workers and queue payloads under separately approved scope before claiming the new fencing guarantees. Do not replay them with the new implementation or assume a normal deploy's queue restart has drained every long-running process.
4. Confirm the existing Redis instance can host a separate `recordings` logical queue; no new Redis server is required. Prepare a dedicated worker for that connection and queue. Leave default short-job workers/reservations alone.
5. Verify Vercel supports the route's 300-second function duration and both generation stages fit the 240-second operation budget. A local build does not prove the live function limit.
6. Arrange a bounded recording-analysis compatibility/maintenance window. `main` normally auto-deploys both apps independently: a merge alone does not enforce deployment order. Backend/migration/worker readiness must be reconciled with frontend activation; do not improvise a production promotion/pause from this runbook without approval.

### Maintenance and deployment-control lessons

- Before downtime, establish the exact recovery commands, deployment-control behavior and worker configuration interface. File-driver Laravel maintenance must resolve to shared storage across zero-downtime releases. Confirm the deploy script does not run `artisan up`; the public `/up` health route may legitimately remain 200 while protected business routes return 503, so it is not a maintenance-state probe by itself.
- Vercel project pause blocks production traffic **and can block a new automatic deployment before it builds**. Unpause does not necessarily restart that blocked deployment. An approved plan using project pause must account for a same-SHA Production redeploy after backend/worker readiness, and verify the resulting deployment and both aliases before reopening backend access. Do not mark BLOCKED as an application build failure, assume unpause promoted new code, or substitute an unverified preview environment.
- Forge's custom background-process form exposes Supervisor graceful shutdown. Configure the exact recordings worker command, non-root user, current backend working directory, one process and grace >=1860; read back the generated Supervisor file and actual process afterward. A prepared form or a generic Running badge is not activation proof.
- If using a one-off pre-migration backup, preserve prior objects and verify exact-key positive size plus checksum metadata and a readable archive TOC before migration. This does not replace an isolated restore test, and it does not silently fix the existing scheduled backup command's upload-result handling.

## Dedicated worker configuration

Production connection: `recordings` (Redis); queue: `recordings`. Leave `RECORDING_QUEUE_CONNECTION` unset or explicitly `recordings`. A shared connection with a reservation below policy is rejected before dispatch.

Worker command, run from the active backend directory by the existing non-root application user:

    php artisan queue:work recordings --queue=recordings --timeout=1800 --tries=1 --sleep=1

Supervisor/Forge daemon requirements:

- Dedicated group, initially one process; scale only after observing queue age, processing duration and provider capacity.
- `stopwaitsecs >= 1860`; use the existing app's supported process-group termination settings and verify actual worker executable/cwd/configuration after an approved activation.
- Job/worker hard timeout: 1800s; operation budget: 1740s; processing expiry: 1860s; reservation: 1920s. Do not shorten reservation below the hard job budget or change all short-job queues to compensate.
- Linux PCNTL required for hard worker timeouts. Native Windows direct job execution is not an equivalent timeout test.
- The existing minute scheduler must execute the current release. `recordings:reconcile` is registered every minute with an overlap guard; it never transcribes, generates or dispatches paid work.

Do not start a worker against the owner's local provider/R2 credentials. Local unit tests override the recording connection to sync and mock the provider/storage. A development database queue override additionally needs its own safe reservation budget; it must not inherit the default 90 seconds. Real queue tests use an isolated Redis/PostgreSQL test environment with synthetic files.

## Compatibility behavior

- New analysis calls require an attempt UUID plus the observed `analysis_version`; callbacks require that token and the claimed version. Ordinary GET/list hides processing tokens and upload hashes.
- Old tokenless starts fail before backend mutation. There is no permissive callback fallback that could bypass fencing.
- New frontend must verify recording/version capability before posting a claim against a potentially old backend, then verify the returned acknowledgement before any generation.
- A failed claim/replayed start is not renewed permission to generate. A lost final-save response may retry/check only the same fenced result, never repeat generation.
- After explicit recording deletion the upload-idempotency boundary ends; permanent tombstones are not introduced. Reconfirmation of a retained recording returns the canonical record without another job, including after audio cleanup or exhausted quota.

## Post-release verification (separate approval required)

1. Read back both app SHAs, migration state, dedicated worker process/connection/queue, reservation, shutdown grace and scheduler registration. Old/default workers being alive is not proof of the new recording worker.
2. Use authorized synthetic audio and development/test credentials for a billed smoke only if spend/storage scope has been approved. Confirm one logical confirmation/job, review state, one analysis claim, saved report and confirmed cleanup. Do not upload customer audio as a smoke fixture.
3. Check aggregate pending/reserved/failed counts, oldest queued age and expiry/cleanup warnings. Empty queue or HTTP 200 alone does not prove these guarantees.
4. Preserve exact deployment/CI/worker evidence and remaining limits in progress/handoff. Do not report local fake-provider tests as a live-provider success.

## Recovery

- Catchable failure is recorded by the acquired owner. Hard termination is recovered only after the persisted attempt deadline.
- Expired tokenized transcription/queued attempts become failed. Expired tokenized analysis returns to review with an explicit uncertain-outcome warning. Nothing regenerates automatically.
- Reconciliation is bounded to 100 expiry candidates and 100 cleanup candidates per invocation; its cleanup loop has a 20-second wall budget and individual I/O cap of 5 seconds. Monitor backlog/pending cleanup rather than assuming one invocation covers every row.
- Failed audio deletion retains `object_key` and records a hidden five-minute `audio_cleanup_after` backoff. Reconciliation selects only due/unattempted references and explicitly sorts unattempted references first on both PostgreSQL and SQLite; due retries keep oldest-deadline/ID ordering. This prevents a saturated retry backlog from hiding never-attempted cleanup behind PostgreSQL's default NULL-last ordering. Successful deletion clears both fields. Successful transcript/report state must not be undone because cleanup failed.
- Legacy tokenless stuck records require a separate evidence-based recovery decision. Read only allowlisted metadata first; never blanket `queue:retry`, reset all analyzing rows, or recover by changing provider keys.
- An aborted/expired provider request may still have incurred remote work/cost. Explain uncertainty before another deliberate user attempt. This is non-overlap and fenced persistence, not a promise of exactly-once provider billing.

## Failure surface

- `failed_jobs` is written by the queue worker alone, so it is the only record of a job
  that exhausted its tries, and until 2026-10-26 nothing read it. `php artisan
  queue:assert-clean` (scheduled daily at 07:15, window 24 h) fails and writes one
  `queue.failed_recent` log line when a job failed inside the window, listing each queue
  and each distinct exception head. It never logs payloads or customer content.
- Triage it at class level first: one transcription job class failing repeatedly is a
  provider/audio problem, several classes at once is an infrastructure problem.
- The 44 rows present on 2026-10-26 are history, not an open incident: all of them are on
  the `default` queue, dated 2026-08-18 → 2026-09-29, which proves they predate the
  dedicated `recordings` connection (ADR-091). 41 are `TranscribeRecordingAnalysis`
  max-attempt expiries, 2 are a provider HTTP 401 on 2026-08-18, 1 is a deleted
  `RecordingAnalysis` model. The recordings themselves are not stuck — 27 completed,
  16 `ready_for_review`, 2 failed (the two 401s), and 1 `analyzing` since 2026-09-09 whose
  attempt token predates ownership, which reconciliation deliberately does not touch.
- Do not blanket-retry any of them: `queue:retry` on a tokenless or already-finished row
  either does nothing or re-runs paid transcription for no user-visible gain.

## Rollback

Obtain explicit operational approval. Disable new recording submissions through the approved maintenance procedure, let new attempts settle or stop the dedicated worker with the configured grace, and verify no new-version executions remain. Retain the additive schema during application rollback; dropping ownership columns under active code/workers destroys fencing. A database rollback/down migration is for an isolated verified rollback or a separately approved recovery, never an automatic deploy-error reaction. Preserve recordings and pending cleanup references. Reconcile backend/frontend compatibility and legacy records before re-enabling submissions.
