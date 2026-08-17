# Nakhoda — Deploy Runbook

Consolidates every deploy-time checklist item that was scattered across
`docs/progress.md` session notes into one place. Covers first-time production
provisioning. For DB backup/restore only, see `docs/backup-runbook.md`
(unchanged, still authoritative for that piece).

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

## 0. Current status (2026-08-18)

**Section 2 (git/CI) fully done** — see `docs/progress.md`'s 2026-08-18
entries. **Section 3.1/3.2 done**: DO account created (payment method
added), Forge Hobby subscribed, DO↔Forge connected via OAuth, droplet
`nakhoda-prod` live (Singapore, 4GB/2vCPU/80GB, PHP 8.4, no local DB), Site
`nakhoda-yukay4tv.on-forge.com` created and pointed at `farresyh/nakhoda:main`
(root `/backend`) — repo cloned, composer + npm dependencies installed. See
3.1/3.2 below for exact steps and four undocumented gotchas hit live (DO
payment-method prerequisite, required VPC field, build-command validation,
root-directory default trap). **Not yet done**: push-deploy webhook needs
re-enabling (registration failed, likely GitHub outage fallout), and no
`Deploy` has been run yet — deliberately, since `.env` has no real DB/APP_KEY
until sections 3.3+4 happen.

**Section 3.3 (Managed Postgres) done**: cluster `nakhoda-prod-db` live
(PostgreSQL 18, Singapore, same `nakhoda-prod-vpc` as the droplet, $15.15/mo
— matches ADR-029 exactly), Network Access restricted to the `nakhoda-prod`
droplet only. Connection values (non-secret ones) recorded in 3.3/4.1 below.
**Still outstanding on 3.3**: pgvector/pg_trgm extensions not yet created
(needs to run from the droplet itself now that Network Access is locked
down — see 3.3's note on why). Sections 3.4 onward (R2, Vercel, domain)
**not started** — this is where the session stopped.

Sentry is also already done — installed and wired in both apps (backend
`sentry/sentry-laravel`, frontend `@sentry/nextjs`), DSNs live in local
`.env`/`.env.local` only. Section 9 covers moving those DSNs into the real
hosting dashboards once they exist (Vercel env vars, Forge site env — both
still pending since neither exists as a deployed site yet).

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
4. **Branch protection — attempted, blocked, deferred.** Both classic branch
   protection and the newer Rulesets API 403'd with "Upgrade to GitHub Pro or
   make this repository public to enable this feature" — a private repo on
   GitHub's free tier can't technically enforce either. Founder chose to
   stay on the free tier rather than upgrade or go public (2026-08-18,
   `docs/progress.md`): CI still runs and reports on every PR, but nothing
   GitHub-side blocks a direct push to `main` right now — enforcement is
   discipline only (AGENTS.md's rule + this runbook), not a platform gate.
   Revisit only if an actual bad push slips through, or Pro's $4/mo becomes
   trivial to justify once there's real client revenue.
5. From this point on: branch per task (`feat/...`/`fix/...`), PR into
   `main`, wait for CI, merge. No more direct commits to `main` (AGENTS.md
   non-negotiable rules, added same session as ADR-064) — **not
   technically enforced** per #4 above, so this depends on every session
   (agent and founder both) actually following it.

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

### 3.2 Laravel Forge — ✅ done (2026-08-18), site not yet deployed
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
- **Known gap, not yet resolved**: site creation finished with a red banner
  "Forge was unable to enable push deploy for a site" — the GitHub webhook
  registration failed (likely fallout from the GitHub partial outage earlier
  the same session, see `docs/progress.md`). Site itself was created fine
  (repo cloned, dependencies installed, npm build ran) — only the
  auto-deploy-on-push webhook needs re-enabling, check Site → Settings →
  Deployments (or wherever Forge surfaces a retry) before relying on
  ADR-064 #4's auto-deploy actually firing.
- **Do not click "Deploy" yet** at this point in the runbook — the site's
  `.env` has no real `APP_KEY`/DB connection (section 3.3's Managed Postgres
  doesn't exist yet, section 4's env vars haven't been set). A deploy run
  now would fail at `migrate`. Come back to this once 3.3 and 4 are done.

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
- **pgvector not yet enabled — still outstanding.** Because Network Access
  is now locked to the droplet only, `CREATE EXTENSION` can't be run from a
  local machine's `psql` anymore (by design) — it has to run from the
  `nakhoda-prod` droplet itself (SSH via Forge, already a trusted source) or
  DO's own web-based console. Not done this session (no real deploy has
  happened yet either, section 3.2's note). Do this before the first real
  `php artisan migrate`:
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

### 3.4 Cloudflare R2
- Create a bucket (any name, e.g. `nakhoda-recordings`).
- R2 → Manage API Tokens → Create **Account API Token** (not "User API
  Token" — that's Cloudflare's own REST API, different thing) → permission
  "Object Read & Write", scoped to this bucket only.
- Note down: Access Key ID, Secret Access Key (**shown once** — if lost,
  create a new token), bucket name, and the account-specific endpoint
  (`https://<account_id>.r2.cloudflarestorage.com` — not a public bucket
  URL).
- **CORS policy** (R2 → bucket → Settings → CORS Policy) — required or the
  browser's presigned upload `PUT` fails with a CORS preflight 403 (this bit
  a real test upload during dev, per `docs/progress.md`):
  ```json
  [{"AllowedOrigins": ["https://app.nakhoda.com"], "AllowedMethods": ["PUT"],
    "AllowedHeaders": ["*"], "MaxAgeSeconds": 3600}]
  ```
  Replace `https://app.nakhoda.com` with the real production frontend origin
  from 3.5. Local dev's `http://localhost:3000` origin can stay in the same
  array alongside it if you want CORS to keep working from a local machine
  against the prod bucket — not required, founder's call.

### 3.5 Vercel
- Import the GitHub repo, set root directory to `frontend/` (ADR-010's
  sibling-app layout).
- Framework preset: Next.js (auto-detected).
- Production branch: `main` (ADR-064 #2/#4 — auto-deploy on merge).
- Plan: **Pro**, not Hobby (ADR-029 #1 — Hobby's ToS is non-commercial only).
- Every other branch/PR automatically gets a preview deployment — this is
  ADR-064 #6's free frontend staging layer, no extra config needed.
- Set the production domain (e.g. `app.nakhoda.com`) under Project Settings
  → Domains, once purchased (see 3.6).

### 3.6 Domain
- Not yet purchased. Once bought: point it at Vercel (frontend, per Vercel's
  domain instructions) and at the Forge site (backend API subdomain, per
  Forge's SSL/domain instructions — Forge auto-provisions Let's Encrypt SSL
  once DNS resolves correctly).
- Until then, use Vercel's/Forge's default `*.vercel.app`/Forge-assigned
  domains for initial testing — but note `SANCTUM_STATEFUL_DOMAINS` (section
  4) and the R2 CORS origin (3.4) both need updating once the real domain is
  live, since they're domain-specific.

---

## 4. Environment variables

### 4.1 Backend (`backend/.env` on the Forge site — set via Forge's
Environment tab, never committed)

| Variable | Production value |
|---|---|
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_KEY` | Generate fresh via `php artisan key:generate` on the server — never reuse the local dev key |
| `APP_URL` | `https://api.app.nakhoda.com` (or whatever the backend domain ends up being) |
| `DB_CONNECTION` | `pgsql` |
| `DB_HOST` | `private-nakhoda-prod-db-do-user-42401401-0.e.db.ondigitalocean.com` (VPC/private hostname, 3.3 — not the public one) |
| `DB_PORT` | `25060` |
| `DB_DATABASE` | `defaultdb` |
| `DB_USERNAME` | `doadmin` |
| `DB_PASSWORD` | From DO dashboard directly (Overview → Connection details → `show`) — never copy this into any git-tracked file, including this one |
| `SANCTUM_STATEFUL_DOMAINS` | The production frontend domain, e.g. `app.nakhoda.com` (ADR-003) |
| `FRONTEND_URL` | `https://app.nakhoda.com` |
| `DEEPSEEK_API_KEY` | Platform completion key (ADR-006) |
| `OPENAI_API_KEY` | Embeddings |
| `GROQ_API_KEY` | Long-recording transcription (ADR-040 #2) |
| `DEEPINFRA_API_KEY` | Not wired into code yet — leave blank unless that migration happened by deploy time |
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
| `BACKEND_URL` | `https://api.app.nakhoda.com` (points `next.config.ts`'s rewrite proxy at the real backend, ADR-003) |
| `DEEPSEEK_API_KEY` | Same key as backend's (or a separate one — founder's call on cost-tracking granularity) |
| `OPENAI_ROLEPLAY_API_KEY` | GPT-4o roleplay-turn only (ADR-027) — deliberately separate from any embeddings key |
| `INTERNAL_API_SECRET` | **Must exactly match** backend's value above |
| `GROQ_API_KEY` | Short-clip voice-to-text (separate from backend's `GROQ_API_KEY` env var name collision is fine — different apps, different `.env` files) |
| `SENTRY_DSN` / `NEXT_PUBLIC_SENTRY_DSN` | `https://18af69f04f979debf9219833751b8f58@o4511270505545728.ingest.us.sentry.io/4511927035953152` (nakhoda-frontend project, both vars same DSN — server SDK and browser SDK read different var names) |

**Optional, not yet needed**: `SENTRY_AUTH_TOKEN`/`SENTRY_ORG`/`SENTRY_PROJECT`
for source-map upload (`next.config.ts`'s `withSentryConfig` call already has
`org`/`project` hardcoded, `silent: true` — source maps just won't upload
until a token is added; stack traces still work, just unminified-source-line
mapping is missing). Add if/when readable prod stack traces become a real
need.

---

## 5. Forge deploy script

Forge's Site → Deploy Script — replace the default with (or append). Forge
pre-populates this editor with the correct `cd` path for whatever the site's
actual domain is (currently the auto-generated `nakhoda-yukay4tv.on-forge.com`
from 3.2, not the placeholder `api.app.nakhoda.com` below — check the
existing default script's first line rather than pasting this verbatim,
it'll change again once the real domain (3.6) is attached):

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

1. **`ffmpeg`** — Forge's default server image doesn't include it. SSH in
   (Forge → Server → SSH) and run `sudo apt install ffmpeg`. Used by
   `TranscribeRecordingAnalysis` job (`GroqTranscriptionService`/
   `DeepInfraTranscriptionService`) — fails loudly with a clear
   `error_message` if missing, doesn't hang silently, but no long-recording
   upload will complete without it.
2. **Queue workers** — Forge Site → Queue tab → create a worker, connection
   `redis`, **explicitly set 2-3 processes** (ADR-031 B#9) — don't leave it
   at Forge's undocumented default.
3. **Scheduler** — Forge Site → Scheduler tab → should already auto-add the
   `* * * * * php artisan schedule:run` cron entry once the site exists; just
   confirm it's toggled on. Drives `SweepStuckMessages` (every 5 min) and
   `ExpireTrials` (daily) from `routes/console.php`.
4. **SSL** — Forge → Site → SSL tab → Let's Encrypt, once DNS for the
   backend domain resolves (3.6).
5. Redis, OPcache, Nginx reverse proxy, HTTP/2 — all automatic on any fresh
   Forge-provisioned server (ADR-031 A#1/#2/#3/#5), nothing to configure,
   just don't skip verifying they're actually on after first provision.

---

## 7. One-time seed / data setup

Run once, after the first successful deploy, before enabling Faraid for any
real org:

```bash
php artisan db:seed --class=FaraidRuleSourceSeeder
```

Idempotent (`updateOrCreate` keyed on `title`) — safe to re-run if unsure
whether it already ran. Deliberately not part of `DatabaseSeeder` (that's
local-dev-only fixtures) or the deploy script above (a one-time content seed,
not a schema migration) — run it manually once per environment.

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

- [ ] Login works (Sanctum SPA cookie auth across the real domain — this is
      where a `SANCTUM_STATEFUL_DOMAINS` mismatch would surface as a silent
      401 loop, ADR-020).
- [ ] A chat completion round-trip works end-to-end (tests `DEEPSEEK_API_KEY`
      + retrieval + R2-independent path).
- [ ] Upload a recording end-to-end (tests R2 credentials + CORS +
      `ffmpeg` + Groq/DeepInfra transcription — the path most likely to have
      a missed step, since it touches the most section-3/6 items at once).
- [ ] Trigger BYOK routing on a test org with `llm_mode=byok` set, confirm it
      actually uses the org's own key rather than silently falling back to
      platform credentials (confirms `INTERNAL_API_SECRET` matches on both
      sides).
- [ ] Force a test exception (e.g. a deliberately-broken tinker call) and
      confirm it shows up in both Sentry projects within a minute or two.
- [ ] Confirm the queue worker is actually processing jobs (Forge Queue tab
      shows active workers, not just configured-but-stopped).
- [ ] Confirm `schedule:run` is firing (check `SweepStuckMessages` logs after
      5+ minutes, or `php artisan schedule:list` on the server).
- [ ] Run `php artisan db:seed --class=FaraidRuleSourceSeeder` (section 7) if
      Faraid will be used by the first real org.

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
