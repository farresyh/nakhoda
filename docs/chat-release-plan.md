# Chat reliability release plan (ADR-092) — ARCHIVED (executed 2026-10-25)

Status: **executed.** PR #75 squash-merged 06:54:46Z with an exact-head guard; main `439ffb5ca9d49ea3e6a437a7ce525bde6c69b3a8`; backend Forge release `81132863`; Vercel production `dpl_A3eMLP1tuVxB41nUCBMw6rjTAzs7`; main CI [run 40170806854](https://github.com/farresyh/nakhoda/actions/runs/40170806854) green. Receipts: `C:\Users\User\.config\nakhoda\audits\2026-10-25-chat-release\`. Kept as the executed record, with the two corrections found while running it.

> **Archived 2026-10-26.** This is history, not a procedure. Nothing here is a pending instruction; the procedure that still applies is [chat-reliability-runbook.md](chat-reliability-runbook.md), and [README.md](README.md) says which document owns what.

Later releases in the same chat line (records in `docs/progress.md`): [#76](https://github.com/farresyh/nakhoda/pull/76) ADR-093 at `2e4b52a`, [#77](https://github.com/farresyh/nakhoda/pull/77) PostgreSQL replay suite at `03e3775`, [#78](https://github.com/farresyh/nakhoda/pull/78) ADR-094 at `b118f64`. Nothing in this document is a pending instruction any more; the checklist below is retained only as the template that was followed.

## What actually happened, and two corrections

- **Vercel was not paused and maintenance was not used.** The backend release became current at `06:54:58Z`, twelve seconds after the merge and before the frontend deployment reached READY at `06:55:37Z`, so the required backend-first order held on its own. With no schema change a project pause would only have added a site-wide 503.
- **Step 3's probe needs one cookie, not zero.** `frontend/src/proxy.ts` (Next 16's renamed middleware) redirects every non-public path that lacks the `nakhoda_authed` indicator cookie, so an anonymous POST returns 307 to `/signin` and never reaches the gate. Sending only that indicator cookie — not a session, no credentials; Laravel still enforces real auth — and no `X-Chat-Protocol` header returns the real **409** `Chat was updated. Refresh this page before trying again.` Still no provider spend, still no authentication.
- **Backend identity was proved by content:** the deployed `MessageController.php` sha256 `9012e926…` equals the git blob at `439ffb5`.
- **Not performed:** the authenticated synthetic turn in step 4, and any restore drill. The pre-merge checkpoint `backups/nakhoda-20261025-065435.dump` (4,180,952 B, sha256 `d904dfda…`) was verified by HEAD metadata and `pg_restore --list`, not by a restore.

## Original checklist (retained for the next window, e.g. PR #76)

## Scope

- PR #75 `fix(chat): truthful streaming, fail-closed grounding and atomic completion (ADR-092)`.
- Reviewed head at preparation time: `8dfe3a5` (branch `fix/chat-reliability`), CI run [40163941189](https://github.com/farresyh/nakhoda/actions/runs/40163941189) green. **Re-verify the head and checks before merging; do not transfer this SHA's pass to a different head.**
- No migration, no new table/queue/dependency, no provider or model change.
- Local gates at preparation: backend Unit,Feature 1,069 tests / 4,089 assertions; frontend chat 74, recording 27, typegen, `tsc`, zero-warning lint, sanitized build.

## Why the order matters

`main` auto-deploys both apps (Forge for Laravel, Vercel for Next.js), so a merge starts two independent deployments. The new frontend refuses to start provider work without backend capability `chat_completion_version: 1`, and the new route rejects requests that do not send `X-Chat-Protocol: 1`. Therefore the backend must be live first; a frontend-first or simultaneous roll-out leaves chat failing closed for real users.

## Preconditions (before merge)

1. Re-read the PR head, the exact diff, and CI checks; confirm they are green on that head.
2. Confirm the diff still contains no migration and no change to `docs/prd.md`, lockfiles or provider configuration.
3. Confirm a fresh database backup exists and its object metadata (size/SHA) was read back — no restore is performed in this release.
4. Confirm the current production baseline deployment/release IDs so rollback targets are known.
5. Confirm the maintenance/traffic mechanism used for PR #74 is still available (Vercel pause or equivalent, Laravel `down`/`up` on shared storage), and that no unrelated release is in flight.

## Ordered activation

1. **Backend first.** Merge, then watch the Forge deployment for the merge commit. Read back the deployed `current` path and confirm the installed source contains the capability acknowledgement in `MessageController::store` and the versioned branch in `update`. This is a read-only code check; do not create customer data to test it.
2. **Backend health.** `/up` may stay 200 during maintenance; verify a business route behaves as expected and that worker/scheduler state is unchanged (this change adds no job).
3. **Frontend second.** Confirm the Vercel production deployment for the same commit is READY and both aliases point at it. Then verify, without authenticating as a customer, that `/llm/chat` rejects a request without `X-Chat-Protocol: 1` with 409 — that is the new gate and costs no provider spend.
4. **Only with separate approval:** authenticated synthetic smoke (one real turn). It consumes embeddings, re-ranker, generation and possibly title/follow-up provider spend. Assert: terminal `complete`, saved answer with sources, no partial text stored as answered, diagnostics contain only allowlisted metadata. Do not export conversation content.

## Client behaviour during the window

- A cached old chat page does not send the protocol header and will receive 409 with "Chat was updated. Refresh this page…". This is intended: the answer must not be rendered as raw event bytes. It is not a data-loss path.
- Old pages also still write instant terminal statuses through the legacy message endpoints. That remains supported; ADR-093 phase 2 (rejecting legacy `answered`) is deliberately **not** part of this release.

## Rollback

- Frontend: promote/roll back to the previous Vercel production deployment; both aliases must be re-read afterwards.
- Backend: redeploy the previous release. After a backend rollback, the new frontend fails closed (capability missing) rather than writing a non-atomic answer — chat errors are visible, no silent corruption.
- Do not roll back the backend beneath in-flight new-frontend streams; drain first.
- Never regenerate an answer to repair persistence; the versioned contract already accepts an identical retry without duplicating sources.

## Evidence to capture

- Merge commit SHA, Forge release ID and readback, Vercel deployment ID and aliases, the 409 protocol-gate probe, CI run for the merge commit, and the post-release health checks. Store under `C:\Users\User\.config\nakhoda\audits\<date>-chat-release\` with an index, mirroring the PR #74 release audit.

## Explicit non-goals

No historical job replay, no restore drill, no customer-audio or paid AI batch, no OCR/backup work, no provider/billing change, no ADR-093 deployment in the same window.
