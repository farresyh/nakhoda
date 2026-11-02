# ADR-091: isolated recording concurrency integration

Opt-in suite, deliberately excluded from `phpunit.xml` / the default SQLite suite:

```sh
php vendor/phpunit/phpunit/phpunit -c phpunit.recordings.xml --do-not-cache-result --fail-on-risky
```

**Destructive to the dedicated test database.** Each concurrency test verifies `current_database()` equals `nakhoda_recording_test` before `migrate:fresh`; no transaction wraps the test because child processes must see real commits. Do not run against a normal developer database.

## Reproduce

The `recording-integration` job in `.github/workflows/ci.yml` contains the complete PHP extensions, PostgreSQL/pgvector and Redis services, explicit dummy/blank environment, and sanitized-copy command. Run its test step on Linux with PHP 8.4+, PDO PostgreSQL, Redis and PCNTL. The job is capped at ten minutes; the test step at three minutes. GitHub execution is a separate verification gate, not implied by a local pass.

Use only disposable local PostgreSQL and Redis, the dedicated database name, and `REDIS_PREFIX=nakhoda-recording-audit:`. Set `NAKHODA_RECORDING_INTEGRATION=1`, `APP_ENV=testing`, `DB_CONNECTION=pgsql`, and a fresh `NAKHODA_RECORDING_TEST_ROOT` beginning `/tmp/nakhoda-recording-audit-`. Hosts must be loopback or the explicit `nakhoda-recording-audit-postgres` / `nakhoda-recording-audit-redis` container names. Provider/storage keys and URL connection overrides must be blank. Run from the sanitized disposable backend copy: allowlist app/bootstrap/config/database/routes/vendor/tests/artisan/composer files/phpunit.recordings.xml, exclude **all `.env*` files and bootstrap cache**, copy no storage content, then create fresh storage/cache directories and an empty `.env`. The helper refuses a nonempty `.env` or cached Laravel config before bootstrapping.

## Evidence covered

- Four independent processes confirm one identical upload at quota: one recording ID, one creation, one real Redis delivery; duplicate confirmations bypass an exhausted quota.
- Two distinct uploads compete under an organization quota of one: one creation, one existing 422 quota response, one Redis delivery.
- Four preloaded processes compete for a transcription claim: one winner.
- Two preloaded processes compete for an analysis claim: one winner/version increment; the losing token cannot complete it.
- Two actual Laravel Redis daemon workers consume duplicate serialized application jobs. Their execution intervals must overlap. The shared test-only database provider counter must be exactly one, with the synthetic transcript persisted before local audio deletion.
- Actual Linux PCNTL timeout kills a real daemon worker via SIGKILL. Its diagnostic failure callback does not settle/delete the active recording. The **test-only serialized job timeout is one second** and the **fake provider compresses the persisted lease to two seconds**. The reconciler then settles failure/cleanup, and another real delivery cannot reenter the provider. This proves the mechanism, not a wall-clock 1800/1860/1920-second production soak.
- Mixed cleanup saturation: 100 overdue retry references and five unattempted NULL deadlines, with real 1–5-second synthetic deletion failures. Unattempted references are reached within the unchanged twenty-second sweep; the retry group keeps oldest-deadline/ID order, failed references/backoff remain intact, and no provider/queue work is created.
- Fail-closed environment rejection, including an unsafe Redis prefix.

## Safety and limits

`recording-bootstrap.php` replaces the transcription service with a synthetic-only subclass before any worker executes, blocks stray Laravel HTTP requests, and binds `r2` to the shared temporary **local** disk. No real provider, ffmpeg, R2, customer audio, paid request, legacy replay, SSH or production path is exercised. `recording-process.php` accepts only fixed commands and fixture-allowlisted IDs. Separate processes use a file barrier, bounded waits, bounded Symfony Process timeouts and teardown that kills surviving children. No generic Artisan/remote-command entry point is exposed.

The timeout path can leave a partial worker-local downloaded synthetic temporary file after SIGKILL; the disposable container removes it. Application exceptions/finally and cleanup behavior are separate unit/feature coverage. Tests intentionally do not assert exactly-once remote billing, actual provider/media behavior, rolling deployments, Supervisor/Vercel budgets, or production reservation timing. Never use `queue:work --once` to prove timeout behavior: Laravel's `runNextJob` does not install the daemon's PCNTL alarm; these tests use `--max-jobs=1 --stop-when-empty` instead.

## ADR-092/093: chat completion replay suite (PostgreSQL)

A second opt-in suite lives in `tests/Integration/Chat`:

```sh
php vendor/phpunit/phpunit/phpunit -c phpunit.chat.xml --do-not-cache-result --fail-on-risky
```

**Destructive to its own database only.** The guard (`tests/Support/chat-guard.php`) requires `NAKHODA_CHAT_INTEGRATION=1`, `APP_ENV=testing`, `DB_CONNECTION=pgsql`, `DB_DATABASE=nakhoda_chat_test`, a loopback/expected host, blank provider and `*_URL` overrides, an empty `.env` and no cached config — then re-checks `current_database()` at runtime. `phpunit.recordings.xml` excludes this directory so the two suites never share a target.

Covered on real PostgreSQL (SQLite cannot see any of it): exact answer bytes through Laravel's trimming middleware and a `text` column; the PDO-bound `similarity_score` representation on `float8`; a replay that provably performs no UPDATE (asserted with the row's `xmin` version, because second-precision timestamps can hide a rewriting UPDATE); a changed payload returning 409; a Unicode-blank answer rejected without writing content or sources.

Local run: disposable PostgreSQL 16 with pgvector, the `nakhoda_chat_test` database created alongside (never the developer database), then `phpunit.chat.xml` from a sanitized copy — see the script recorded in the audit evidence. CI: the `chat-integration` job.


## ADR-099: backup snapshot consistency (PostgreSQL)

`php vendor/phpunit/phpunit/phpunit -c phpunit.backup.xml --do-not-cache-result --fail-on-risky`

Opt-in only, in `tests/Integration/Backup`, excluded from the recursive recording suite.
The guard requires `NAKHODA_BACKUP_INTEGRATION=1`, `APP_ENV=testing`, PostgreSQL,
the exact `nakhoda_backup_test` database, a loopback host, blank URL/provider/storage
credentials, an explicit empty `DB_URL`, no nonempty `.env*` file, and no default or
overridden config cache. It re-checks `current_database()`
before creating/dropping its synthetic `backup_snapshot_probe` table. Never use the
ordinary development database. No application migrations or production rows are touched.

Two actual PostgreSQL sessions export/import the same snapshot while a synthetic row
commits after export; the catalog must count the snapshot's one row rather than the live
two. Additional cases pin PostgreSQL despite a different app-default connection, exercise
URL-resolved settings on a real session, refuse counts outside a snapshot, and preserve a
caller's transaction instead of nesting inside it. CLI target/TLS propagation, missing
snapshot rejection, early snapshot release and unsupported target shapes are in the
default no-network Unit/Feature suite.

Local: reuse the existing PostgreSQL container, creating `nakhoda_backup_test` separately,
and use a sanitized backend copy. CI: `backup-integration` copies only source/dependencies,
not `.env` or storage. The new job name is not automatically a required branch-protection
context; changing required checks needs separate owner approval. Existing four required
contexts are not renamed.

Limits: the PostgreSQL tests import the snapshot via SQL, not a real pg_dump/pg_restore
or R2 upload. TLS option forwarding is asserted with synthetic processes, not a live TLS
handshake. Local success is not CI, merge, activation, backup-artifact or restore evidence.
