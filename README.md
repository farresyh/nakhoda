# Nakhoda

An internal AI Knowledge Assistant & Sales Coach for sales-agency leaders — functionally "a personal ChatGPT-style assistant, trained by the leader," grounded strictly on leader-approved knowledge. If it doesn't know, it says so and escalates to the leader; if it knows, it answers. Includes a text-based Sales Role-play trainer where the AI plays a simulated customer.

First target vertical: insurance/takaful agency teams (10–50 agents per leader), built generic/white-label from day one so the same codebase can serve property, MLM, and financial-advisory teams later.

**Before touching anything here, read `docs/progress.md` (where we are), `docs/prd.md` (what to build), and `docs/adr.md` (why it's built this way).** The PRD and ADR were locked in a full pre-scaffold architecture/grilling session — most non-obvious decisions in this codebase have their reasoning recorded there, not left implicit.

## Stack

| App | Tech | Purpose |
| --- | --- | --- |
| `backend/` | Laravel (PHP), PostgreSQL + pgvector, Redis (prod), Cloudflare R2, DeepInfra (transcription) | API-only — auth, knowledge library, document ingestion, RAG retrieval, unanswered-questions workflow, notifications, audit log, Faraid calculator engine (pure-PHP domain layer), platform admin, usage metering. No product UI is served from here. |
| `frontend/` | Next.js (React), Tailwind (TailAdmin-based components) | Single app serving **both** the Agent Portal (chat, role-play, voice recording) and the Leader/Admin Portal (dashboard, knowledge library, settings), plus the Platform Admin console. Calls the LLM provider directly for chat/role-play streaming via the Vercel AI SDK. |

Auth is Laravel Sanctum SPA (httponly cookie + CSRF), reached through a Next.js proxy/rewrite so every browser call is same-origin — see `docs/adr.md` ADR-003 before changing anything auth-related.

LLM completion: DeepSeek (chat/coaching; GPT-4o for role-play turns). Embeddings: OpenAI `text-embedding-3-small`. Transcription: DeepInfra `whisper-large-v3-turbo` (supersedes ADR-040's Groq, see ADR-042). All sit behind a service-layer abstraction per app so the provider can change without touching callers — see ADR-006.

## Status

The original 9-phase MVP is fully built, tested and QA'd (Foundation → Knowledge Library → Document Ingestion → RAG Assistant → Unanswered Questions → Roleplay → Feedback/Dashboard → Settings/Knowledge Builder → QA). On top of that, the commercial-readiness work that followed is also built: usage metering & tier enforcement (ADR-029/032), cross-org knowledge sharing groups (ADR-030/044/045), platform admin panel with subscription tracking (ADR-044), the JW Agency calculators module (ADR-046), and the Obsidian Gold redesign (ADR-047). The **Faraid Calculator** module (Malaysian Islamic inheritance calculator) shipped Release 1A, Release 1B (estate workflow), all follow-up V1 closures, and Release 2 (Munasakhat chained estates + Takharuj consensual settlements, ADR-061). **Faraid is now 100% complete — V1 and Release 2**: ADR-054's 6-item audit is fully closed in code (family tree ADR-056, rule explanations ADR-057), the `VERIFIED_INTERNAL` reviewer workflow shipped as ADR-058 (leader review queue + per-case attestation), the son's-son/son's-daughter (cucu) engine is complete as ADR-059, named-person mode (per-individual heir facts: religion/lineage/alive, whole-case REVIEW_REQUIRED on disputed facts, quick mode unchanged) shipped as ADR-060, and Release 2 (Munasakhat linked cases + Takharuj settlement workflow with the 25/25 golden test gate) shipped as ADR-061. Remaining Faraid items are future slices only: PDF case report/export (ADR-061 #1), Knowledge Centre articles (ADR-049 #10), and Release 3 jurisdiction expansion (state profiles, Akdariyyah behind sign-off, Wasiat Wajibah plugins — all gated on external source verification/sign-off). See `docs/progress.md` for the current exact state. No committed pilot customer exists yet — one informal insurance/takaful contact (FWD Takaful) has confirmed interest in the Knowledge Assistant and Sales Role-play specifically, plus a second prospective client ("JW") in active approach. See `docs/prd.md` §6 and `docs/adr.md` ADR-009 for what that means for how this gets built and demoed.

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
