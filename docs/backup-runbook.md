# Nakhoda — Backup & Restore Runbook

Phase 9 Slice 8 (docs/adr.md ADR-037). This runbook applies directly to any
Postgres instance — local Docker, DigitalOcean Managed Postgres, or otherwise.
Only the connection string changes; the commands stay the same.

## Backup (pg_dump custom format)

```bash
# Connection params will differ per environment:
PGPASSWORD="nakhoda" pg_dump \
  -h 127.0.0.1 -p 5433 -U nakhoda -d nakhoda \
  -F c -f nakhoda-$(date +%Y%m%d-%H%M%S).dump
```

Custom format (`-F c`) supports parallel restore and selective table restore.
Always include a timestamp in the filename for rotation.

## Restore (pg_restore) — ADR-099

Never restore into the production database, and never use `-C` or `--clean`:
the archive records the source database name (`defaultdb`), so `-C --clean`
pointed at production is a DROP DATABASE, not a restore. The safe shape is a
literal target name created from `template0`, restored into an empty database
(which has nothing to clean), with the drop on every exit path.

```bash
TARGET="nakhoda_drill_$(date +%Y%m%d%H%M%S)"
PROD_DB="defaultdb"
[ "$TARGET" != "$PROD_DB" ] || exit 2
case "$TARGET" in nakhoda_drill_*) ;; *) exit 2;; esac

# DO Managed Postgres rejects connections to template1 and requires SSL, so the
# maintenance database must be named explicitly.
createdb --maintenance-db="$PROD_DB" -T template0 "$TARGET"
trap 'dropdb --maintenance-db="$PROD_DB" --if-exists "$TARGET"' EXIT INT TERM

pg_restore -d "$TARGET" --no-owner --no-privileges --exit-on-error nakhoda-<ts>.dump
```

`--exit-on-error` matters: without it `pg_restore` continues past per-object
failures and reports them at the end, so a restore that dropped every index can
still exit 0.

`--no-owner` / `--no-privileges` avoids errors when the target has different
role names than the source (common on DO Managed Postgres), but it also means
the restore proves nothing about whether the application's own role could use
the result.

## Integrity verification — compare to the dump's manifest, not to live production

Every artifact written since ADR-099 has a `<key>.json` manifest captured inside
the dump's own snapshot. Compare the restored database to that manifest: live
production grows continuously (`messages`, `llm_usage_logs`, `notifications`,
`re_ranker_logs`, `knowledge_audit_logs`), so an exact comparison against the
live source is guaranteed to fail on a correct restore and trains the operator
to ignore the drill.

Checks that must pass, in this order:

1. `pg_restore` exited 0 with `--exit-on-error` and printed no
   "errors ignored on restore".
2. Every table in `manifest.tables` has exactly that row count.
3. `manifest.public_tables` equals the restored database's public table count.
4. `pg_index` and `pg_constraint` (grouped by `contype`) counts, and
   `pg_extension` versions for `vector` and `pg_trgm`, match the manifest — row
   counts alone pass even when every index failed to restore.
5. The vector column survived: `select count(*) from knowledge_chunks where
   embedding is null or vector_dims(embedding) <> 1536;` returns 0.
6. Sequences are ahead of the data: for each identity table `last_value >=
   max(id)`. A `setval` behind the data passes every row count and then throws
   duplicate-key on the first insert.

The archive does not carry roles, tablespaces or `pg_hba`, and `CREATE EXTENSION
vector` is not a no-op on a fresh cluster. Measured on this cluster
(2026-10-26): `doadmin` (CREATEDB, not superuser) *can* create `vector` in a
database built from `template0`, so a same-cluster drill does exercise the
extension step — but a least-privilege restore role on a different cluster
remains unproven, and that is the scenario this artifact exists for.

## Scheduled backups (built, in production)

