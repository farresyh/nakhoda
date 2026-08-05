# Nakhoda

An internal AI Knowledge Assistant & Sales Coach for sales-agency leaders — functionally "a personal ChatGPT-style assistant, trained by the leader," grounded strictly on leader-approved knowledge. If it doesn't know, it says so and escalates to the leader; if it knows, it answers. Includes a text-based Sales Role-play trainer where the AI plays a simulated customer.

First target vertical: insurance/takaful agency teams (10–50 agents per leader), built generic/white-label from day one so the same codebase can serve property, MLM, and financial-advisory teams later.

**Before touching anything here, read `docs/progress.md` (where we are), `docs/prd.md` (what to build), and `docs/adr.md` (why it's built this way).** The PRD and ADR were locked in a full pre-scaffold architecture/grilling session — most non-obvious decisions in this codebase have their reasoning recorded there, not left implicit.

## Stack

| App | Tech | Purpose |
| --- | --- | --- |
| `backend/` | Laravel (PHP), PostgreSQL + pgvector | API-only — auth, knowledge library, document ingestion, RAG retrieval, unanswered-questions workflow, notifications, audit log. No product UI is served from here. |
| `frontend/` | Next.js (React), Tailwind (TailAdmin-based components) | Single app serving **both** the Agent Portal (chat, role-play) and the Leader/Admin Portal (dashboard, knowledge library, settings). Calls the LLM provider directly for chat/role-play streaming via the Vercel AI SDK. |

Auth is Laravel Sanctum SPA (httponly cookie + CSRF), reached through a Next.js proxy/rewrite so every browser call is same-origin — see `docs/adr.md` ADR-003 before changing anything auth-related.

LLM completion: DeepSeek. Embeddings: OpenAI `text-embedding-3-small`. Both sit behind a service-layer abstraction per app so the provider can change without touching callers — see ADR-006.

## Status

Phase 1 (Foundation: auth, organizations, products, categories, RBAC) is built and verified end-to-end. Phases 2–9 are specced but not built. See `docs/progress.md` for current state and what's next. No committed pilot customer exists yet — one informal insurance/takaful contact has confirmed interest in the Knowledge Assistant and Sales Role-play specifically, but has not committed. See `docs/prd.md` §6 and `docs/adr.md` ADR-009 for what that means for how this gets built and demoed.

## Getting started

```bash
# Postgres (once, or after a machine restart)
cd backend
docker compose up -d

# Backend
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed
php artisan serve --port=8000

# Frontend (separate terminal)
cd frontend
npm install
cp .env.local.example .env.local   # points BACKEND_URL at http://localhost:8000
npm run dev
```

Seeded demo login: `leader@nakhoda.test` / `password` — see `docs/progress.md` for the full seeded account list.

## Documentation map

- `docs/progress.md` — current state: what's built and verified, what's next, open items. Read this first in any new session.
- `docs/prd.md` — full functional spec: goals, scope, functional requirements by area, RAG/retrieval design, role-play design, cost model, the 9-phase implementation plan, open questions.
- `docs/adr.md` — architecture decision records: why Postgres over MySQL, why DeepSeek, why cookie+proxy auth over bearer/subdomain, why the query gatekeeper exists, and every schema field added beyond the original PRD draft. Add a new ADR (don't edit an old one) if a locked decision changes.
