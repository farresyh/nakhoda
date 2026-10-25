# Chat reliability release plan (ADR-092) — prepared, not executed

Status: **prepared for a separate release window. Nothing here has been executed.** Merge is not approved yet. This document is the checklist for the next session; it is not evidence that any step happened.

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
