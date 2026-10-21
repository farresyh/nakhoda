# Nakhoda — session handoff

Updated: **2026-10-22 (UTC+08)**, after the owner merged PR #73 and requested verification/documentation only. The next correction is deferred to a new session. Older publication/setup notes below are historical, not the current release state.

## Current handoff — merged, but backend rollout is incomplete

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
