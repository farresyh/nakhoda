# Nakhoda — Agent Entry Point

You are working in the Nakhoda repo. **Before exploring the codebase, read these three files in order** — they already encode the accumulated context of this project. Re-deriving that context by scanning source files wastes tokens and risks missing decisions that aren't visible in code alone (rejected alternatives, non-obvious rationale, open questions).

1. `docs/progress.md` — **current state only**, rewritten each session: what is true now, what is open, what is next, and what is not proved. Always read this first. The history behind it is `docs/progress-log.md` (append-only, one entry per build) — read it only when you need the trail behind a claim.
2. `docs/prd.md` — full functional spec: scope, functional requirements by area, RAG/retrieval design, role-play design, the 9-phase implementation plan. Read the sections relevant to the task, not necessarily the whole document.
3. `docs/adr.md` — architecture decision records: the *why* behind stack choices, schema fields added beyond the original PRD, and things discovered during build (e.g. ADR-020's auth cookie bug). Its index at the top lists every decision with its status; if a task touches auth, retrieval, cost control, or schema, check whether an ADR already covers it before re-deciding it.

Follow [docs/development-workflow.md](docs/development-workflow.md) for decision-lock, documentation ownership, verification stages and release gates. When resuming a session, also read `docs/SESSION-HANDOFF.md` — it is a cursor (what to do next), not a second status source. `docs/README.md` maps every document to its job and says which ones a normal build must touch.

Only fall back to exploring source files once you know *which* files are relevant to the task — these docs tell you where to look, so you don't need to grep the whole tree to orient yourself.

## Repo map

Multi-app repo, not a tooled monorepo (ADR-010) — two independent sibling apps, no root `package.json`/workspace tooling:

| App | Stack | Docs |
| --- | --- | --- |
| `backend/` | Laravel, API-only, no product UI | `backend/AGENTS.md` |
| `frontend/` | Next.js, single app for both Agent Portal + Leader/Admin Portal | `frontend/AGENTS.md` |

Cross-app contracts live in `contracts/` (JSON, asserted by a test in each app) — the
chat response-status vocabulary is there. A contract file is a record of an owner, not a
second owner: the set itself still lives in the app that writes it.

Read the relevant app's `AGENTS.md` before working inside that folder — it has stack-specific commands and conventions this file doesn't repeat.

## Non-negotiable rules

- **Tenant isolation**: every org-scoped DB query must filter by `organization_id`. Use the existing `BelongsToOrganization` trait + `OrganizationScope` global scope on models — don't hand-roll the filter. This is the single most safety-critical rule in the codebase (ADR-005, PRD §4).
- **ADRs are append-only**: if a locked decision in `docs/adr.md` needs to change, add a new ADR that supersedes it. Never edit or delete an existing accepted ADR. **Exception (decided 2026-08-16): the `**Status:**` line may be back-filled with a factual build-completion note** (e.g. "dibina + verified (date, N/N slices)") when an ADR's work ships, pointing to `docs/progress.md` as the source of truth. This is a build-status fact, not a decision reversal — the ADR's Decision/Rationale/Consequence text stays append-only. Same format every time so the file reads consistently.
- **Knowledge stays `draft` until explicit leader publish** — every creation path (manual, document upload, AI knowledge builder, unanswered-question resolution) must default to draft. Never auto-publish AI-generated content.
- **No direct commits to `main`** — branch per task (`feat/...`/`fix/...`), open a PR, wait for CI to pass, then merge. The GitHub remote (`farresyh/nakhoda`) has existed since ADR-064 (2026-08-18) and this rule is in full effect: `main` auto-deploys to production (Forge + Vercel both wired, live serving real client traffic) the moment a PR merges, so a direct push there ships straight to real client data. Every session since ADR-064 has gone branch → PR → CI (`.github/workflows/ci.yml`) → merge — don't revert to the pre-ADR-064 direct-to-`main` habit some early session history still shows.
- **Public surface minimization** — any bundle/chunk that loads on a pre-auth route (`/signin`, `/forgot-password`, `/reset-password`, or root layout/shared components wrapping them — this covers `console.appnakhoda.com` too, same deployment) may only reference auth endpoints (`login`, `logout`, `me`, `change-password`, `forgot-password`, `reset-password`, `sanctum/csrf-cookie`). Never import another feature module's API client (`leader`, `roleplay`, `faraid`, `platform`, `support`, or anything future) into `AuthContext`, root `layout.tsx`, or any other file reachable from a pre-auth page — it gets bundled into the public chunk and discloses the module's existence/endpoints to anyone who loads the login page, logged in or not (ADR-072).

## Keeping docs current

When you finish a meaningful chunk of work, update `docs/progress.md` (what's now built/verified, what's next) — that's what the next session reads instead of running `git log`/re-deriving state. When a new architectural decision gets made or an old one changes, add an entry to `docs/adr.md` rather than leaving it implicit in a commit message.

Every meaningful feature/fix/maintenance change needs traceable progress and verification; routine implementation under an accepted decision does not automatically need another ADR. Keep code and affected docs in the same reviewed change where practical, distinguish local/CI/merge/deployed/production-verified stages, and update the handoff when pausing. See [the development workflow](docs/development-workflow.md) for document ownership and release approval requirements.
