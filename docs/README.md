# Nakhoda — documentation map

One screen for "which file do I read, and which one do I change". The rules behind this map
live in [development-workflow.md](development-workflow.md); this page only points.

## A new session reads, in this order

1. [../AGENTS.md](../AGENTS.md) — entry point and the non-negotiable rules; then the app's
   own `AGENTS.md` (`backend/`, `frontend/`) before touching that app.
2. [progress.md](progress.md) — **current state**, one page: where we are, what is true in
   production, what is open and in what order, what is not proved.
3. [SESSION-HANDOFF.md](SESSION-HANDOFF.md) — the **cursor**: what to do next. Empty of
   history by design.
4. [adr.md](adr.md) — decisions, when the task touches auth, retrieval, cost or schema.
   Its index at the top lists every ADR with its status.
5. [prd.md](prd.md) / [PRD-faraid.md](PRD-faraid.md) — what the product must do.
6. [development-workflow.md](development-workflow.md) — the decision-lock, documentation and
   release rules, including the per-build trigger matrix (§1.1).

## The map

| File | Layer | Job | Changes when |
| --- | --- | --- | --- |
| [progress.md](progress.md) | state | current state, rewritten each session | anything meaningful changes |
| [progress-log.md](progress-log.md) | evidence | append-only build history, five bullets per build | every build, after its evidence exists |
| [SESSION-HANDOFF.md](SESSION-HANDOFF.md) | cursor | what to do next | a session pauses mid-work |
| [adr.md](adr.md) | decisions | accepted decisions + rationale + status | a decision is made, changed or superseded |
| [prd.md](prd.md), [PRD-faraid.md](PRD-faraid.md) | requirements | what the product must do | requirements change |
| [development-workflow.md](development-workflow.md) | rules | document ownership, gates, release stages | the process itself changes |
| [deploy-runbook.md](deploy-runbook.md) | procedure | Forge/Vercel deploy and activation | a deploy step or prerequisite changes |
| [backup-runbook.md](backup-runbook.md) | procedure | backup, verification, restore drill | a backup or restore step changes |
| [recording-reliability-runbook.md](recording-reliability-runbook.md) | procedure | recording lifecycle release, recovery, failure surface | that procedure changes |
| [scheduler-heartbeat-runbook.md](scheduler-heartbeat-runbook.md) | procedure | scheduler, renewal and paid-expiry lane checks and independent alert drill | the probe or observer procedure changes |
| [chat-reliability-runbook.md](chat-reliability-runbook.md) | procedure | chat protocol compatibility, activation order and the checks that are allowed | the chat release procedure changes |
| [windows-local-setup.md](windows-local-setup.md) | procedure | local toolchain on this Windows machine, plus how to run the gates | the local setup changes (re-checked 2026-10-26) |
| [../design-system/MASTER.md](../design-system/MASTER.md) | contract | layout, spacing, radius, component specs | the design system changes |
| [production-baseline-2026-10-21.md](production-baseline-2026-10-21.md) | evidence | dated production audit | never (add a new dated report) |
| [chat-triage-2026-10-25.md](chat-triage-2026-10-25.md) | evidence | dated chat incident triage | never |
| [research/](research/) | evidence | faraid/takharuj verification notes behind the PRD | never (append a new note) |
| [archive/](archive/) | archive | superseded handoffs, verbatim or by immutable revision | when a handoff section is replaced |
| [chat-release-plan.md](chat-release-plan.md) | archive | the executed ADR-092 release plan | never — it says ARCHIVED in its header |

## Where a new document goes

- A dated investigation or audit → `docs/<yyyy-mm-dd>-<topic>.md`, written once, frozen with a
  "Snapshot" header that points at `progress.md`, and never edited afterwards. They stay in `docs/`
  because the append-only log already cites those paths.
- An operating procedure → `docs/<area>-runbook.md`, one per area.
- Anything superseded → `docs/archive/`, with a date in the filename. Reference its immutable Git revision instead of copying customer examples or private operational details.
- A decision → a new ADR in [adr.md](adr.md); never rewrite an accepted one, only its
  `**Status:**` line once the work ships.

## What a build touches

Two files for a routine build: one entry in [progress-log.md](progress-log.md) and the
affected blocks of [progress.md](progress.md). An ADR changes only when a decision changes, a
runbook only when a procedure changes, and the handoff only when a session pauses. The
authoritative table is [development-workflow.md §1.1](development-workflow.md#11-what-a-normal-build-must-touch).

## Not documentation, but read like it

- `../contracts/` — cross-app contracts asserted by a test in each app.
- `../tools/analysis/` — preserved read-only instruments; each has a README with its pitfalls.
- Keep private operational receipts outside Git; record only a non-sensitive check, date and outcome here.