**Status correction (2026-08-18, this file's original text below described a
plan, not what was actually built — corrected here rather than left stale):**
DigitalOcean Managed Postgres provides its own built-in daily backup
(retained 7 days). The off-provider weekly copy to R2 (ADR-029) is **not** a
standalone bash-plus-crontab script — it's a proper Laravel path:
`php artisan backup:database` (`App\Console\Commands\BackupDatabaseToR2`)
runs `pg_dump`, uploads straight to the existing R2 disk
(`Storage::disk('r2')`, same credentials/bucket `RecordingAnalysis` audio
already uses, `backups/` prefix — no separate `nakhoda-backups` bucket, no
`aws` CLI, no separate `$R2_ENDPOINT`/`$DB_HOST` env vars), and prunes only *identified scheduled* artifacts — since ADR-099 those live under
`backups/scheduled/`, operator checkpoints under `backups/manual/`, and the weekly
run never counts or deletes the latter — down to the last 8. Scheduled via Laravel's own scheduler
(`weeklyOn(0, '3:00')` in `routes/console.php`) — riding the same
`schedule:run` cron this runbook's sibling `docs/deploy-runbook.md` §6/§10
documents (that cron itself had a real gap — never actually fired in
production until 2026-08-19 — see that file for the full story; this
command's *first-ever automated* run only became possible once that was
fixed). The ADR-099 suite covers the proof path, the prune rules and the freshness assertion
(23 focused tests). The earlier three tests used `Storage::fake('r2')`, which always
succeeds — that is exactly why the failed-upload branch was unrepresentable and the
defect survived review.

Live-verified once via manual trigger (2026-08-18, `php artisan
backup:database` via Forge Commands) — needed `postgresql-client` installed
on the droplet first (Postgres itself is a separate DO Managed instance, the
droplet had no `pg_dump` binary), confirmed landed in R2:
`nakhoda-recordings/backups/nakhoda-20260818-123231.dump`, 177.28 KB.

→ **Resolved:** automatic weekly runs have landed on schedule since then. R2 holds
weekly artifacts dated 2026-09-13, 09-20, 09-27, 10-04, 10-11, 10-18 and 10-25, all
stamped 03:00:0x, which is a cron-fired run rather than a manual trigger. Those
objects predate ADR-099 and still sit in the bare `backups/` prefix; the ADR-099
section below describes the current paths, verification and the one-time move.

## ADR-099 (2026-10-26) — what the weekly run now proves, and what it cannot

- **Written paths:** `backups/scheduled/nakhoda-Ymd-His.dump` (+ `.json` manifest)
  for the weekly run, `backups/manual/` for an operator checkpoint
  (`php artisan backup:database --manual`, which never prunes).
- **Proved before the local dump is deleted:** the archive's TOC parses, every
  data block is read and decompressed (`pg_restore --data-only -f /dev/null`),
  the TABLE DATA entry count equals the snapshot's public-table count, and the
  stored object's byte count equals the dump's. Content equality is proved by
  the drill, which reads every byte.
- **Not proved:** tamper resistance. The R2 key that writes customer audio can
  also rewrite or delete a backup; a scoped token with no delete right and
  Object Lock are a separate decision.
- **Failure surface:** `failed_jobs` is queue-owned and can never record this
  command. Failures appear as one `backup.failed` log line with the stage, plus
  the schedule's `onFailure` marker. A daily `backup:assert-fresh` fails when
  the newest scheduled artifact is older than 8 days, which is what catches a
  scheduler that stopped running.
- **Legacy objects:** everything written before this change sits in the bare
  `backups/` prefix (10 objects measured on 2026-10-26: **7 weekly** at the
  weekly clock and **3 operator checkpoints**), where the old retention counted
  both kinds against the same eight slots. They are reported as
  `backup.legacy_orphans` and are **not** deleted automatically. Move them with
  the checked-in command — dry-run first, then apply:

  ```
  php artisan backup:relocate-legacy           # plan only, writes nothing
  php artisan backup:relocate-legacy --apply   # copy → verify bytes → delete source
  ```

  It classifies each object by its own timestamp against the weekly run's clock
  (`weeklyOn(0, '3:00')`), so a weekly artifact goes to `backups/scheduled/` and
  an operator snapshot goes to `backups/manual/`; anything that does not parse
  is treated as a checkpoint, because the safe failure is "kept". Later weekly
  runs will prune to the retention count as usual.


## Restoration time (local test, 2026-08-07)

| Step | Duration |
|---|---|
| `pg_dump` (386K, 3 orgs / 12 users / 20 items) | < 1s |
| `pg_restore` (same data set) | < 1s |
| Row-count verification | < 1s |

For a production-scale DB (~10 orgs, 200 agents, thousands of rows),
estimate: 2-5s dump, 3-10s restore. DO Managed Postgres's point-in-time
recovery is faster for day-of recovery; this `pg_dump` is the off-provider
disaster-recovery copy.

→ **Superseded as evidence (2026-10-26):** a real restore of a production artifact has
now been executed and verified against the artifact's own manifest — 46/46 tables with
zero count mismatches, 319/319 indexes, identical constraint and extension counts,
`vector(1536)`, 41 sequences ahead of their data, restore exit 0 with no ignored
errors. The timings above are a dev-box measurement, not the recovery record.
