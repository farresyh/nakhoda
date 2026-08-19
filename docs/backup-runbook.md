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

## Restore (pg_restore)

```bash
# 1. Create a fresh DB (DigitalOcean Managed Postgres) or use existing.
#    DO Managed Postgres: create via dashboard or doctl.
#    Local Docker: docker compose up -d (fresh container comes with the named DB).

# 2. Restore with --clean --if-exists (drops objects that already exist
#    in the target, useful for a fresh restore into an empty DB):
PGPASSWORD="nakhoda" pg_restore \
  -h 127.0.0.1 -p 5433 -U nakhoda -d nakhoda \
  --clean --if-exists --no-owner --no-privileges \
  nakhoda-backup.dump
```

`--no-owner` / `--no-privileges` avoids errors when the target DB has
different role names than the source (common with DO Managed Postgres).

## Integrity verification

After restore, compare row counts against the source dump's known baseline
(the table you're checking against is the `--list` output at dump time):

```sql
SELECT 'organizations' as tbl, count(*) from organizations
UNION ALL SELECT 'users', count(*) from users
UNION ALL SELECT 'knowledge_items', count(*) from knowledge_items
UNION ALL SELECT 'knowledge_versions', count(*) from knowledge_versions
UNION ALL SELECT 'knowledge_chunks', count(*) from knowledge_chunks
UNION ALL SELECT 'conversations', count(*) from conversations
UNION ALL SELECT 'messages', count(*) from messages
UNION ALL SELECT 'roleplay_sessions', count(*) from roleplay_sessions
UNION ALL SELECT 'roleplay_messages', count(*) from roleplay_messages
UNION ALL SELECT 'unanswered_questions', count(*) from unanswered_questions
UNION ALL SELECT 'notifications', count(*) from notifications
UNION ALL SELECT 'knowledge_audit_logs', count(*) from knowledge_audit_logs
UNION ALL SELECT 'answer_feedback', count(*) from answer_feedback
ORDER BY 1;
```

Every row count must match exactly between source and restored DB.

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
`aws` CLI, no separate `$R2_ENDPOINT`/`$DB_HOST` env vars), and prunes down
to the last 8 weekly dumps. Scheduled via Laravel's own scheduler
(`weeklyOn(0, '3:00')` in `routes/console.php`) — riding the same
`schedule:run` cron this runbook's sibling `docs/deploy-runbook.md` §6/§10
documents (that cron itself had a real gap — never actually fired in
production until 2026-08-19 — see that file for the full story; this
command's *first-ever automated* run only became possible once that was
fixed). 3 Feature tests cover success/failure/pruning
(`Process::fake`/`Storage::fake('r2')`).

Live-verified once via manual trigger (2026-08-18, `php artisan
backup:database` via Forge Commands) — needed `postgresql-client` installed
on the droplet first (Postgres itself is a separate DO Managed instance, the
droplet had no `pg_dump` binary), confirmed landed in R2:
`nakhoda-recordings/backups/nakhoda-20260818-123231.dump`, 177.28 KB. The
first genuinely *automatic* (cron-fired, not manually triggered) run is
still pending as of 2026-08-19 — next due 2026-08-23 03:00 per
`schedule:list`; confirm a same-dated dump lands in R2 with no manual
trigger behind it before calling this fully closed.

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
