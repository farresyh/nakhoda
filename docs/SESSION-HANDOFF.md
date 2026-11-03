# Nakhoda — session handoff

Updated: **2026-11-03 (UTC+08), session close after the production restore drill**.
Current state: [progress.md](progress.md). The replaced cursor is archived verbatim in
[November archive](archive/session-handoffs-2026-11.md).

## Current cursor — drill done; next session builds the pre-migration checkpoint

### Already complete — do not repeat

- Production drill executed 2026-11-03 15:35 UTC+08 from release `81900099` with
  instrument fingerprint `a2da7184e45c664d9a76a7cbfa809702f07e196e441d8cc122e73d242799d59d`:
  artifact `backups/manual/nakhoda-20261103-073539.dump` (6,648,926 bytes, sha256
  `7f5134e9…`), same-snapshot manifest (46 tables, 319 indexes, `vector 0.8.6`), restored
  into scratch `nakhoda_drill_20261103153220_782f198fbaa54ba2` (oid 27830), verified
  against that manifest, then dropped. Readback: `nakhoda_drill_*` count 0, staging empty,
  instrument and receipt directories removed, `defaultdb` oid 16472 unchanged
  (46 tables, 576 chunks, 107 users).
- Evidence: `C:/Users/User/.config/nakhoda/audits/2026-11-03-restore-drill/`
  (`drill-result-summary.json`, `drill-receipt.jsonl`, `EXECUTION-PLAN.md`,
  `parent-verification/`). Harness: 37 lifecycle tests on Windows and Linux WSL, two
  provider-boot/fatal privacy scenarios, 13 lints, six release-hash pins, negative-checkout
  regression. DBRE, lifecycle and AppSec reviews each closed their findings first.
- Documentation recorded locally as commit `26df7a1` on `docs/record-backup-s1-release`
  (progress.md state blocks rewritten, one progress-log entry, dated ADR-099 Status
  outcome). **Not pushed, no PR, no second deploy.**
- Limits that still stand: same-cluster restore only (roles/tablespaces/`pg_hba`),
  `sslmode=prefer` rather than `verify-full`, provider recovery history not erased, no
  concurrent-load restore, no tamper-resistance claim.

### Owner decision taken this session — lock it before coding

The pre-migration checkpoint is **fail-closed**: if the verified manual checkpoint fails,
the deploy stops instead of continuing to `migrate --force`. Chosen deliberately over
"warn and continue"; the accepted cost is that an R2 outage blocks releases, which is
preferable to a migration with no restore point.

### Next session — in this order

1. Make `Backup snapshot consistency (PostgreSQL)` a required context. Read the current
   branch-protection settings first and change only that; it passes but is not enforced.
2. One PR, ADR-100 slice 1: the deploy runs `backup:database --manual` and halts before
   `migrate --force` when the artifact fails verification. Use the product command — never
   the drill harness, which stays a test instrument outside the repo. Fold `26df7a1`'s
   documentation into this PR so one release carries one evidence set. Prove the gate by
   mutation: remove it and watch the named test fail.
3. Then measure, before deciding new behaviour: `chat:report-turns --days=7` on the current
   code, and choose the gatekeeper class on that number rather than the pre-fix 46 %.
4. After the number: decide the leader-visible "published but not indexed" surface.

### Explicit non-goals for the next session

- The rest of ADR-100 (artifact service, orchestration, retention, process lock), content
  debt, staging (ADR-065), R2 Object Lock, fresh-cluster restore, and the OCR-purpose enum
  migration are unchanged and out of scope.
- No deploy, migration, settings change or R2 deletion without separate approval in that
  session.
