# Nakhoda — session handoff

Updated: **2026-11-03 (UTC+08), after the first gated deployment and the chat-turn
measurement**.
Current state: [progress.md](progress.md). The replaced cursor is archived verbatim in
[November archive](archive/session-handoffs-2026-11.md).

## Current cursor — gate proven on the skip path; gatekeeper question closed; next real test is a schema release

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
- **The gate has run in production once**: deployment `81992776` (merge `74fd16d7`) printed
  `no pending migrations — no checkpoint needed`, then `Nothing to migrate.`, then activated.
  The skip branch is proved; the branch that creates a checkpoint is not, and neither is the
  branch that stops a deploy.
- **Chat measurement taken** on that release: 21 turns created / 21 terminal / 0 leftover /
  0 failed / no unknown statuses; statuses 15 `answered`, 5 `disambiguation`, 1
  `gatekeeper_match`; answered rate 0.75 (`15/20`); median 23 s, max 43 s over the 15 answered
  turns, and the printed `slow_share=0.38` divides those by all 21 terminal turns — 8 of 15
  answered turns were over 20 s (0.53), recorded as an open item. Gatekeeper decision: **no
  extra model call per turn** — 1 non-knowledge turn of 21 against 5 disambiguation turns.

### Owner decisions locked this session — do not re-litigate without new evidence

- The gate is **fail-closed**: a failed checkpoint stops the deploy before `migrate --force`.
  Accepted cost: an R2 or database outage blocks releases.
- The gate is a **dedicated entry point**, not `backup:database --manual`. Rejected because
  that call writes to a namespace retention never prunes (one full dump per deploy), prunes
  scheduled artifacts as a release side effect, shares a staging basename across namespaces,
  and is invisible to the scheduler's `withoutOverlapping`.

### Next session — in this order

1. **The next release that ships a migration is the first real exercise of the gate's artifact
   branch.** Watch its deployment log for `Checkpoint backups/pre-migration/…` with its sha256,
   and confirm the deploy still activates inside the 180 s budget. That is the only remaining
   production proof for ADR-100 slice 1; do not manufacture a dummy migration to get it.
2. The gatekeeper question is closed: **no extra model call per turn** (1 non-knowledge turn of
   21, against 5 disambiguation turns and a 23 s median). The lever is disambiguation and the
   library, so the next product work is content (148 open gaps) unless the owner redirects.
3. Re-run `chat:report-turns --days=7` once a week carries real volume (`n ≥ 100`) before
   treating 0.75 as a rate rather than a reading of two active days.
4. Fix the latency denominator (open item 11) with a RED test before any latency work: the
   printed share is 0.38 while 0.53 of answered turns were actually slow.

### Explicit non-goals for the next session

- The rest of ADR-100 (abandoned-attempt sweep, second-host coordination, artifact
  orchestration), content debt, staging (ADR-065), R2 Object Lock, fresh-cluster restore and
  the OCR-purpose enum migration are unchanged and out of scope.
- No deploy, migration, settings change or R2 deletion without separate approval in that
  session. A checkpoint is a recovery point at snapshot time, not a zero-loss guarantee.
