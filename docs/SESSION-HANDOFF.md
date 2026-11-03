# Nakhoda — session handoff

Updated: **2026-11-03 (UTC+08), mid-session after ADR-100 slice 1 was built**.
Current state: [progress.md](progress.md). The replaced cursor is archived verbatim in
[November archive](archive/session-handoffs-2026-11.md).

## Current cursor — gate built on a branch; next is review, PR, deploy-script write, activation

### Already complete — do not repeat

- Production drill (2026-11-03 15:35 UTC+08) executed and read back; artifact
  `backups/manual/nakhoda-20261103-073539.dump` (6,648,926 bytes) restored into a scratch
  database and matched its own manifest, then dropped. Evidence index:
  `C:/Users/User/.config/nakhoda/audits/2026-11-03-restore-drill/`.
- **Branch protection now requires five contexts**, including
  `Backup snapshot consistency (PostgreSQL)` (set 2026-11-03, read back; before/payload/after
  receipts in `C:/Users/User/.config/nakhoda/audits/2026-11-03-branch-protection/`). Every
  other setting was left as it was. Do not re-run this.
- **ADR-100 slice 1 is built** on `feat/pre-migration-checkpoint` (branched from the local
  docs checkpoint, so `38fedb0` / `26df7a1` / `a6a5ac9` travel with it): `BackupArtifactCreator`
  owns artifact creation and returns a receipt; `backup:pre-migration` locks, skips when no
  migration is pending, writes one verified checkpoint into `backups/pre-migration/` inside a
  180 s budget and exits non-zero; `backup:prune-checkpoints` owns retention outside the
  release path; per-attempt staging replaces `basename($key)`. ADR-100 is written as accepted.
- Gates on that tree: backend full suite **1260/1260, 4997 assertions, exit 0**; Feature
  1057/1057; focused backup suites 13/13; scoped Pint clean; six deliberate mutations each
  turned their named test red and the reverted tree is green
  (`C:/Users/User/.config/nakhoda/audits/2026-11-03-premigration-gate/mutation-summary.json`).
- **Nothing is pushed, no PR, no merge, and the Forge deploy script is unchanged.**

### Owner decisions locked this session — do not re-litigate without new evidence

- The gate is **fail-closed**: a failed checkpoint stops the deploy before `migrate --force`.
  Accepted cost: an R2 or database outage blocks releases.
- The gate is a **dedicated entry point**, not `backup:database --manual`. Rejected because
  that call writes to a namespace retention never prunes (one full dump per deploy), prunes
  scheduled artifacts as a release side effect, shares a staging basename across namespaces,
  and is invisible to the scheduler's `withoutOverlapping`.

### Next session — in this order

1. Read the diff, then push and open one PR. CI must show **five** checks on the exact head.
2. **Merge is a production deploy action, and it comes first.** The gate line must not be in
   the Forge script before the release that defines the command is live: the merge's own
   deploy would call a missing command and fail before activation.
3. Only after that deploy is active, add `$FORGE_PHP artisan backup:pre-migration || exit 1`
   immediately above `artisan migrate --force` (line 11 of 15) and read the script back. This
   is a separate approval; the Forge token can read deployments but cannot deploy. The gate
   then applies from the next deployment, whose release log must carry
   `Checkpoint backups/pre-migration/...`; prove activation by content hash of the changed
   files.
4. Then measure `chat:report-turns --days=7` on the current code and choose the gatekeeper
   class on that number, not the pre-fix 46 %.

### Explicit non-goals for the next session

- The rest of ADR-100 (abandoned-attempt sweep, second-host coordination, artifact
  orchestration), content debt, staging (ADR-065), R2 Object Lock, fresh-cluster restore and
  the OCR-purpose enum migration are unchanged and out of scope.
- No deploy, migration, settings change or R2 deletion without separate approval in that
  session. A checkpoint is a recovery point at snapshot time, not a zero-loss guarantee.
