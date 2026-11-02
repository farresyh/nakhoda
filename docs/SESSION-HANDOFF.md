# Nakhoda — session handoff

Updated: **2026-11-03 (UTC+08)**. Current state: [progress.md](progress.md).
Replaced historical cursor: [archive/session-handoffs-2026-11.md](archive/session-handoffs-2026-11.md).

## Current cursor — S1 verified; push + PR approved, merge still gated

- Branch `fix/backup-snapshot-target`, base `9761b1a6` (released #108); no publication
  or production change. Prior #108 docs edits are preserved on this branch.
- Owner approved narrow LOCAL S1 under ADR-099, with no patchwork. Snapshot and pg_dump
  now use one catalog-owned explicit PostgreSQL source, resolved URL/endpoint/TLS settings,
  and repeatable-read/read-only snapshot. Early close and fail-closed lifecycle guards
  have regression coverage. ADR-100/retention/locking/Forge policies remain draft.
- Corrected gates: full SQLite 1242/4936, real PostgreSQL 5/17, backup group 56/170,
  scoped Pint/diff; seven mutations fail as intended and revert green. Full source
  fingerprint `e952855530a5846b83898f7bab55a28422d3e8f89f061e8537b637ff08caa854`;  later docs updates only. New dedicated CI job exists locally,
  not run or made required; existing four required names remain unchanged.
- Round 1's introduced test cleanup/alternate-env blocker was reproduced and fixed by
  separate context `deleg_cb3b45e8`; parent verified receipts and final full/PG gates.
  Cleanup now requires owned resources; pure lifecycle tests have their own synthetic
  guard root and also pass with a nonempty outer dotenv. No production code change from
  this review fix. Guard still runs; it is not stubbed or disabled.
- Independent round 2 `deleg_d59c7ad5` passed with no security/logic blockers or
  suggestions. Parent verified reviewed-diff SHA256
  `f419468943c48dff5bffcc21036a1de33c17d9ced88d22d7e4fd9543ccce1248`
  and matching functional gate bytes. No further review loop required.
- Owner subsequently approved **push branch + create PR for CI only**. Do not ask for
  those two actions again, and do not interpret that approval as merge/production or
  changing required checks. This is the pre-publication checkpoint: read the existing
  branch PR and exact-head checks for final publication/CI evidence on resume.
- Next owner gate is merge/release approval after green CI. One in-flight release:
  close S1's approved release before S2/Forge hook work. See `review-round-2.json`,
  `corrected-gates-index.json`, `corrected-mutation-summary.json` in the evidence directory.
- Evidence/proposal/harness outside Git:
  `C:/Users/User/.config/nakhoda/audits/2026-11-03-pre-migration/`.
  The local PostgreSQL test database is `nakhoda_backup_test` inside the existing container;
  no production env/storage copied. The owned empty database was dropped and its absence
  verified; `run-s1.py` recreates it when the PostgreSQL suite is rerun.
- Not proved: real dump/restore/upload, live TLS or production behavior. No production
  artifact failure has been established; the earlier successful restore remains evidence.
- Content separate owner work; staging remains ADR-065's accepted deferral. No retries of
  historical failed jobs, paid calls, production SSH or implicit release permission.
