# Nakhoda — session handoff

Updated: **2026-11-03 (UTC+08), session close**. Current state: [progress.md](progress.md).
Replaced cursor archived verbatim in [November archive](archive/session-handoffs-2026-11.md).

## Current cursor — #109 live; next session is the real backup/restore drill

### Already complete — do not repeat the release

- Production code SHA `000254334d7f789920d2422659c108a5a790dd9b` (merged #109).
  Forge `81900099`: three changed runtime hashes match, repeatable-read marker active;
  four workers point at current and scheduler/shared storage remain present.
- Both frontend aliases resolve to READY production `dpl_H72MjPtC29UBAKYpC8mRydWqdPmW`
  at that SHA and served HTML ids match. Five main CI jobs passed (`41507273293`);
  API/agent/console200, anonymous chat307 and indicator-only/no-protocol409.
  These are the release observations recorded at 03:17 UTC+08, not a future live check.
- No new production dump/restore/R2 or live TLS round trip has been exercised. Existing
  Nov1 dump/manifest has positive matching size, not new integrity/restore proof.

### Owner's chosen next step — not performed in this session

Owner: update records now, then close; **real backup and restore in a new session**.
A production drill means a real backup **from** production restored into a separate,
new, owned scratch database on approved infrastructure. Never overwrite, drop, clean
or recreate the active application database. No production operation is approved for
this records-only close; confirm exact targets and execution/cleanup scope on resume.

1. Read [backup-runbook.md](backup-runbook.md) and the backup/restore verification
   reference in `nakhoda-production-resume`; re-check live release identity and access.
2. Inspect the deployed backup command, manual namespace, snapshot/target resolution,
   available disk/clients and retention/concurrency side effects before any write.
   Preserve existing objects. Stop for approval if that requires a new policy/flag/path.
3. Create the real backup and its same-snapshot manifest through the approved path;
   record exact keys, exit/output, sizes, hash and archive/data-section checks. The newest
   listed object may be a `.dump.json` manifest: select the actual `.dump` and pair it.
4. Retrieve through configured private storage; verify the exact pair before restoring.
   Create a uniquely named guarded scratch DB from `template0`, different from the app DB;
   prove actual target identity and ownership. Never use restore `--create` or `--clean`.
5. Restore fail-fast, compare against **that artifact's manifest**, not live production;
   check per-table rows, indexes, constraints, extensions/vector and sequence positions.
6. Remove only this run's successfully created/owned scratch DB and temporary files,
   with target guards even on failure; verify absence. Keep the original R2 pair intact.
   Record attempt/artifact/restorable separately and what the drill still does not prove.

### Local checkpoint / remaining boundaries

- Branch `docs/record-backup-s1-release`, based on released `00025433`: documentation
  checkpoint only, committed locally; not pushed, no docs PR/merge or second deploy.
  Publishing/merging it is a separate permission, not a reason to rerun S1.
- Backup CI job passed but is not required; no branch settings changed. ADR-100 pipeline,
  hook, retention, lock and automatic-restore policies remain unaccepted; decide S2 after
  the chosen drill, not before it. Content remains owner work; staging stays ADR-065.
- Evidence: [release readback](https://github.com/farresyh/nakhoda/pull/109#issuecomment-6586166007),
  `C:/Users/User/.config/nakhoda/audits/2026-11-03-s1-release/00-release-evidence-index.json`.
  `readonly-runtime-probe.php` there is read-only (no app bootstrap/DB connection/write).
  Build/review/proposal receipts remain in `2026-11-03-pre-migration/`.
