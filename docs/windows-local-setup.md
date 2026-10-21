# Windows local development — restart baseline

Verified locally on 2026-10-21. This is a development setup, not evidence that production has been upgraded.

Final pre-PR gates rerun on **2026-10-22 (UTC+08)** against the unchanged security/bootstrap diff: PHP 8.4.25 direct PHPUnit **993/993 tests, 3492 assertions**; Composer strict manifest validation; frontend route type generation, TypeScript, zero-warning lint and production build all passed on Node 24.14.1. Tests used process-only SQLite in-memory/array-mail/sync-queue overrides, dummy R2 and blank provider/tracking keys; the owner's env files were not replaced. Direct PHPUnit avoids the Composer test script's config-clear step, so actual configured CI (Composer script, Ubuntu/Node 22) is still required. No server or paid integration was exercised. Earlier clean-install/Postgres/auth-smoke results below remain October 21 evidence, not repeated by this final gate run.

Session-close state and the ordered resume plan are in `SESSION-HANDOFF.md`. Local app servers are deliberately stopped (ports 3000/8000 closed); Postgres and Tailscale remain running. Recheck state before restarting anything.

## Checkout and safety

- Checkout: `C:\Users\User\Desktop\Work\Project\nakhoda` (moved from `C:\Users\User\nakhoda`, including `.git` and installed frontend dependencies).
- Work branch: `fix/local-bootstrap-security`, based on `fb81c46`.
- `main` auto-deploys Forge and Vercel. Do not push directly to it. Local verification is not release evidence; see progress/handoff for the current branch, PR and CI state. A task-branch push is not permission to merge/release.
- Local Postgres is a separate Docker database, published on **127.0.0.1:5433 only**. Never copy production DB connection values into this setup.

## Installed toolchain

- PHP 8.4.25, installed per-user with WinGet (`PHP.PHP.8.4`).
- Composer 2.10.3; installer SHA-384 checked against Composer's published signature.
- PHP extensions enabled include curl, fileinfo, gd, intl, mbstring, openssl, pdo_pgsql, pdo_sqlite, pgsql, sodium, sqlite3, and zip. BCMath is built in to this Windows distribution; there is no separate `php_bcmath.dll` to enable.
- PHP's local `php.ini` and CA bundle are in its WinGet package directory. Composer wrappers are in `%LOCALAPPDATA%\Programs\Composer`.
- The user's PATH includes both tool directories. Open a new terminal to pick up the persisted PATH. In Git Bash, a `composer` shim is installed as well as `composer.cmd` for Windows shells.
- Node 24.14.1 / npm 11.11.0 were used locally. CI uses Node 22: local results do not replace CI on its configured version.
- Docker Desktop runs Linux containers; the project's `pgvector/pgvector:pg16` service is ready.

## Local environment

`backend/.env` and `frontend/.env.local` were created from the examples and are gitignored. A new local APP_KEY and a matching random INTERNAL_API_SECRET were generated without printing their values.

- Backend: APP_ENV=local, DB_HOST=127.0.0.1, DB_PORT=5433, DB_DATABASE=nakhoda, MAIL_MAILER=log.
- Frontend: BACKEND_URL=http://localhost:8000.
- Browser origin: http://localhost:3000 (matches Sanctum's local stateful domain configuration).
- All paid-provider/storage credentials were blank at initial setup. The owner subsequently supplied production/provider credentials; only their presence has been checked, not validity. Database routing remains local and email remains log-only at session close. Do not make paid calls or write to production R2 objects without explicit approval. No production database was copied.

Put development-only provider keys in these ignored files, not in commits or chat. Current long-recording transcription reads `ELEVENLABS_API_KEY`; the backend example now documents it. Depending on the feature being tested, DeepSeek/OpenAI keys and R2 configuration are also required. Read the current service code rather than assuming the older example comments describe every provider.

## Start the applications

From the repo's `backend` directory:

```bash
docker compose up -d
php artisan serve --host=127.0.0.1 --port=8000 --no-reload
```

In another terminal, from `frontend`:

```bash
npm run dev -- --hostname 127.0.0.1 --port 3000
```

For the already-built frontend, `npm run start -- --hostname 127.0.0.1 --port 3000` works instead. Do not start both on the same port.

Open http://localhost:3000/signin. Local demo leader: `leader@nakhoda.test` / `password`. Seeded agents: `agent.ali@nakhoda.test`, `agent.beni@nakhoda.test`, `agent.chan@nakhoda.test`, also with the demo password. These are local-only accounts; do not use them as production credentials. No platform-admin account was seeded.

The first initialization already ran `php artisan migrate --seed` against the fresh local database. Do not rerun the seeder blindly: it is not idempotent. Use `php artisan migrate` for subsequent pending migrations. Do not use `migrate:fresh` unless deliberately discarding local data.

