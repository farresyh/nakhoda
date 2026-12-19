# Nakhoda — Deploy Runbook

Consolidates every deploy-time checklist item that was scattered across
`docs/progress.md` session notes into one place. Covers first-time production
provisioning. For DB backup/restore only, see `docs/backup-runbook.md`
(unchanged, still authoritative for that piece).

Use the [current state](progress.md) for the last verified release and rollout flags. The dated infrastructure snapshots below are historical, not proof of current configuration.

Decisions behind every choice here are locked in `docs/adr.md` — this file is
the *how*, not the *why*:
- **ADR-029** — deployment target (Vercel + DigitalOcean + Forge + Managed
  Postgres + Cloudflare R2), usage-metering/tier design.
- **ADR-031** — production readiness audit (caching, indexing, queue,
  observability, security hardening).
- **ADR-040** — R2 staging bucket for recording-analysis uploads, CORS
  requirement.
- **ADR-064** — git workflow (GitHub, trunk-based, CI gate, auto-deploy on
  merge to `main`).

Don't re-derive any of the *why* here — if a step below seems arbitrary, the
ADR it references has the reasoning.

---

## Account setup and recovery links (ADR-111)

- Preflight: confirm the resolved, dedicated transactional mail transport is available
  (not log, array or a composite transport), and the configured frontend URL is the
  HTTPS product origin. Inspect names and origin only, never credentials or link
  query strings. Keep request-query strings out of recovery-route access logs.
- Preserve the normal backup-before-migration gate. Apply the additive user
  session-version column (default zero) before activating new backend code. A busy
  PostgreSQL users table aborts the migration cleanly after five seconds; retry, do
  not remove the guard. Publish the paired frontend and backend. There is no backfill,
  password reset campaign, mass sign-out or change to subscription policy.
- A stale browser may show a blank legacy credential panel briefly; the new backend
  never supplies a password to fill it. Refresh the console, and use the recipient's
  setup/reset link. With a new UI and an old server the UI reports the transition
  without displaying the legacy secret. A link sent before rollout remains usable
  until expiry or replacement. Check public recovery/sign-in pages without creating
  a customer account or sending an unsolicited email.
- A delivery failure does not undo the account or change a working password.
  Correct an address if necessary, then resend after a minute rather than creating
  a duplicate. Do not use a logging mailer as a recovery procedure.
- Keep changed credentials and the session-version column. Prefer a forward fix;
  do not restore an old credential writer/gate that could re-admit invalid sessions,
  nor drop the column once a credential has been replaced.

## Historical deployment snapshot (3 November 2026)

- **Both apps auto-deploy from `main`.** `backend/` is released by Forge (server `1241937`,
  site `3341878`, `nakhoda-yukay4tv.on-forge.com`); `frontend/` by Vercel (team JW Brothers,
  project `nakhoda`). A merge *is* the release — there is no separate promote step.
- **Served domains:** `api.appnakhoda.com` (`/up`), `account.appnakhoda.com` (agent/leader),
  `console.appnakhoda.com` (platform admin; root redirects to `/platform/login`). Anonymous
  `GET …/llm/chat` answers 307 and a `POST` with only the `nakhoda_authed` cookie and no
  `X-Chat-Protocol` answers 409 — that pair is the cheapest post-deploy probe.
- **Timing:** Forge becomes current in about 30 seconds; the Vercel build takes minutes. A
  backend-only change with no schema change needs no maintenance mode and no Vercel pause —
  pausing only adds a site-wide 503.
- **Prove identity, not intent:** hash the changed deployed files against the merge-SHA blobs
  (`git cat-file blob <sha>:<path> | sha256sum` versus `sha256sum` on the server). A Forge
  release id or a commit label is a trigger record, not proof of the bytes. The frontend is
  proved by the `data-dpl-id` in the served HTML.
