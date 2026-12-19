# Nakhoda — session handoff

**Resume from the 19 December 2026 baseline.** Read [current state](progress.md) for the production release and activation boundaries. No application release, customer change or configuration change is part of this documentation handoff.

## Next session

1. **Close the release-governance discrepancy.** On 19 December, six jobs ran successfully but only five were in the branch protection required-check list: `Console subscription corrections (PostgreSQL)` was absent. Recheck the live rule against [CI](../.github/workflows/ci.yml) before proposing a change. Record the comparison and propose the *specific* protection change separately; do not change rules on a docs PR.
2. **Prove someone receives a scheduler alert.** Identify the responsible operator, intended destination and independent observer. Follow the [heartbeat runbook](scheduler-heartbeat-runbook.md) on a separate synthetic monitor, with the expected billing lane states. Completion means a human receives one DOWN and one RECOVERY with recorded times, including a renewal-only failure case. Do not stop production scheduling to produce evidence.
3. **Before expanding the pilot**, use the [backup runbook](backup-runbook.md) for a clean, independent recovery exercise with synthetic records, restricted app credentials and representative private assets. Agree recovery targets and measure them. Use a separate end-to-end concurrency test for capacity; neither CI counts nor the recovery drill measure load.

If scope switches back to the product, decide the next outcome with the owner. Recording-to-Roleplay is already released; a broader coaching redesign has no reserved ADR number. ADR-102 belongs to Life First and ADR-103 to manual billing corrections. Previous session context is [archived](archive/session-handoffs-2026-12.md); do not resume old release candidates from it.
