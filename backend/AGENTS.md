# Backend (Laravel) — Agent Notes

Read root `/AGENTS.md` first (doc read order, non-negotiable rules). This file only adds what's specific to `backend/`.

Laravel is **API-only** — no Blade views for product UI (ADR-001). If you find yourself building a view/controller that renders HTML for the product, stop; that belongs in `frontend/`.

## Commands

- Install: `composer install`
- Migrate + seed: `php artisan migrate --seed`
- Serve: `php artisan serve --port=8000`
- Test: `composer test` (wraps `php artisan test`)
- Format: `vendor/bin/pint`
- Full local dev stack (server + queue + logs): `composer dev`
- Postgres (pgvector): `docker compose up -d` — project name `nakhoda`, port 5433 on host. Don't run a bare `docker compose down` from an unrelated project's `backend/` folder — Compose project-names by directory name and another project on this machine also has a `backend/` dir (see `docs/progress.md`).

## Conventions

- **Tenant isolation**: any model scoped to an organisation uses the `BelongsToOrganization` trait, which wires up the `OrganizationScope` global scope automatically. Don't write manual `->where('organization_id', ...)` filters on new models — add the trait instead.
- **RBAC**: `leader` and `account.active` middleware gate leader-only routes and deactivated accounts respectively.
- **Schema changes**: before adding a new field, check `docs/adr.md` — many fields (`creation_method`, `resolution_answer_text`, `merged_into_id`, `similar_question_count`, `is_official_fact`, etc.) were added beyond the original PRD schema for specific reasons recorded there, across nearly every phase's ADRs (ADR-013 through ADR-016 for early examples; each phase's own grilling-session ADR — ADR-021/022/023/024 — adds more). Don't reintroduce a field that already exists under a different name — including a field that *used to* exist: `content_type` (the original ADR-013 field) was fully converted to the boolean `is_official_fact` by ADR-036 #3, it no longer exists on `knowledge_versions`.
- Embeddings (OpenAI) are called from here; LLM completion (DeepSeek by default per ADR-006, with a per-call-site exception — see ADR-027) is called from `frontend/`, not here — see ADR-004 before adding any chat/completion logic to Laravel.