- **Font-download failure resolved (PR #108, 2026-10-28 UTC+08):** the failed release
  seen on 2026-10-26 downloaded a font during the Vite build. The backend no longer
  configures that remote font; the frontend loads vendored Outfit through
  `next/font/local`. Forge release `81359233` finished at `9761b1a6`; the previous
  session also observed the local font served by the frontend. This removes the font
  dependency, not all build-time network dependencies. The token
  `C:\Users\User\.config\nakhoda\.env` was observed to have **no deploy scope**; do
  not assume an API-triggered retry is available after another kind of build failure.
- **Latest release #109:** `00025433`, Forge `81900099`, Vercel production
  `dpl_H72MjPtC29UBAKYpC8mRydWqdPmW` on both aliases. Three changed backend runtime
  hashes and the served frontend deployment ids match; five main CI jobs passed.
  This changes backup source/snapshot correctness, not the deploy script or schema.
- **Config-cache gotcha:** after changing any env value run
  `cd $FORGE_RELEASE_DIRECTORY/backend && php artisan optimize:clear` (the Forge Commands box
  starts at the repo root). Tell: `Access-Control-Allow-Origin` echoing an old domain, or
  Sentry going quiet.
- **Where the current state lives:** [`docs/progress.md`](progress.md). This runbook is the
  *procedure*; if a claim here disagrees with the state file, the state file wins and this file
  needs fixing.

The 2026-08-18 status narrative that used to open this runbook is now an appendix at the end:
it documents the domain switch, the stale-config-cache bug and the scheduler gap, and its
status claims are history.

---


## 1. Accounts needed before starting

| Account | For | Plan |
|---|---|---|
| GitHub | Git remote, CI (ADR-064) | Free |
| DigitalOcean | Droplet + Managed Postgres | Droplet $24/mo (4GB/2vCPU/80GB) + Managed Postgres $15.15/mo (1GB) |
| Laravel Forge | Deploy automation, queue/scheduler supervisor | Hobby ~$12/mo |
| Vercel | Frontend hosting | Pro (Hobby plan's ToS forbids commercial use — ADR-029 #1) |
| Cloudflare | R2 object storage | Free tier (10GB storage + 1M write-op + 10M read-op/month covers current scale) |
| Sentry | Error tracking | Free tier — **already done**, org `jw-brothers`, projects `nakhoda-backend` + `nakhoda-frontend` |
| Domain registrar | Production domain | Not yet purchased — placeholder `app.nakhoda.com` used throughout this doc, replace with the real one |

**Known cleanup item**: a third Sentry project `nakhoda-backend-ak` exists
(same Laravel platform, empty) — looks like an accidental duplicate from
setup. Not deleted (destructive action, not this runbook's call) — check and
remove manually if confirmed unneeded.

---

## 2. Git & CI setup (ADR-064)

Do this section first — Forge and Vercel both deploy by pulling from a git
remote, so nothing else in this runbook works without it.

1. Create a GitHub repository (decide public/private — founder call, not
   recorded in ADR-064).
2. Push the existing local `main` history to it:
   ```bash
   git remote add origin <repo-url>
   git push -u origin main
   ```
3. Write `.github/workflows/ci.yml` — two jobs, matching ADR-064 #3:
   - **backend**: checkout, setup PHP **8.4** (matches `composer.json`'s
     `php: ^8.4` — bumped from `^8.3` same session this runbook was written,
     since the local dev machine is actually 8.4.23 and `composer.lock`
     had already resolved symfony packages requiring `>=8.4.1`; CI caught
     the mismatch on its first run), `composer install`, `composer test`
     (wraps `php artisan test`).
   - **frontend**: checkout, setup Node, `npm install`, `npx tsc --noEmit`,
     `npm run lint`, `npm run build`.
   - Trigger: `pull_request` targeting `main` (and optionally `push` to
     `main` as a post-merge sanity check).
4. **Branch protection — configured, read back 2026-11-03.** Required contexts are
   `Backend (Laravel)`, `Frontend (Next.js)`, `Recording concurrency (PostgreSQL + Redis)`
   and `Chat completion replay (PostgreSQL)`. Force-push/deletion are off; no required
   reviews; administrators retain an intentional bypass. The old free-tier 403 during
   2026-08-18 provisioning is history, not today's state. Do not infer current policy
   from that old error. The new `Backup snapshot consistency (PostgreSQL)` job passes
   but is **not required yet**; changing that setting needs owner approval.
5. Use a task branch and PR; verify every applicable job on the exact head, obtain owner
   merge approval and remember a merge auto-deploys both apps. Never direct-push main.
   Protection blocks unapproved non-admin paths; the owner/admin bypass means this is
   not an absolutely locked branch. Read the branch API before reporting its state.

---

## 3. Provision infrastructure (ADR-029)

### 3.1 DigitalOcean Droplet — ✅ done (2026-08-18)
- Don't create the droplet manually in the DO console — Forge provisions it
  directly (3.2 below), confirmed the easier path live: one combined "Create
  server" flow rather than create-droplet-then-connect.
- **DO account needs a payment method on file before Forge can provision
  anything** — DO's API rejected the first attempt ("You need to provide a
  payment method before trying to create resources under your account") with
  no earlier warning. Add one at DO → Settings → Billing before starting this
  section if it's a fresh DO account.
- **A DigitalOcean VPC (private network) is a required field** on Forge's
  server-creation form, not optional — not mentioned in Forge's own docs
  copy at the time this was done. Created one named `nakhoda-prod-vpc` in
  the Singapore region inline from the same form (Forge's "Add network" →
  "New private network" modal) — no separate DO-console step needed.
- Result: droplet `nakhoda-prod`, DigitalOcean, **Singapore (SGP1)** region
  (not specified in ADR-029 — chosen live for latency to the target market,
  Malaysian insurance agents; revisit if this ever needs to change), `S-2VCPU-4GB`
  size ($24/mo, matches ADR-029 #1 exactly), Ubuntu 24.04, **Database type:
  None** (explicit — this app uses DO Managed Postgres as a separate service,
  3.3 below, not a local DB engine on the app droplet itself; Forge defaults
  this dropdown to MySQL 8.4, don't leave it there).

### 3.2 Laravel Forge — ✅ done (2026-08-18), site live and deployed (follow-up #7)
- Forge connects to DigitalOcean via **OAuth** ("Login with DigitalOcean"),
  not a manually-pasted API token as this doc originally assumed — simpler
  in practice, DO's own consent screen handles the authorization.
- **PHP version: 8.4**, not 8.3 — `composer.json` requires `^8.4` (see
  section 5's note on why). Set this when creating the server (Forge
  defaults to whatever its latest supported version is — was 8.5 at the time
  this was done — don't leave it there), confirm the Site's PHP version
  matches if Forge lets you pick per-site.
- Server-level billing is separate from the Forge Hobby subscription: DO
  bills the connected DO account directly for droplet usage (hourly,
  prorated), Forge's own fee is for the automation/management layer only.
- GitHub was **already connected** to this Forge account (shown as "GitHub
  farresyh" in the site-creation source-control dropdown, no separate OAuth
  step needed) — likely a side effect of the Forge account itself having
  been created via GitHub sign-in. If a fresh Forge account doesn't show
  this, connect it explicitly first (Forge → Settings → Source Control).
- Created **Site** type **Laravel** (not the generic "PHP" option), repo
  `farresyh/nakhoda`, branch `main` (auto-selected as the default branch).
- **`Connect to database` toggle — turned OFF.** It offers to create/attach
  a *local* database (whatever engine the server has installed), which is
  wrong for this stack (3.1's `Database type: None` — external DO Managed
  Postgres only, 3.3 below). Leaving it on with nothing to select against
  would either error or silently create an unwanted local DB.
- **Root directory: `/backend`** (Advanced settings) — critical, defaults to
  `/` which would treat the *repo* root as the Laravel app root and fail
  immediately (no `artisan`/`composer.json` there, ADR-010's sibling
  `backend/`+`frontend/` layout). Web directory stayed the default
  `/public` (relative to root, so resolves correctly to `backend/public`).
- **Build command — can't be left empty once a frontend package manager is
  selected**, form validation rejects it ("Please fill out this field").
  Restored the default `npm run build` rather than fighting the form — it's
  running Laravel's own unused skeleton Vite config (`resources/js/app.js`,
  `resources/css/app.css`, harmless, ADR-001's "no product UI" refers to
  Blade views/routes, not the skeleton's default scaffold assets) since
  `backend/package.json` genuinely exists and gets installed by the
  `composer.json` `setup` script anyway. Not worth the friction to fully
  strip out for a deploy that isn't blocked by it either way.
- Site domain: left as Forge's auto-generated `nakhoda-yukay4tv.on-forge.com`
  for now — swap for the real API subdomain once the domain is bought (3.6).
- **Push to deploy — ON by default** (this is what ADR-064 #4's "auto-deploy
  on merge" needs; the term in Forge's UI is "Push to deploy", not "Quick
  Deploy" as this doc originally called it). Zero-downtime deployments also
  ON by default, and the `storage` shared-path entry Laravel needs across
  deploys was already pre-populated — neither needed manual setup.
- **Push-deploy webhook gap — fixed (follow-up #7).** Site creation
  originally finished with a red banner "Forge was unable to enable push
  deploy for a site" (GitHub webhook registration failed, likely fallout
  from a GitHub partial outage earlier the same session). Fixed by toggling
  "Push to deploy" off/on in Site → Settings → Deployments, which
  re-triggered registration — confirmed via `gh api repos/farresyh/nakhoda/hooks`
  (`active: true`, `last_response: 200 OK`), not just trusting the Forge UI.
- **First deploy — done, took two attempts (follow-up #7).** First attempt
  failed (`Composer could not find a composer.json file` — the deploy
  script's `cd $FORGE_RELEASE_DIRECTORY` doesn't respect this Root Directory
  setting, that setting only controls the web server document root). Fixed
  by editing the deploy script itself (section 5) to
  `cd $FORGE_RELEASE_DIRECTORY/backend`. Second attempt fully succeeded —
  see the appendix's follow-up #7 entry for full detail. Site is live now,
  confirmed via `/up` → "Application up".

### 3.3 DigitalOcean Managed Postgres — ✅ done (2026-08-18)
- Engine **PostgreSQL v18** (ADR-029 confirmed pgvector supported on 14-18,
  v18 is the current default and fine to use), **Standard Edition**, Basic
  plan, **1GB/1vCPU tier — $15.15/mo total** (shown as $13.00 compute +
  $2.15 storage on DO's current pricing page, which splits them; the total
  matches ADR-029 exactly, don't be thrown by the two-line breakdown).
  Storage autoscaling left ON (default) as a cheap safety net against
  read-only mode if the 10GiB minimum fills up.
- **Region: Singapore (SGP1)**, matching the droplet (3.1) for latency.
- **VPC: `nakhoda-prod-vpc`** — same VPC created for the droplet (3.1),
  auto-selected by DO once that region+VPC combination already exists.
  Puts the droplet and DB on the same private network automatically, no
  extra step needed to enable private connections between them.
- Cluster named `nakhoda-prod-db` (naming convention: `nakhoda-prod` droplet,
  `nakhoda-prod-db` database, `nakhoda-prod-vpc` network — consistent prefix
  makes these three easy to find in DO's resource list later).
- Provisioning took ~5 minutes. **Network Access already restricted** to
  trusted sources — added the `nakhoda-prod` droplet via DO's "Quick select
  Droplets" option (Network Access tab), not a manually-typed IP; DO
  auto-resolves the droplet's addresses for you. No other source is trusted,
  including this admin's own laptop — confirmed live, "database is open to
  all incoming connections" banner replaced with the trusted-sources list
  immediately after saving.
- **Connect via the VPC (private) network, not the public one** — DO's
  cluster Overview page has a toggle between the two; VPC is the default tab
  after "Connect to this database cluster" but double-check it's selected.
  Since the droplet and this DB share `nakhoda-prod-vpc` (3.1), the private
  hostname resolves and is both faster and never touches the public
  internet. Values captured live (password deliberately **not** recorded
  here — get it from DO's dashboard directly, `show` link next to the
  masked password field, when filling in section 4's `.env`):
  - `DB_HOST` = `private-nakhoda-prod-db-do-user-42401401-0.e.db.ondigitalocean.com`
  - `DB_PORT` = `25060`
  - `DB_DATABASE` = `defaultdb`
  - `DB_USERNAME` = `doadmin`
  - `DB_PASSWORD` = *(DO dashboard only, never paste into this file or any
    git-tracked doc)*
- **pgvector — enabled, stale line corrected 2026-08-20.** This previously said
  "not yet enabled — still outstanding"; that's long since resolved — real
  production retrieval queries confirmed choosing the HNSW index (`docs/progress.md`,
  ADR-031 perf-index verification), both extensions are live. Left here only
  as the reference command if a *fresh* database is ever provisioned from
  scratch — run from the `nakhoda-prod` droplet itself (SSH via Forge, or
  since ADR-073, Tailscale — see the SSH-access gotcha further down) or DO's
  own web-based console, since Network Access is locked to the droplet only:
  ```sql
  CREATE EXTENSION IF NOT EXISTS vector;
  CREATE EXTENSION IF NOT EXISTS pg_trgm;
  ```
  Both are required — `pg_trgm` for the `knowledge_items` title search index,
  `vector` for the HNSW embedding index. The ADR-031 index migration
  (`2026_08_09_130000_add_adr031_performance_indexes.php`) creates the actual
  indexes but assumes both extensions already exist; it will fail on a fresh
  DB if this step is skipped.
- Default backup retention (7 days) is fine to start — see
  `docs/backup-runbook.md` for the off-provider weekly `pg_dump` supplement.

---

**Session checkpoint (2026-08-18, follow-up #5)**: Cloudflare R2 (3.4)
checked live and found already provisioned from an earlier dev session —
no action needed there beyond the CORS update once a domain exists. Next
session should continue with **3.5 Vercel**, then **3.6 Domain**, then
section 4's env vars (which unblocks 3.4's CORS + 3.3's pgvector + the first
real Forge `Deploy`).

### 3.4 Cloudflare R2 — ✅ bucket/token already existed (confirmed 2026-08-18), CORS production origin added (follow-up #12)
- **Turns out already done** — not a fresh provisioning step. Bucket
  `nakhoda-recordings` has existed since **2026-08-09** (created during
  ADR-040's recording-analysis dev/build work, before this deploy session),
  with two prefixes already in real use: `receipts/` and
  `recording-analyses/` (single bucket + prefix separation, not the separate
  `nakhoda-receipts` bucket ADR-035 §5's text floated as an example — this is
  the actual implementation, matches this section's "any name" guidance).
  Location: Asia-Pacific (APAC).
- **Account API Token already exists too**: "Nakhoda Recordings", scoped to
  `nakhoda-recordings` only, Object Read & Write, Active since 2026-08-09 —
  exactly the token type/scope this section calls for. Real credentials are
  already sitting in local `backend/.env` (confirmed present, values not
  copied into this doc per this file's own secret-handling rule):
  `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`, `R2_BUCKET=nakhoda-recordings`,
  `R2_ENDPOINT=https://<account_id>.r2.cloudflarestorage.com`. These are the
  values to carry into section 4's Forge `.env` — no need to mint a new
  token, reusing the existing one is fine (small single-environment project,
  no dev/prod credential split decided anywhere).
- **CORS policy — updated 2026-08-18 (follow-up #12)**, now that 3.6's real
  domain exists. Live policy (R2 → bucket → Settings → CORS Policy):
  ```json
  [{"AllowedOrigins": ["http://localhost:3000", "https://account.appnakhoda.com",
     "https://console.appnakhoda.com"], "AllowedMethods": ["PUT"],
    "AllowedHeaders": ["*"], "MaxAgeSeconds": 3600}]
  ```
  `localhost:3000` kept alongside the two prod origins so local dev keeps
  working against the prod bucket (founder's call, not required).
- **Local `backend/.env` still has `FILESYSTEM_DISK=local`**, not `r2` — that
  file is local dev config and does not need to change; it's section 4's
  Forge-side `.env` that must set `FILESYSTEM_DISK=r2` for production.

### 3.5 Vercel — ✅ done, live in production (2026-08-18, follow-up #7)
- **Team: `JW Brothers` (Pro plan) — already existed**, not the personal
  `farresyh's projects` (Hobby) team the account defaults to. Founder
  corrected this mid-import — double check the Vercel Team dropdown shows
  "JW Brothers" (Pro badge) before importing, the default selection is wrong.
  Same org umbrella as the Sentry `jw-brothers` org from the earlier
  observability session.
- Imported `farresyh/nakhoda` via the newer multi-service import UI (Vercel
  now auto-detects both `frontend` (Next.js) and `backend` (mis-detected as
  a deployable Vite service, which it is **not** — that's the Laravel API,
  deployed via Forge, not Vercel). Selected the **Next.js** application
  preset (not "Services") to get the classic single-app import flow, then
  set **Root Directory: `frontend`** explicitly via the Edit button — don't
  leave it on the multi-service detection default, it would try to build the
  Laravel backend as a Vite site.
- Project name `nakhoda`, framework Next.js auto-detected once root
  directory was set correctly.
- **First deploy ran and built** — dependencies installed, `next build`
  completed, deployment URL live. Visiting it showed a 404 at that point —
  *partly* expected (env vars weren't filled in yet), but turned out to
  have a **second, real cause** found later (follow-up #7): the import
  wizard had silently left **Framework Preset on "Other"** instead of
  Next.js despite selecting Next.js during import, so Vercel was building
  the project as a static site (**"No framework detected"**, zero
  serverless functions) — every route would have 404'd regardless of env
  vars. Fixed in Project Settings → Build and Deployment → Framework Preset
  → explicitly select **Next.js** (don't trust the import wizard's earlier
  preset selection to carry through — verify this setting directly after
  any multi-service-wizard import), then redeployed.
- Production branch: `main` (ADR-064 #2/#4 — auto-deploy on merge) — this is
  Vercel's default for a newly imported project, not separately configured.
- Every other branch/PR automatically gets a preview deployment — this is
  ADR-064 #6's free frontend staging layer, no extra config needed.
- **Confirmed live (follow-up #7)**: env vars filled (section 4), Framework
  Preset fixed, redeployed — root `/` at `https://nakhoda-seven.vercel.app`
  correctly redirects to `/signin` and renders the real Agent Portal UI.
  `nakhoda-seven.vercel.app` still works and is still the deployment's
  underlying Vercel-assigned domain — `account.appnakhoda.com`/
  `console.appnakhoda.com` (3.6) were added as additional domains on the
  same project, not a swap. **Follow-up #13: PR #11's merge triggered the
  production redeploy — `BACKEND_URL`'s new value (api.appnakhoda.com) is
  live and the custom domains are what production actually serves.**

### 3.6 Domain — ✅ done (2026-08-18, follow-up #12): `appnakhoda.com` attached, SSL live on all three hostnames
- **Purchased mid-ADR-065-design-lock session (follow-up #11)**, attached
  follow-up #12. Three-way subdomain split (founder's call, not the
  originally-drafted single `app.`/`api.` scheme): **`account.appnakhoda.com`**
  (agent + leader portal), **`console.appnakhoda.com`** (platform admin) —
  both aliases on the *same* Vercel project/Next.js app (the app already
  gates `/platform` by role, so this is a DNS-only alias, zero routing code
  change) — and **`api.appnakhoda.com`** (backend, Forge). Root apex
  (`appnakhoda.com`) deliberately left unattached — reserved for a future
  marketing/landing page that doesn't exist yet, not a gap.
- **Cloudflare DNS records — updated 2026-08-20 (ADR-073), no longer uniformly
  "DNS only".** `account` and `console` CNAME → Vercel's per-domain target
  (`22f9152ea1f0b1f8.vercel-dns-016.com`, fetched live from Vercel's "View
  DNS configuration" panel per domain, not the generic `cname.vercel-dns.com`
  legacy value) **stay DNS only** (grey cloud) — see gotcha below, still
  applies to these two. `api` A → the droplet's public IP (`152.42.162.192`,
  3.1) is **now Proxied** (orange cloud) — ADR-073 network-perimeter
  hardening deliberately put it behind Cloudflare (hide origin IP, edge
  rate-limiting) once the DigitalOcean firewall was locked to Cloudflare's
  published IP ranges on 80/443. SSL/TLS mode is **Full** (not Flexible) —
  confirmed in the dashboard — so Cloudflare↔origin traffic is still
  encrypted with the origin's own cert, not plaintext.
- **Gotcha: Cloudflare's proxy toggle must be off — still true for `account`/
  `console` only.** Cloudflare defaults new records to "Proxied" (orange
  cloud) — leaving that on breaks Vercel's own SSL issuance/verification for
  those two, since Vercel needs to see the real DNS target, not Cloudflare's
  edge IP. Switch those two to "DNS only" (grey cloud) before saving. `api`
  is the deliberate exception now (see above) — Forge's own Let's Encrypt
  cert on the origin was already issued before the ADR-073 proxy flip, so
  this exact failure mode (Forge validating against Cloudflare's edge IP
  instead of the real origin) was never re-tested against a *fresh* `api`
  cert request behind an already-proxied record; if a future rebuild ever
  needs to reissue that cert from scratch, temporarily flip `api` back to
  DNS-only for the HTTP-01 challenge, then re-enable Proxied after.
- **Gotcha: Forge's Let's Encrypt HTTP-01 challenge failed once** with
  `api.appnakhoda.com`'s domain-edit default of "Redirect from www." left
  on — that setting silently adds `www.api.appnakhoda.com` to the
  certificate request, and that subdomain has no DNS record, so the whole
  cert request failed ("We were unable to obtain a LetsEncrypt SSL
  certificate"). Fixed by editing the domain (Forge → Site → Domains →
  domain's "..." menu → Edit) to **"No redirect"** before deleting the
  failed cert and requesting a fresh one — the retry succeeded immediately
  (cert `api.appnakhoda.com` only, no `+1 more`, status **Active**).
- **Vercel**: both `account.appnakhoda.com`/`console.appnakhoda.com` added
  under Project Settings → Domains, both show **"Valid Configuration"**
  (SSL auto-issued once DNS resolved, no separate step).
- Confirms the same Sanctum/cookie mechanism this section's prior text
  already documented still holds with real custom domains: the browser only
  ever talks to the frontend origin (`account.appnakhoda.com` or
  `console.appnakhoda.com`), never the backend domain directly (ADR-003)
  — `SANCTUM_STATEFUL_DOMAINS` just needs both frontend hostnames listed
  (comma-separated), no shared parent domain required.
- **Env vars updated** (section 4): `SANCTUM_STATEFUL_DOMAINS=account.appnakhoda.com,console.appnakhoda.com`,
  `FRONTEND_URL=https://account.appnakhoda.com`, `APP_URL=https://api.appnakhoda.com`
  (Forge), `BACKEND_URL=https://api.appnakhoda.com` (Vercel) — done by the
  founder directly in each dashboard (an auto-mode permission classifier
  blocked the agent's own attempt, likely because `DB_PASSWORD` was
  on-screen in the same Forge editor at the time), agent-verified correct
  afterward via Monaco's in-editor find. R2 CORS updated too (3.4).
- **Vercel redeploy — done (follow-up #13).** The PR #11 merge (ADR-065
  slices 0-3) triggered Vercel's production redeploy; `BACKEND_URL`'s new
  value (api.appnakhoda.com) is now baked in and the custom domains are what
  production serves. A real bug surfaced right after the switch — stale
  production `config:cache` broke login with a 500 — see the appendix's
  follow-up #13 entry for the full root-cause and fix (and the ACAO-header
  tell to watch for).

---

## 4. Environment variables

### 4.1 Backend (`backend/.env` on the Forge site — set via Forge's
Environment tab, never committed)

| Variable | Production value |
|---|---|
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_KEY` | Generate fresh via `php artisan key:generate` on the server — never reuse the local dev key |
| `APP_URL` | `https://api.appnakhoda.com` (3.6, done — was `https://nakhoda-yukay4tv.on-forge.com`) |
| `DB_CONNECTION` | `pgsql` |
| `DB_HOST` | `private-nakhoda-prod-db-do-user-42401401-0.e.db.ondigitalocean.com` (VPC/private hostname, 3.3 — not the public one) |
| `DB_PORT` | `25060` |
| `DB_DATABASE` | `defaultdb` |
| `DB_USERNAME` | `doadmin` |
| `DB_PASSWORD` | From DO dashboard directly (Overview → Connection details → `show`) — never copy this into any git-tracked file, including this one |
| `SANCTUM_STATEFUL_DOMAINS` | `account.appnakhoda.com,console.appnakhoda.com` (3.6, done — comma-separated, both frontend hostnames the browser actually talks to; was `nakhoda-seven.vercel.app`) |
| `FRONTEND_URL` | `https://account.appnakhoda.com` (3.6, done — was `https://nakhoda-seven.vercel.app`) |
| `MAIL_MAILER` | `smtp` (ADR-065 — **done, follow-up #13**: set in Forge with the Plunk SMTP host/port/username/password, see rows below) |
| `MAIL_HOST` | `next-smtp.useplunk.com` |
| `MAIL_PORT` | `2587` (STARTTLS) |
| `MAIL_USERNAME` | `plunk` (always this literal value, not a real username) |
| `MAIL_PASSWORD` | The Plunk project's secret key (Plunk dashboard → Settings → SMTP) — never copy this into any git-tracked file, including this one |
| `MAIL_FROM_ADDRESS` | `accounts@appnakhoda.com` (ADR-065 #4) |
| `DEEPSEEK_API_KEY` | Platform completion key (ADR-006) |
| `OPENAI_API_KEY` | Embeddings |
| `OPENAI_TRANSCRIBE_API_KEY` | **Long-recording transcription — "Analyze a Recording" (ADR-084, OpenAI `gpt-transcribe`, `OpenAiTranscriptionService`).** Required — the feature 503s without it. Can be the same OpenAI account as `OPENAI_API_KEY`; separate var purely for cost-tracking isolation. Supersedes `DEEPINFRA_API_KEY` for this path (2026-08-27). |
| `GROQ_API_KEY` / `DEEPINFRA_API_KEY` | **Dead/dormant** — the previous transcription providers (ADR-040 #2 / ADR-042 / ADR-062), kept as a documented fallback. `DeepInfraTranscriptionService` is still one type-hint away in the job. Not read by any current code path; leave the existing values in place. |
| `R2_ACCESS_KEY_ID`/`R2_SECRET_ACCESS_KEY`/`R2_BUCKET`/`R2_ENDPOINT` | From 3.4 |
| `INTERNAL_API_SECRET` | Generate with `php artisan tinker --execute="echo bin2hex(random_bytes(32));"` — **must exactly match** the frontend's `INTERNAL_API_SECRET` below, or BYOK routing silently fails closed to platform credentials (a BYOK org's completions would silently bill the platform's own key — this bit dev before, see `docs/progress.md` 2026-08-08) |
| `SENTRY_LARAVEL_DSN` | `https://743b303b56c532f0ac2a71de8446b4f1@o4511270505545728.ingest.us.sentry.io/4511927028416512` (nakhoda-backend project — same DSN as local dev, safe to reuse, Sentry separates environments by tag not by DSN) |
| `SENTRY_TRACES_SAMPLE_RATE` | `1.0` for initial launch (low traffic, full trace visibility is cheap at this scale); revisit downward only if Sentry's free-tier transaction quota becomes a constraint |
| `SESSION_DRIVER` | `redis` (ADR-031 B#12 — switch from local dev's `database`) |
| `CACHE_STORE` | `redis` |
| `QUEUE_CONNECTION` | `redis` |
| `REDIS_HOST`/`REDIS_PORT`/`REDIS_PASSWORD` | Forge's auto-installed Redis instance details (localhost on the same droplet, no separate provisioning) |

### 4.2 Frontend (Vercel Project Settings → Environment Variables,
Production scope)

| Variable | Production value |
|---|---|
| `BACKEND_URL` | `https://api.appnakhoda.com` (3.6 — **live since follow-up #13's PR #11 merge redeploy**; was `https://nakhoda-yukay4tv.on-forge.com`) |
| `DEEPSEEK_API_KEY` | Same key as backend's (or a separate one — founder's call on cost-tracking granularity) |
| `OPENAI_ROLEPLAY_API_KEY` | GPT-4o roleplay-turn only (ADR-027) — deliberately separate from any embeddings key |
| `INTERNAL_API_SECRET` | **Must exactly match** backend's value above |
| `OPENAI_TRANSCRIBE_API_KEY` | **Short-clip voice-to-text for the chat mic input (`frontend/src/lib/ai/transcription.ts`, ADR-084, OpenAI `gpt-transcribe`).** Required — the mic input 503s ("Voice transcription isn't configured yet.") without it. Same key value can be used on backend + frontend; own var for cost-tracking isolation. A BYOK org uses its own `byok_openai_api_key_encrypted` instead, routed via `getLlmCredentials()`. |
| `DEEPINFRA_API_KEY` / `GROQ_API_KEY` | **Dead/dormant** — previous short-clip providers (ADR-042 / ADR-040). Kept as a git-revert fallback. Not read by any current code path; leave in place. `DEEPINFRA_API_KEY` was itself missing until 2026-08-19 — see the session note below; **the same "check every deployment target after a provider swap" lesson applies to `OPENAI_TRANSCRIBE_API_KEY` now**. |
| `SENTRY_DSN` / `NEXT_PUBLIC_SENTRY_DSN` | `https://18af69f04f979debf9219833751b8f58@o4511270505545728.ingest.us.sentry.io/4511927035953152` (nakhoda-frontend project, both vars same DSN — server SDK and browser SDK read different var names) |

**Real gap found and fixed (2026-08-19)**: while verifying §10's checklist,
founder reported the chat mic input showing "Voice transcription isn't
configured yet." live in production. Root cause: ADR-042 (2026-08-17) swapped
the frontend's short-clip transcription provider from Groq to DeepInfra in
code (`frontend/src/lib/ai/transcription.ts` reads
`process.env.DEEPINFRA_API_KEY`), but the Vercel production env var was never
migrated — `vercel env ls production` showed the old `GROQ_API_KEY` still
present and `DEEPINFRA_API_KEY` completely absent, so `apiKey` resolved to
`undefined` and the route 503'd every time. This table (§4.2) had the same
stale row and didn't catch it either — worth re-reading against actual code
after any provider swap, not just updating the backend side. **Note this is
a different failure from "Analyze a Recording"'s DeepInfra key** — that's a
separate call site on the *backend* (Forge, `DeepInfraTranscriptionService.php`),
already correctly configured; two apps, two separate env-var sets, easy to
assume one fix covers both. Fixed: founder added `DEEPINFRA_API_KEY` to
Vercel (Production + Preview) via the dashboard, redeployed
(`vercel deploy --prod`), verified live — mic input now transcribes
correctly (`/llm/transcribe` returns real text, no more 503). Old
`GROQ_API_KEY` left in place, dead — see the table row above.

**Optional, not yet needed**: `SENTRY_AUTH_TOKEN`/`SENTRY_ORG`/`SENTRY_PROJECT`
for source-map upload (`next.config.ts`'s `withSentryConfig` call already has
`org`/`project` hardcoded, `silent: true` — source maps just won't upload
until a token is added; stack traces still work, just unminified-source-line
mapping is missing). Add if/when readable prod stack traces become a real
need.

---

**Session checkpoint (2026-08-18, follow-up #6)**: both `.env` files filled
in via Forge/Vercel dashboards (founder pasted API keys/secrets directly —
those fields are off-limits for the agent to type into per its own safety
rules; the agent filled only non-secret config values). Verified line-by-line
after save:
- Backend (Forge): `APP_ENV`/`APP_DEBUG`/`APP_KEY` (fresh, not the local dev
  key)/`APP_URL` ✅. DB_* (VPC host) ✅. DEEPSEEK/OPENAI/GROQ/DEEPINFRA keys ✅
  (match local `.env`). `INTERNAL_API_SECRET` ✅ (confirmed byte-for-byte
  match with local, which also matches Vercel's copy). Sentry DSN ✅.
  `R2_ACCESS_KEY_ID`/`R2_SECRET_ACCESS_KEY`/`R2_BUCKET`/`R2_ENDPOINT` ✅
  (founder pasted, matches local). Three gaps found and fixed this session:
  `SANCTUM_STATEFUL_DOMAINS`/`FRONTEND_URL` were **completely missing** from
  the file (not just blank — never added), added pointing at
  `nakhoda-seven.vercel.app` (3.6's interim domain); `FILESYSTEM_DISK` was
  still `local` (would've silently written recordings to the server's local
  disk instead of R2), changed to `r2`; `SESSION_DRIVER`/`CACHE_STORE`/
  `QUEUE_CONNECTION` were still Forge's skeleton default `database`, not
  `redis` per ADR-031 B#12 — changed to `redis` (Redis itself was already
  present on the droplet, `REDIS_HOST=127.0.0.1` default, just never pointed
  at).
- Frontend (Vercel): all 7 vars confirmed present (`BACKEND_URL`,
  `DEEPSEEK_API_KEY`, `OPENAI_ROLEPLAY_API_KEY`, `INTERNAL_API_SECRET`,
  `GROQ_API_KEY`, `SENTRY_DSN`, `NEXT_PUBLIC_SENTRY_DSN`), Production +
  Preview scope, marked Sensitive (values not re-viewable, founder pasted
  directly).
- **Resolved by follow-up #7 immediately below**: the push-deploy webhook
  retry, `CREATE EXTENSION vector`/`pg_trgm`, and the first real Forge
  `Deploy` were all completed later the same session — see that entry
  rather than treating this bullet as still-open.

**Session checkpoint (2026-08-18, follow-up #7 — first successful production
deploy, both apps live end-to-end)**: completed everything follow-up #6 left
pending.

- **Push-deploy webhook — fixed.** Toggled "Push to deploy" off/on in Site →
  Settings → Deployments, which re-triggered GitHub webhook registration.
  Verified directly via `gh api repos/farresyh/nakhoda/hooks` (not just the
  Forge UI) — webhook `active: true`, `last_response: 200 OK`.
- **pgvector/pg_trgm — created.** Ran via Forge's Commands tab using
  `php artisan tinker --execute="DB::statement('CREATE EXTENSION IF NOT
  EXISTS vector'); DB::statement('CREATE EXTENSION IF NOT EXISTS
  pg_trgm');"` (reads DB credentials from the server's own `.env`, no
  secrets typed by the agent). **Known Forge quirk on this server**: the
  Commands feature's output capture doesn't work for *any* `php artisan`
  command on this site (`No output available` even for a vanilla
  `php artisan about`) — but the Finished/Failed status is reliable (proven
  by a deliberate `which psql` test, which correctly showed **Failed** since
  psql isn't installed). Don't be alarmed by empty command output on this
  server; trust the status badge. Confirmed extensions actually exist
  indirectly — the first real deploy's `2026_08_09_130000_add_adr031_...`
  index migration (needs `vector`/`pg_trgm`) completed without error.
- **Cache/Queues auto-refresh toggles — turned ON** (Site → Environment
  page bottom) — `php artisan config:cache` and queue-restart now fire
  automatically on every future env var save, not just full deploys.
- **First real Forge deploy — failed once, fixed, succeeded.** First
  attempt failed: `Composer could not find a composer.json file in
  .../releases/<id>` — root cause: the Site's **Root Directory** setting
  (3.2, `/backend`) only controls the **web server document root**, it does
  **not** change the **deploy script's** working directory, which starts at
  the raw repository root (`$FORGE_RELEASE_DIRECTORY`). Fixed by changing
  the deploy script's `cd $FORGE_RELEASE_DIRECTORY` to
  `cd $FORGE_RELEASE_DIRECTORY/backend` (Site → Settings → Deployments →
  Deploy script, line 3) — every subsequent command in the script
  (composer, npm, artisan) inherits that `cd` for the rest of the script.
  **Anyone recreating this site from scratch must make this same edit**,
  it's not part of Forge's default script for a sibling-repo layout.
  Second deploy attempt: **fully succeeded** — composer install, npm build,
  `artisan optimize`, `storage:link`, and the full `migrate --force` (every
  pending migration, including the ADR-031 pgvector index) all completed
  clean. Confirmed live: `https://nakhoda-yukay4tv.on-forge.com/up` →
  "Application up".
- **Vercel — Framework Preset was silently wrong.** The newer multi-service
  import wizard (3.5) left **Framework Preset set to "Other"** despite
  selecting "Next.js" during import and despite Root Directory correctly
  being `frontend` — result: Vercel treated the deploy as a static site (**"No
  framework detected"**, 116 static files, zero serverless functions), so
  every route 404'd including `/`. Fixed in Project Settings → Build and
  Deployment → Framework Preset → explicitly select **Next.js**, save, then
  redeploy (env-var-only changes and framework-preset changes both require
  a fresh deploy to take effect — an existing "Ready" deployment does not
  retroactively pick them up). **Check this setting explicitly on any future
  Vercel import via the multi-service wizard** — the wizard's earlier
  "Application Preset: Next.js" selection does not reliably carry through
  to the final Framework Preset field.
- **Confirmed live end-to-end after both fixes**: frontend root `/` at
  `https://nakhoda-seven.vercel.app` correctly redirects to `/signin` and
  renders the real Nakhoda Agent Portal sign-in page (branding, form, no
  errors) — not a 404, not the Laravel skeleton page, not a generic Vercel
  error. Did not attempt to actually sign in (agent-safety rule: never
  enter/submit credentials, even into the app's own login form).
- **Not yet done**: custom domain (3.6, still deliberately deferred), R2
  CORS production origin (blocked on 3.6), Sentry DSNs are in both `.env`s
  but not yet confirmed receiving real events from production traffic,
  queue worker daemon / scheduler not yet configured on Forge (section 6).
- **Real gap found and closed the same session (see section 7)**: production
  has zero seeded accounts, not even a platform admin — `migrate --force`
  only creates schema. `php artisan platform:create-admin` (ADR-044 #13)
  must be run once, by the founder (it takes a password argument, off-limits
  for the agent to type), before anyone can log in at all.

## 5. Forge deploy script

Forge's Site → Deploy Script — replace the default with (or append). Forge
pre-populates this editor with the correct `cd` path for whatever the
**Site's primary domain** is set to — as of this session that's still the
auto-generated `nakhoda-yukay4tv.on-forge.com` from 3.2 (`api.appnakhoda.com`
was added as a *custom domain*, 3.6, but never explicitly set as primary via
the domain's "..." menu → "Set as primary") — not the placeholder
`api.app.nakhoda.com` below. Check the existing default script's first line
rather than pasting this verbatim; it'll change if/when someone sets the
custom domain as primary:

```bash
cd /home/forge/api.app.nakhoda.com
git pull origin main

composer install --optimize-autoloader --no-dev

( flock -w 10 9 || exit 1
    echo 'Restarting FPM...'; sudo -S service $FORGE_PHP_FPM reload ) 9>/tmp/fpmlock

php artisan migrate --force
php artisan route:cache
php artisan config:cache
php artisan queue:restart
```

- `route:cache`/`config:cache` + `--optimize-autoloader --no-dev` — ADR-031
  B#6.
- `queue:restart` — picks up new code in already-running queue workers
  (Laravel workers cache the booted app in memory, won't see a deploy
  otherwise).
- `migrate --force` — runs the ADR-031 index migration + any future ones
  automatically on every deploy, including the R2 CORS/pgvector prerequisites
  from 3.3/3.4 which must already be in place before the *first* deploy.

---

## 6. Server-side one-time setup (Forge dashboard, not code)

**Done 2026-08-18 (follow-up #8) — this section's original text (below,
struck through in spirit not in markdown) assumed an older Forge UI. The
current Forge dashboard (as of this session) has neither a Site → Queue tab
nor an auto-added scheduler cron — both live under the Site's
**Overview**/**Processes** page as **Background processes** and
**Scheduler**, and neither exists until you add/enable it yourself. Real
steps that worked, live:**

1. **`ffmpeg` — installed.** The site's **Commands** tab (Site → Commands)
   runs as the `forge` user with **no sudo access** — `sudo apt-get install`
   there fails with `sudo: a password is required`, every time, not a flake.
   Root-level one-off commands aren't exposed directly anywhere in the
   dashboard, but the **server-level Scheduled jobs** feature (Server →
   Processes → Scheduler, *not* the site-level one) accepts an arbitrary
   `user` field including `root` (proven by the pre-existing Forge-created
   "Update Composer"/"Remove unused packages" jobs, both `root`-owned) — and
   critically there's **no "once" frequency option**, only Every
   minute/Hourly/Nightly/Weekly/Monthly/On reboot/Custom. Worked around by
   creating a `root`-owned job on **Every minute** (`apt-get update &&
   apt-get install -y ffmpeg`), letting it fire once, confirming via
   "Show output" (`ffmpeg is already the newest version (7:6.1.1-3ubuntu5)`),
   then **deleting the job immediately** so it doesn't keep re-running
   every minute forever (harmless once installed — apt no-ops on an
   already-satisfied package — but wasteful and pollutes activity logs).
   **Anyone recreating this site**: this Forge-UI root-scheduled-job trick
   was the only option at the time (no SSH terminal exposed in the Forge
   UI, site Commands tab is forge-user-only) — **superseded 2026-08-20 by
   ADR-073**, which added a real root SSH key + Tailscale to `nakhoda-prod`.
   A real `ssh root@<tailscale-ip>` (or the DO Web Console, if Tailscale
   isn't set up yet) is simpler for one-off root commands now; keep this
   trick in mind only as a fallback if that access is ever lost.
2. **Queue worker — created.** Site → Processes (or Overview) →
   **Background processes** → "+" → **Queue worker** tab (pre-templated,
   not the generic "Custom" tab) → `connection: redis`, **`processes: 3`**
   (ADR-031 B#9's 2-3 range). Preview showed the exact command before
   creating: `php artisan queue:work redis --sleep=3`. Status went
   Installing → **Running** within ~10s. Named "Queue Worker" for a legible
   dashboard label.
3. **Scheduler — enabled.** Site → Overview → right-hand **Laravel** panel
   has a **Scheduler** toggle (off by default) — clicking it opens a "Start
   Laravel scheduler" confirmation dialog, confirming adds the
   `* * * * * php artisan schedule:run` cron entry automatically (**no
   manual cron editing needed**, unlike the ffmpeg workaround above — this
   is the one part of this section that *does* have a real one-click
   button). Confirmed installed both on the site's own Scheduled jobs list
   and the server-level one (labeled "Laravel Scheduler", `forge`-owned,
   Every minute, Installed). Drives `SweepStuckMessages` (every 5 min) and
   `ExpireTrials` (daily) from `routes/console.php`.

   **Correction (2026-08-19, follow-up #25): despite showing "Installed" here at
   initial setup, the actual `/etc/crontab` entry never got written** — section
   10's checklist found `schedule:list` correctly listed all registered tasks
   but nothing was invoking `schedule:run` at all, so none of them (including
   the weekly `backup:database` added later) had ever fired in production.
   Re-created via **Server → Scheduler → New Scheduled Job** (a different path
   than the site-level toggle described above) and confirmed firing via
   `/etc/crontab` + the job's own log — see section 10 for the full story and
   the "don't trust the dashboard 'Installed' badge alone, check
   `/etc/crontab` directly" gotcha. Re-verified still firing 2026-08-19
   (follow-up #30, backlog audit): `messages:sweep-stuck` had run 41 seconds
   before the check.
4. **SSL** — ✅ done (follow-up #12, 3.6): `api.appnakhoda.com`'s Let's
   Encrypt cert is Active. The `.on-forge.com` domain (3.2) already had its
   own free auto-provisioned cert regardless.
5. Redis, OPcache, Nginx reverse proxy, HTTP/2 — all automatic on any fresh
   Forge-provisioned server (ADR-031 A#1/#2/#3/#5), nothing to configure,
   just don't skip verifying they're actually on after first provision.

---

## 7. One-time seed / data setup

**Real gap found 2026-08-18 (follow-up #7), do this first — production has
zero accounts, not even a platform admin.** `migrate --force` only creates
schema; nothing seeds an actual `platform_admin` user. Bootstrap the first
one via console command (ADR-044 #13 — chicken-egg: the admin panel can't
create the first admin since nobody with that role can log in yet):

```bash
php artisan platform:create-admin "Founder Name" founder@example.com "a-real-password"
```

**Founder must run this, not the agent** — it takes a real password as a
plain CLI argument, which the agent is hard-blocked from ever typing (same
rule that kept it out of the `.env` secret fields in section 4). Run via
Forge → Site → Commands tab. Only needed once; a second admin (if ever
needed) is bootstrapped the same way, not through a UI screen (no
multi-admin management screen exists for MVP).

Then, before enabling Faraid for any real org:

```bash
php artisan db:seed --class=FaraidRuleSourceSeeder
```

Idempotent (`updateOrCreate` keyed on `title`) — safe to re-run if unsure
whether it already ran. Deliberately not part of `DatabaseSeeder` (that's
local-dev-only fixtures) or the deploy script above (a one-time content seed,
not a schema migration) — run it manually once per environment.

**Done 2026-08-18 (follow-up #9)** — ran via Site → Commands tab (agent-safe,
no secrets involved): `php artisan db:seed --class=FaraidRuleSourceSeeder
--force` (`--force` needed since `APP_ENV=production`). Output: `Seeded 16
Faraid rule sources (PRD-faraid.md §38)`. This is the governance/citation
register (MAIS/JAKIM/Mufti WP source names shown in the "Mengapa bahagian
ini?" explanation popup, ADR-057) — not the calculation logic itself, which
is hardcoded PHP (`SelangorMaisSyafiiV1` rule profile) and needs no seed.

**Platform admin bootstrap — done (2026-08-18, follow-up #10).** Founder ran
`php artisan platform:create-admin` directly via the Commands tab (password
typed by founder, not the agent) and **confirmed logging into `/platform`
successfully** — production now has its first real account, and this doubles
as a live confirmation of section 10's "Login works" checklist item
(`SANCTUM_STATEFUL_DOMAINS` mismatch would have surfaced as a 401 loop here).
Section 7 is now fully closed — nothing left in this section.

---

## 8. Backups

Covered in full by `docs/backup-runbook.md` — DO Managed Postgres's built-in
daily backup (7-day retention, already included in the DB plan price) is the
day-of recovery path; the weekly `pg_dump`-to-R2 cron script in that doc is
the off-provider disaster-recovery copy. Nothing to add here — just don't
forget to actually set up that weekly cron on the droplet, it's a manual
step, not automatic.

---

## 9. Observability (Sentry)

Already built and wired in code (both apps) — DSNs are real, not
placeholders, listed in section 4 above. The only remaining step is entering
those same DSN values into Forge's/Vercel's environment variable dashboards
(section 4) — nothing else to install or configure. Forge's own built-in
server monitoring (CPU/disk/deploy-fail alerts) is free and on by default,
no setup needed beyond having a Forge account.

---

## 10. Post-deploy verification checklist

Run through this live against the real production URLs before calling the
deploy done — don't just trust that every step above was followed correctly:

- [x] Login works (Sanctum SPA cookie auth across the real domain — this is
      where a `SANCTUM_STATEFUL_DOMAINS` mismatch would surface as a silent
      401 loop, ADR-020). **Confirmed 2026-08-18 (follow-up #10)** — founder
      logged into `/platform` with the newly-bootstrapped platform admin
      account, no 401 loop. **Re-confirmed on the custom domains
      (follow-up #13)** after the PR #11 redeploy — a stale production
      `config:cache` broke login with a 500 first; cleared via
      `cd $FORGE_RELEASE_DIRECTORY/backend && php artisan optimize:clear`
      (the appendix's follow-up #13 has the full story).
- [x] Console subdomain root redirect (follow-up #13): `console.appnakhoda.com/`
      lands on `/platform/login` (host-aware proxy rule). **Confirmed live
      (follow-up #16, PR #12 merge)**.
- [x] A chat completion round-trip works end-to-end (tests `DEEPSEEK_API_KEY`
      + retrieval + R2-independent path). **Confirmed** (2026-08-19, founder).
- [x] Upload a recording end-to-end (tests R2 credentials + CORS +
      `ffmpeg` + Groq/DeepInfra transcription — the path most likely to have
      a missed step, since it touches the most section-3/6 items at once).
      **Confirmed live (2026-08-19)** — uploaded a real test `.mp3` via
      `account.appnakhoda.com` (org 1), transcription + coaching analysis
      both completed correctly end-to-end. Note: two earlier attempts on the
      same org from 2026-08-18 (`RecordingAnalysis` id 2, 3) failed with a
      DeepInfra `401 User is not authorized to access this resource`
      (`DeepInfraTranscriptionService.php:131`, see `storage/logs/laravel.log`
      around `11:47`/`11:58` that day) sandwiched between two successful runs
      (id 1, id 4) — a transient DeepInfra-side auth/quota blip, not a
      standing misconfiguration (key works before and after). Founder's call:
      leave the two failed rows as-is, don't dig further unless it recurs.
- [x] Trigger BYOK routing on a test org with `llm_mode=byok` set, confirm it
      actually uses the org's own key rather than silently falling back to
      platform credentials (confirms `INTERNAL_API_SECRET` matches on both
      sides). **Already verified in an earlier session** (founder recalled
      it passing) — not re-run here.
- [x] Force a test exception (e.g. a deliberately-broken tinker call) and
      confirm it shows up in both Sentry projects within a minute or two.
      **Confirmed** (2026-08-19) — fired a test exception via `tinker`
      (`report()` on a throwaway `Exception`), founder confirmed it landed
      in the Sentry dashboard.
- [x] Confirm the queue worker is actually processing jobs (Forge Queue tab
      shows active workers, not just configured-but-stopped). **Confirmed**
      (2026-08-19) — `supervisorctl status` on `nakhoda-prod` showed all 3
      `queue:work` processes `RUNNING`.
- [x] Confirm `schedule:run` is firing (check `SweepStuckMessages` logs after
      5+ minutes, or `php artisan schedule:list` on the server). **Real gap
      found and fixed (2026-08-19)**: no scheduler cron existed on the server
      at all — `php artisan schedule:list` correctly showed the 3 registered
      tasks (`messages:sweep-stuck` /5min, `platform:expire-trials` daily,
      `backup:database` weekly) but nothing was ever invoking
      `schedule:run`, so **none of the three had ever fired in production**
      (including the weekly DB backup). Root cause: the Forge "Scheduler"
      job was simply never created after the section 6 server setup —
      it's a separate dashboard feature from the background-process/daemon
      list, easy to miss. Fixed via Forge dashboard → Site → Scheduler →
      New Scheduled Job (`artisan schedule:run`, every minute, user
      `forge`) — this writes to `/etc/crontab` (system-wide, run-as `forge`),
      **not** the `forge` user's own crontab (`crontab -l` as `forge` will
      correctly show "no crontab" even when this is configured — don't use
      that command to check it, read `/etc/crontab` instead). Verified live:
      `messages:sweep-stuck` fired on schedule 1 minute after setup
      (`/home/forge/.forge/scheduled-*.log`).

      **Re-verified 2026-08-19 (follow-up #30, backlog audit)**: cron entry
      still present in `/etc/crontab`, still firing (`messages:sweep-stuck`
      ran 41s before the check). `backup:database`'s first-ever *automated*
      run is still pending — `schedule:list` shows it next due
      **2026-08-23 03:00** (the auto-fire itself was still unobserved as of
      this check, only the wiring). Whoever checks next: confirm a dump
      landed in `nakhoda-recordings/backups/` on R2 dated 2026-08-23 with no
      manual trigger behind it — that's what actually closes this line.
- [x] Run `php artisan db:seed --class=FaraidRuleSourceSeeder` (section 7) if
      Faraid will be used by the first real org. **Done (follow-up #9)** —
      16 sources seeded.

---

## 11. Deliberately deferred (not gaps — decided out of scope, ADR-031 C)

Don't add these reflexively if traffic grows — they're each real work with a
specific trigger condition, not a default next step:

- **Load balancing** — needs >1 server; revisit only on a genuine
  horizontal-scale signal.
- **Read-write DB splitting** — needs much higher write volume than this
  scale produces.
- **DB connection pooling (PgBouncer)** — watch-metric approach: only add if
  DO Managed Postgres actually starts throwing connection-limit errors.

Also out of this runbook's scope entirely: RM pricing numbers (ADR-029's
Consequence deliberately keeps them out of `adr.md`, they're a business
decision tracked in `docs/progress.md` instead) and the quota-per-tier
numbers in ADR-029 #12 (marked there as unvalidated against real pilot data
— adjust after the first real client's usage comes in, don't treat the
current 300/400/500 message figures as final).


## Appendix — status as of 2026-08-18 (historical; superseded by later deployment records)

Kept for the two gotchas it documents (the stale config cache and the never-created Scheduler
job). Its status claims are history; do not read them as current.


## 0. Current status (2026-08-18, follow-up #13 — current truth, supersedes
the narrative below it in this section)

**Both apps are live in production on the real custom domains — actually
serving from them now, not just configured.** Backend `https://api.appnakhoda.com`
(`/up` → "Application up"). Frontend `account.appnakhoda.com` (agent/leader)
and `console.appnakhoda.com` (platform admin) — same Next.js app, two DNS
aliases; **root `/` on the console domain now redirects to `/platform/login`**
(host-aware proxy change, follow-up #13; product domain root keeps routing
to the product side). The merge of PR #11 (ADR-065 slices 0-3) triggered the
long-deferred Vercel + Forge redeploy — `BACKEND_URL=https://api.appnakhoda.com`
is live, custom domains are what production serves. Login confirmed working
on the new domains — see the config-cache gotcha below, which was the only
real blocker found live.

**One real production bug found + fixed (follow-up #13)**: login 500'd with
`{"message":"Server Error"}` after the domain switch. Root cause: **stale
`config:cache` in production** — the cached config still held the *old*
`FRONTEND_URL`/domain values even though Forge's `.env` was correct (the
proven tell: `Access-Control-Allow-Origin` on every backend response echoed
`https://nakhoda-seven.vercel.app`, which fruitcake's CORS middleware sets
from `config('cors.allowed_origins')[0]` = the cached `FRONTEND_URL`). Sentry
stayed silent for the same reason — the stale cache broke config reads at a
point outside the request lifecycle. Fixed by running
`cd $FORGE_RELEASE_DIRECTORY/backend && php artisan optimize:clear` via the
Site → Commands tab (**note the `cd` — the Commands tab starts at the repo
root, same trap as the deploy script in follow-up #7**; the first bare
`optimize:clear` run silently did nothing) + re-saving the env in Forge. If
the ACAO header ever regresses to an old domain, the config cache is stale
again.

**Section 10 is now fully checked off (2026-08-19)** — see that section for
the detail on each item, including a real gap found and fixed (the Forge
Scheduler job had never been created, so `schedule:run` had never fired in
production — no stuck-message sweep, no trial auto-expiry, no weekly DB
backup — until this session added it via Forge dashboard → Scheduler).
**Still outstanding**: the weekly off-provider backup cron
(`docs/backup-runbook.md` section 8 — still not set up; note this is
separate from — and now unblocked by — the in-app `backup:database`
schedule fixed above). **Credential email — verified (follow-up #16)**: a
disposable test org created in production received the
`accounts@appnakhoda.com` email with the temp password (real inbox, not
spam), and the force-change flow worked live — slice-4 of ADR-065 is closed.
**Section 6 (server one-time setup — ffmpeg, queue worker, scheduler, SSL) is
done, see follow-up #8/#12 in that section** (the *daemon*/queue-worker part
was done then; the *Scheduler* job specifically was the gap closed above —
two different Forge features, easy to conflate).

<details>
<summary>Superseded narrative (kept for the gotchas it documents, not for
its status claims — read follow-up #13 above for current truth)</summary>

**Follow-up #12's truth**: both apps were live but *configured* on the custom
domains while still actually serving from the default domains pending the
redeploy. The redeploy has since happened (follow-up #13, PR #11 merge) —
don't treat this paragraph's "not yet triggered" as still true.

Section 2 (git/CI) fully done — see `docs/progress.md`'s 2026-08-18 entries.
Section 3.1/3.2 done: DO account created (payment method added), Forge
Hobby subscribed, DO↔Forge connected via OAuth, droplet `nakhoda-prod` live
(Singapore, 4GB/2vCPU/80GB, PHP 8.4, no local DB), Site
`nakhoda-yukay4tv.on-forge.com` created and pointed at `farresyh/nakhoda:main`
(root `/backend`) — repo cloned, composer + npm dependencies installed. See
3.1/3.2 below for exact steps and four undocumented gotchas hit live (DO
payment-method prerequisite, required VPC field, build-command validation,
root-directory default trap).

Section 3.3 (Managed Postgres) done: cluster `nakhoda-prod-db` live
(PostgreSQL 18, Singapore, same `nakhoda-prod-vpc` as the droplet, $15.15/mo
— matches ADR-029 exactly), Network Access restricted to the `nakhoda-prod`
droplet only. Connection values (non-secret ones) recorded in 3.3/4.1 below.

Sentry is also already done — installed and wired in both apps (backend
`sentry/sentry-laravel`, frontend `@sentry/nextjs`).

</details>


### Manual subscription service periods (ADR-121)

1. **Release code with enrollment off.** Preserve the existing successful pre-migration backup gate (`backup:pre-migration || exit 1`). Install the empty `subscription_payment_effects` table **before** serving code that reads it, including the expiry preview; do not backfill. Deploy/reload all billing writers and schedulers before enrolling anyone. Old frontend remains compatible; a new Console does not promise date-based behavior when the old API omits the capability. Do not enable paid expiry as part of this release.
2. **Separate, explicitly approved adoption.** With `BILLING_SERVICE_PERIOD_ENROLLMENT` false the scheduler has no work on untouched organizations. Confirm the backup, schema, scheduler heartbeat/single-server locks and `php artisan platform:apply-subscription-periods` (dry run). Only then, following approval, enable enrollment and refresh application configuration on every writer. The flag enrolls subsequent billing writes; it does not sweep existing organizations or repair older entries. Turning it off afterwards pauses new enrollment, **not** already-managed agencies or promised renewals.
3. **Check service, not just the receipt.** A future entry should say `Tier scheduled`, with today's tier and limits unchanged. On the first available minute in the Malaysia service window, `Tier applied` should appear. A missed entire period is `History only`; never grant expired service retroactively. Process up to 100 due receipts per minute; sustained full batches or a missing heartbeat need operator attention, not an assumption that midnight succeeded. Audit the independent paid-expiry preview before changing its separate switch.
4. **Recovery.** The dry run shows due candidate count (capped at 100). Busy organizations retry on a subsequent tick. Warnings `subscription_period.review_required` carry the payment ID; `Tier needs review` means the tier was not applied. Review the receipt, dates, custom quotas and billing state first. Correct them knowingly in the Console; to retry the original after manual resolution, dry-run `php artisan platform:apply-subscription-periods --retry-payment=ID` before running it with `--apply`. Do not override a manual account suspension.
5. **Rollback.** Before enrollment and with the state table empty, the migration is reversible. After adoption, pause new enrollment, keep the compatible writers/scheduler servicing already-managed agencies and forward-fix. Do not roll back to an app version that immediately applies all recorded payments, run mixed-version billing writers, or drop existing effect history. The down migration refuses to discard it.

Independent scheduler alerting: [probe contract, rollout and isolated drill](scheduler-heartbeat-runbook.md). Code is inert with no dedicated monitor token; testing the local receiver does not configure a production alert channel.

## Individual leader ACP enrollment (ADR-122)

1. This release grants nobody by itself. Require the normal successful pre-migration backup, then migrate the empty decision table before serving the new API. Confirm the production backend and both frontend portals serve the same approved release before enrolling.
2. Reconcile the authorized sharing-group roster against the expected named leaders immediately before granting. Exclude anyone already covered by organization-wide ACP; if identities, membership or count differ, stop rather than enrolling a replacement. Do not publish the roster or identifiers to GitHub. A future member does not inherit a decision.
3. In Console → Organizations → the named organization → Users, verify the exact account and use **Grant individual ACP**. Repeat only for the approved accounts. Do not turn on either organization module or modify roles, credentials, subscriptions or suspension. Each update is independently idempotent, audit-stamped and revocable. Treat a stale revision/group conflict as a reason to reload and verify, not as permission to overwrite.
4. Reconcile recorded decisions separately from effective access. Inactive organizations/accounts and pending setup remain restricted. Confirm original organization-wide settings and unrelated users are unchanged without signing in as customers. A returning leader may need to reload the portal for a fresh profile.
5. To undo a grant, **Revoke individual ACP** for the same account; keep its audit record. If a code rollback is necessary, return to the prior app build and retain the additive table. Do not restore an old production database to remove individual grants.
