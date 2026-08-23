<!-- BEGIN:nextjs-agent-rules -->

# This is NOT the Next.js you know

This version has breaking changes — APIs, conventions, and file structure may all differ from your training data. Read the relevant guide in `node_modules/next/dist/docs/` (resolved from this file's directory; in monorepos the `next` package may not be visible from the repo root) before writing any code. Heed deprecation notices.

This block is written and re-added by `next dev` — verify at `node_modules/next/dist/server/lib/generate-agent-files.js`. Removing it from a diff only re-creates the uncommitted change; committing it with your work keeps the tree clean.

<!-- END:nextjs-agent-rules -->

# Frontend (Next.js) — Agent Notes

Read root `/AGENTS.md` first (doc read order, non-negotiable rules). This file only adds what's specific to `frontend/`.

This one Next.js app serves **both** the Agent Portal and the Leader/Admin Portal (ADR-002) — there is no separate admin app.

## Commands

- Install: `npm install`
- Dev server: `npm run dev` (expects backend at `http://localhost:8000` via `BACKEND_URL` in `.env.local`)
- Build: `npm run build`
- Lint: `npm run lint`

## Conventions

- **UI consistency**: `design-system/MASTER.md` (repo root) is the source of truth for layout shell, breakpoints, spacing/typography roles, radius tiers, and shared component specs (`Button`, `ComponentCard`, `Modal`, `StatCard`, `DataTableContainer`, `PageBreadcrumb`) — read it before adding a new page or picking spacing/radius/typography values ad hoc. Locked via ADR-041 in `docs/adr.md`.
- **Auth**: Laravel Sanctum SPA (httponly cookie + CSRF), reached through `src/proxy.ts`'s rewrite so every browser call is same-origin. Never call the Laravel URL directly from client code — always relative `/api/*` paths (ADR-003).
- **Auth state bugs are already documented** — before touching login/logout/session logic, read ADR-020 in `docs/adr.md`: the optimistic auth check reads the `nakhoda_authed` indicator cookie, not Laravel's session cookie (which exists for every visitor, logged in or not), and redirects after login/logout use hard navigation (`window.location.href`), not `router.push`, because of Next.js Router Cache.
- **UI base**: TailAdmin free components (ADR-011) for layout/table/form/modal/etc. Chat and AI-settings screens are custom-built from those primitives, not copied from the TailAdmin Pro demo — see ADR-011 for the two places the demo's design actively conflicts with Nakhoda's requirements (no LLM-model selector, no "creativity" sliders). Since ADR-076 (2026-08-23), PrimeReact (unstyled mode) is a second primitive layer, coexisting page-by-page — `design-system/MASTER.md` §6 lists which shared components (Button, Toast, form fields, Modal/Drawer, DataTable) are now PrimeReact-backed vs. still plain TailAdmin. Read that before assuming either base for a given component.
- **LLM completion** (chat, role-play, coaching report) is called from here via the Vercel AI SDK, not from Laravel — Laravel only handles retrieval (`/api/retrieve`) and embeddings (ADR-004).
- The `nextjs-agent-rules` block above is auto-managed by `next dev` (regenerated on each run) — don't hand-edit it; add project-specific notes below it instead, as this section does.