`composer dev` also invokes Laravel Pail, which is not a portable Windows-native workflow. Start individual processes as above. Queue/scheduler processing was not enabled as a persistent background service; start it deliberately when testing features requiring jobs. Long-running worker timeout behavior should be validated on Linux/WSL rather than assumed identical on native Windows.

## Verification completed

- Postgres: 94 applied migrations, `vector` and `pg_trgm` extensions, four seeded users.
- Backend before and after the security updates: **993 tests, 3492 assertions, zero failures/errors/skips**, using the configured SQLite in-memory test suite. This is not a full PostgreSQL integration suite; Postgres was separately exercised by migrations, seeding, and the real HTTP auth test.
- Frontend: clean lockfile reinstall, route type generation, TypeScript, ESLint with `--max-warnings=0`, and a production build with **60/60 static pages** generated.
- HTTP cookie-auth smoke via Next.js: CSRF 204 → login 200 → authenticated `/api/me` 200 → logout 204 → `/api/me` 401. Read the current XSRF cookie before each mutating request; login rotates it. A stale token in a test harness produces 419 and is not evidence of an application regression.
- Backend `/up` and frontend `/signin` return 200 locally.
- `composer validate --strict --no-check-publish` passes; `composer audit` reports no advisories.
- `npm audit --omit=dev` reports no vulnerabilities.

Frontend verification commands, from `frontend`:

```bash
npm ci --ignore-scripts --no-fund
npx --no-install next typegen
npx --no-install tsc --noEmit
npm run lint -- --max-warnings=0
NEXT_TELEMETRY_DISABLED=1 npm run build
```

Backend tests follow `.github/workflows/ci.yml`: use the SQLite in-memory settings from phpunit.xml and process-scoped dummy R2 settings for receipt URL signing (`R2_ACCESS_KEY_ID=ci-dummy`, `R2_SECRET_ACCESS_KEY=ci-dummy`, `R2_BUCKET=ci-dummy-bucket`, `R2_ENDPOINT=https://ci-dummy.r2.cloudflarestorage.com`). These are placeholders for local signing, not working R2 credentials. Do not place them in production or mistake the test suite for a live storage test.

## Security changes and remaining advisory

- Next.js 16.3.0 → **16.3.8**, matching eslint-config-next 16.3.8. The manifest stays on the 16.3 patch series; this is not an unbounded feature upgrade.
- Vulnerable transitive frontend dependencies were updated within declared ranges, without `npm audit fix --force`.
- The new Next.js navigation lint rule is disabled only for the four login/logout components that intentionally require hard navigation under ADR-020. Application auth logic was not changed.
- Composer lockfile updates four package versions: Laravel 13.24.0 → **13.30.0**, CommonMark 2.9.0 → **2.10.4**, Flysystem 3.35.2 → **3.36.0**, HttpFoundation 8.1.2 → **8.1.9**. It also refreshes phpdotenv's repository origin metadata to its verified canonical GitHub location, retaining its version/commit. Composer constraints and application code are unchanged.
- Full npm audit still reports **five high findings**, one unpatched development-only dependency chain: `eslint-config-next → @next/eslint-plugin-next → fast-glob → micromatch → braces@3.0.3` (GHSA-vfj7-8cjw-p6xm). At verification, the advisory had no patched release and npm's force-fix suggested downgrading the Next.js lint configuration to 14.x. That incompatible downgrade was deliberately not applied. The chain is absent from the production-only audit; this does not make the development-tool advisory disappear. Recheck upstream before merge/release.

## Not yet verified / next gates

1. The owner has supplied provider/production credentials, but AI completion, embeddings, recording transcription and real R2 uploads have not been exercised. Agree safe development keys/buckets and obtain approval before billable calls or writes to production storage.
2. Imagick is not installed. A successful scanned-PDF OCR test still requires Imagick plus working PDF rendering and an approved development API key.
3. Access and a read-only production baseline were verified on October 21: see `production-baseline-2026-10-21.md` and the handoff, not a repeated access bootstrap. Exact private target metadata remains outside Git. Forge is not a technically read-only account; production inspection is separately scoped and no elevation is implied.
4. The dated audit records matching backend/frontend SHAs, active workers/cron and eight R2 database backup objects. A fresh restore, complete source-document recovery coverage and R2 lifecycle-policy inspection remain unverified. Public HTTP 200 and object presence do not establish those guarantees.
5. Queue reservation/shutdown, source-document coverage, chat errors and OCR execution-budget findings need separately approved remediation scope. They are not fixed by this dependency/bootstrap patch, and this runbook does not authorize infrastructure changes or job replay.
6. Push/PR/CI/release remain separate steps. Do not infer successful deployment from local verification.
