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

**Nothing in this runbook has been executed yet.** This is the first time
it's been written — a prior audit confirmed zero real infrastructure exists
(no droplet, no Forge site, no Vercel prod project, no R2 bucket, no domain).
Sentry is the one exception — already installed and wired in both apps
(backend `sentry/sentry-laravel`, frontend `@sentry/nextjs`), DSNs live in
local `.env`/`.env.local` only. Section 9 covers moving those DSNs into the
real hosting dashboards once they exist.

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
4. GitHub → repo Settings → Branches → branch protection rule on `main`:
   require the CI status checks above to pass, require a PR before merging
   (blocks direct pushes — enforces ADR-064 #5's operating-model change).
5. From this point on: branch per task (`feat/...`/`fix/...`), PR into
   `main`, wait for CI, merge. No more direct commits to `main` (AGENTS.md
   non-negotiable rules, added same session as ADR-064).

---

## 3. Provision infrastructure (ADR-029)

### 3.1 DigitalOcean Droplet
- Create: Basic Droplet, 4GB RAM / 2vCPU / 80GB SSD, Ubuntu (Forge's
  supported image).
- Don't configure manually — Forge provisions everything on top (Nginx,
  PHP-FPM, Redis, OPcache, SSL) once connected in the next step.

### 3.2 Laravel Forge
- Connect the DigitalOcean droplet (or let Forge provision it directly —
  either path ends the same place).
- **PHP version: 8.4**, not 8.3 — `composer.json` requires `^8.4` (see
  section 5's note on why). Set this when creating the server, and confirm
  the Site's PHP version matches if Forge lets you pick per-site.
- Create a new **Site**, point it at the GitHub repo's `backend/` directory
  (Forge supports a sub-directory deploy path for a monorepo-style layout —
  confirm this setting since this repo has `backend/` and `frontend/` as
  siblings, not `backend/` at root, ADR-010).
- Site domain: the production API subdomain (e.g. `api.app.nakhoda.com` or
  similar — decide alongside the frontend domain in 3.5).
- Track branch: `main` only (ADR-064 #2 — trunk-based, no `develop`).
- Enable **Quick Deploy** (auto-deploy on push to the tracked branch) — this
  is what makes ADR-064 #4's "auto-deploy on merge" actually happen for the
  backend.

### 3.3 DigitalOcean Managed Postgres
- Create: 1GB tier ($15.15/mo).
- **Enable pgvector before running migrations**: connect via `psql` or
  DO's console and run:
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
- Get the connection string for `DB_HOST`/`DB_PORT`/`DB_DATABASE`/
  `DB_USERNAME`/`DB_PASSWORD` in section 4.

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
| `DB_HOST`/`DB_PORT`/`DB_DATABASE`/`DB_USERNAME`/`DB_PASSWORD` | From DO Managed Postgres connection details (3.3) |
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

Forge's Site → Deploy Script — replace the default with (or append):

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
