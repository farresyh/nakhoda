# Nakhoda — session handoff

Updated: **2026-11-03 (UTC+08), after ADR-100 slice 1 was released and the deploy script was
gated**.
Current state: [progress.md](progress.md). The replaced cursor is archived verbatim in
[November archive](archive/session-handoffs-2026-11.md).

## Current cursor — gate released and wired; the first gated deployment has not run yet

### Already complete — do not repeat

- Production drill (2026-11-03 15:35 UTC+08) executed and read back; artifact
  `backups/manual/nakhoda-20261103-073539.dump` (6,648,926 bytes) restored into a scratch
  database and matched its own manifest, then dropped. Evidence index:
  `C:/Users/User/.config/nakhoda/audits/2026-11-03-restore-drill/`.
- **Branch protection now requires five contexts**, including
  `Backup snapshot consistency (PostgreSQL)` (set 2026-11-03, read back; before/payload/after
  receipts in `C:/Users/User/.config/nakhoda/audits/2026-11-03-branch-protection/`). Every
  other setting was left as it was. Do not re-run this.
- **ADR-100 slice 1 was built and released** (branch `feat/pre-migration-checkpoint`, merged as
  #110): `BackupArtifactCreator`
  owns artifact creation and returns a receipt; `backup:pre-migration` locks, skips when no
  migration is pending, writes one verified checkpoint into `backups/pre-migration/` inside a
  180 s budget and exits non-zero; `backup:prune-checkpoints` owns retention outside the
  release path; per-attempt staging replaces `basename($key)`. ADR-100 is written as accepted.
- Gates on that tree: backend full suite **1260/1260, 4997 assertions, exit 0**; Feature
  1057/1057; focused backup suites 13/13; scoped Pint clean; six deliberate mutations each
  turned their named test red and the reverted tree is green
  (`C:/Users/User/.config/nakhoda/audits/2026-11-03-premigration-gate/mutation-summary.json`).
- **Released as #110**: squash merge `76bc5870`, Forge deployment `81978746` finished at that
  commit, five of five post-merge CI checks passed on the merge SHA, and `refs/heads/main` was
  read back equal to it.
- **The deploy script is gated**: 16 lines read back, with
  `$FORGE_PHP artisan backup:pre-migration || exit 1` on line 11 and `migrate --force` on line
  12. The API token cannot write that script (`PUT` → 403), so it was a dashboard edit and the
  readback is the proof. The owner's `php artisan list | grep -c backup:pre-migration` returned
  `1`, so the command exists in the live release.

### Owner decisions locked this session — do not re-litigate without new evidence

- The gate is **fail-closed**: a failed checkpoint stops the deploy before `migrate --force`.
  Accepted cost: an R2 or database outage blocks releases.
- The gate is a **dedicated entry point**, not `backup:database --manual`. Rejected because
  that call writes to a namespace retention never prunes (one full dump per deploy), prunes
  scheduled artifacts as a release side effect, shares a staging basename across namespaces,
  and is invisible to the scheduler's `withoutOverlapping`.

### Next session — in this order

1. **Read the first gated deployment's log.** The release carrying this handoff is the first
   one where the script runs `backup:pre-migration` before `migrate --force`. Its dashboard log
   must show either `no pending migrations — no checkpoint needed` or the
   `Checkpoint backups/pre-migration/…` identity; record which, and the key if there is one.
   The deployment-log endpoint is outside the token's scope (403), so this is a dashboard read.
   A failed gate leaves the previous release serving — by design, not an outage.
2. Then measure `chat:report-turns --days=7` on the current code and choose the gatekeeper
   class on that number, not the pre-fix 46 %.

### Explicit non-goals for the next session

- The rest of ADR-100 (abandoned-attempt sweep, second-host coordination, artifact
  orchestration), content debt, staging (ADR-065), R2 Object Lock, fresh-cluster restore and
  the OCR-purpose enum migration are unchanged and out of scope.
- No deploy, migration, settings change or R2 deletion without separate approval in that
  session. A checkpoint is a recovery point at snapshot time, not a zero-loss guarantee.
