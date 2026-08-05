# Nakhoda — Progress

Read this first in a new session, then `prd.md` (what to build) and `adr.md` (why it's built this way). This file only tracks *where we are* — it does not repeat spec or rationale that already lives in those two files.

## Status: Phase 1 (Foundation) — complete, verified end-to-end

All 9 phases are specced in `prd.md` §15. Phase 1 is the only one built so far.

**What exists and works, verified via real browser testing (not just curl/unit-level):**
- PostgreSQL + pgvector running via Docker (`backend/docker-compose.yml`, project name `nakhoda` — explicitly isolated, see note below).
- Laravel API (`backend/`): Sanctum SPA auth, `organizations`/`users`/`products`/`knowledge_categories` migrations, `BelongsToOrganization` trait + `OrganizationScope` global scope enforcing tenant isolation automatically on any model that uses it, RBAC middleware (`leader`, `account.active`), `AgentController` (USER-1..USER-5 basics), demo seeder.
- Next.js frontend (`frontend/`, TailAdmin free base): proxy/rewrite to Laravel, real `AuthContext` + API client, working sign-in/sign-out end-to-end, route protection via `proxy.ts`.
- Two real bugs found and fixed via manual browser testing, recorded as **ADR-020** — read it before touching anything auth-related: (1) the optimistic auth check was reading Laravel's session cookie, which exists for every visitor whether logged in or not; (2) `router.push()` after login/logout was unreliable because of Next.js Router Cache, fixed with hard navigation.

**Local dev environment (as of end of Phase 1):**
- Postgres container: `cd backend && docker compose up -d` (port 5433 on host, project name `nakhoda` — do not run bare `docker compose down` from a shell whose cwd is some *other* project's `backend/` folder; Compose defaults its project name to the directory name, and another unrelated project on this machine also has a `backend/` folder).
- Backend: `cd backend && php artisan serve --port=8000`
- Frontend: `cd frontend && npm run dev` (expects backend at `http://localhost:8000` via `BACKEND_URL` in `.env.local`)
- Seeded demo login: `leader@nakhoda.test` / `password` (organization "Demo Insurance Agency", vertical `insurance`), plus 3 agents (`agent.ali@nakhoda.test` etc., same password) — see `backend/database/seeders/DatabaseSeeder.php`.
- `.env` (backend) and `.env.local` (frontend) are gitignored, as they should be — a fresh clone must copy `.env.example`/`.env.local.example`, run `php artisan key:generate`, run `docker compose up -d`, then `php artisan migrate --seed`.

## Next up: Phase 2 — Knowledge Library

Per `prd.md` §15 and the original phase-by-phase breakdown discussed with the founder: `knowledge_items`/`knowledge_versions` CRUD, draft/published/archived lifecycle, version history, audit log, org-isolation policy (reuse `BelongsToOrganization`/`OrganizationScope` from Phase 1 — don't rebuild tenant scoping per-model). Remember the `content_type` field (ADR-013) and `creation_method` field (ADR-015) belong on `knowledge_versions` even though Phase 2 alone doesn't consume them yet — they're needed by Phase 4 (KNOW-12) and Phase 8 (BUILD-9) respectively, and are cheap to add now, expensive to retrofit once real knowledge data exists.

## Open items not yet decided (don't assume these are resolved)

- No committed pilot customer as of Phase 1 (`prd.md` §6, `adr.md` ADR-009) — this hasn't changed just because building has started.
- LLM/embedding API keys (`DEEPSEEK_API_KEY`, `OPENAI_API_KEY` in `backend/.env`) are empty placeholders — not needed until Phase 4, not yet obtained.
- Hosting for either app is still undecided (`prd.md` §16) — not blocking, per ADR-003's proxy approach.
- Git: this repo was initialized and first-committed at the end of the Phase 1 session. No remote configured yet.
