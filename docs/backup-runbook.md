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

## Scheduled backups (recommended for production)

For DigitalOcean Managed Postgres, use DO's built-in backup (daily, retained
7 days by default). Supplement with a weekly `pg_dump` to an S3-compatible
bucket (Cloudflare R2 per ADR-029) as an off-provider copy:

```bash
#!/bin/bash
# Weekly pg_dump to R2 — run via crontab on the Droplet
FILE="nakhoda-backup-$(date +%Y%m%d).dump"
pg_dump -h $DB_HOST -p $DB_PORT -U $DB_USER -d nakhoda -F c -f "/tmp/$FILE"
aws s3 cp "/tmp/$FILE" "s3://nakhoda-backups/$FILE" \
  --endpoint-url "$R2_ENDPOINT"
rm "/tmp/$FILE"
```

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
