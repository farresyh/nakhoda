# Nakhoda — Development & Documentation Workflow

**Status:** Owner-approved working convention, 2026-10-21 (UTC+08).

Preserve the established flow: **discuss → lock decisions → build in slices → verify → record progress → PR/CI → approved release → production verification**. Every meaningful build/fix must be traceable; not every build needs a new ADR.

This document makes the existing [root agent rules](../AGENTS.md) and ADR-064 workflow explicit. It does not override accepted architecture decisions, introduce a `develop` branch/staging environment, change GitHub protection settings, or authorize any production action. If a proposed approach conflicts with an accepted ADR, stop and obtain a new decision instead of silently changing this workflow or the old ADR.

## 1. One purpose and authority per document

| Document | Owns | Update when |
| --- | --- | --- |
| [prd.md](prd.md) | Product scope, functional requirements and acceptance expectations: **what** the product must do. | Product requirements change. Not for routine implementation/version updates. |
| [adr.md](adr.md) | Significant accepted choices, rationale, alternatives, trade-offs and consequences: **why/how we chose**. May include build order. | A significant new decision is agreed, or an old accepted decision must be superseded. |
| [progress.md](progress.md) | **Current state**, rewritten each session: what is true now, what is open and in what order, what is not proved. | Any meaningful change to the state. Rewrite the affected blocks — never append a dated section. |
| [progress-log.md](progress-log.md) | **Build history**, append-only: one short entry per build (what changed, evidence, gates, release stage, what is not proved). | Every build, once its evidence exists. Newest first, five bullets maximum. |
| [SESSION-HANDOFF.md](SESSION-HANDOFF.md) | Resume cursor: what to do next, deliberate uncommitted work, blockers, owner instructions. | Pausing mid-work only. Rewrite the current section and move the replaced one to `archive/`. |
| [deploy-runbook.md](deploy-runbook.md), [backup-runbook.md](backup-runbook.md), [windows-local-setup.md](windows-local-setup.md) | Reproducible operating procedures and prerequisites. | A procedure/configuration requirement changes or a real execution reveals a correction. Distinguish a proposed procedure from a verified one. |
| Dated audit/investigation report, e.g. [production-baseline-2026-10-21.md](production-baseline-2026-10-21.md) | Point-in-time observations, evidence, limits and investigation targets. | Add a report for a substantial inspection; do not create a new report for every small task. |

Do not copy an entire ADR/audit into progress or handoff. Put a short status and link at the point of use. A skill helps an agent execute the project workflow; it is **not** a competing source of project decisions or release status.

### 1.1 What a normal build must touch

Documentation cost per build is fixed and small. A build that changes no decision and no
procedure edits exactly two files:

| Event | Files |
| --- | --- |
| Build/PR merged (routine fix or feature) | one entry in `progress-log.md`; the affected blocks of `progress.md` |
| A decision is made, changed or superseded | `adr.md` (new ADR); its `**Status:**` line once the change is released |
| An operating procedure changes | that one runbook |
| A session pauses mid-work | the current section of `SESSION-HANDOFF.md` (rewrite; archive the replaced one) |
| A dated investigation happens | a new `docs/<yyyy-mm-dd>-<topic>.md`, frozen with a "Snapshot" header that points at `progress.md`; never edited afterwards |
| Nothing changed | nothing |

Do not restate a PR body in the log, and do not restate the log in `progress.md`: the log
carries evidence, the state file carries what is true now, the PR carries the detail. At release closeout use the exact released revision to distinguish
merged code, deployed code, enabled flags and verified user access; do not infer one from another.
When archiving a handoff containing private examples or operations data, record its immutable
Git revision under `archive/` in place of publishing a fresh copy.

Keep the latest progress/handoff section authoritative for current state. Older entries retain their dates/history and do not establish that a service, version or test result is still current. When documentation and observed Git/runtime evidence disagree, record the discrepancy and the dated evidence; never rewrite an accepted decision to make the inconsistency disappear.

Audit reports remain historical snapshots. Close findings in progress/PRs with links back to the original report. If an observation was wrong, append an explicit dated correction/addendum rather than silently replacing the original evidence with a later healthy state.

## 2. Decide whether an ADR is required

### New ADR before implementation

Use an ADR when the work introduces or changes a significant product/architecture choice, for example:

- Tenant/auth/security boundaries, important API/data contracts or schema semantics.
- AI provider/routing, spend/retention rules, fallback behavior or important user-visible processing guarantees.
- Storage ownership, backup/recovery coverage, a new queue topology or a substantive delivery/idempotency strategy.
- A decision that contradicts or supersedes an accepted ADR.

Discuss owner-dependent choices first. Record context, the selected decision, alternatives/rationale, consequences, affected/superseded ADR sections, acceptance criteria and build slices where useful. Use the next available ADR number only once the decision is actually agreed; do not allocate one automatically for every audit finding.

Accepted ADRs are append-only. Do not edit/delete their Decision/Rationale/Consequence text. The existing root-rule exception permits a factual build-completion note on the `**Status:**` line, using the established format and pointing to progress. `Accepted` means the design was accepted, **not** that code shipped or production verification passed.

### Existing ADR reference, no new ADR by default

Routine dependency patches, small bugfixes restoring intended behavior, and operational tuning within the accepted design normally use the existing ADR references plus progress/PR evidence. A feature implemented under an already locked ADR does not require another ADR solely because a new build session starts.

Before coding, explicitly record the classification and why no new decision is needed. If investigation later reveals a significant design choice, pause that part of implementation and return to decision-lock. Do not use the label "bugfix" to bypass a real architecture/security/product choice.

Investigations may finish with findings only. Diagnosis is not permission to choose a new provider, change infrastructure or implement a speculative remedy.

## 3. Execution flow and gates

### A. Resume and scope

1. Read root AGENTS and the current progress entry; on resume, read the handoff. Read this workflow and task-relevant PRD/ADR sections, then the relevant app AGENTS before exploring/editing that app.
2. Inspect branch, HEAD, origin and dirty state. Preserve deliberate uncommitted changes. Work on a task branch, never directly on `main`; do not reset/stash/switch away from someone else's work merely to manufacture a clean checkout.
3. Agree the problem, intended outcome, acceptance criteria, non-goals and risk. Distinguish local implementation permission, external PR/push scope and production release permission.
4. Classify ADR-needed versus existing-decision work. Record a compact task plan in progress or the relevant ADR/PR; a small fix does not need another plan file or tracking system.

### B. Lock and slice

- Resolve owner-dependent trade-offs and lock any required ADR before implementation.
- Break substantial work into independently verifiable slices with clear dependencies and acceptance checks. Keep small fixes as one bounded task.
- Define compatibility, migration/configuration effects and rollback/recovery requirements before changes that could affect existing users/data.
- Select specialists only where their expertise adds value; do not spawn a review team for a documentation typo.

### C. Implement and verify

- Make the narrowest scoped change. Preserve unrelated behavior and tenant isolation; do not mix unrelated upgrades/refactors into a security fix.
- For code fixes, add appropriate regression coverage and run the focused checks plus affected application gates. For frontend/backend gate commands, use the current app instructions and checked-in CI, not a remembered command list.
- Record the actual command/check, relevant environment/version, tested revision or explicit dirty-tree scope, date, outcome and remaining limits. Separate fresh execution from old documentation and source-level inference.
- Meaningful code/security/operational changes get an appropriately bounded review. The coordinating agent validates reviewer claims and execution evidence; a builder's or specialist's self-report is not the sole proof of completion. Small docs-only changes can use local consistency/link/diff checks.
- Tests use safe local/test targets. A Vercel preview URL is **not** proof of isolated backend/database/storage; verify routing before interacting with it. Keep production credentials/customer data out of local tests and docs. Agree development keys/storage and any permitted spend before live integrations.

### D. Update documentation with the work

Before calling a slice complete or presenting a PR:

- Add one entry to `progress-log.md` (outcome, actual verification, release stage, what is not proved)
  and rewrite the affected blocks of `progress.md` so the state file stays true.
- Add a new ADR only if required; otherwise link the existing decision. Do not retroactively label an unapproved design accepted.
- Update PRD when requirements changed; update affected runbooks when operating procedures changed. Do not touch unaffected documents just to fill a checklist.
- Update handoff when pausing, including deliberate dirty work and what is authorized next.
- Keep substantive code, tests and the matching documentation in the same reviewed change where practical. A post-deploy verification result may be recorded in a subsequent documentation change; never predict that result in the pre-merge commit.

### E. PR, CI and approved release

- Follow ADR-064: short-lived task branch → scoped commit/PR to `main` → required backend/frontend CI checks pass → owner-approved merge. Obtain authorization for external writes; local build approval does not itself grant push/merge permission.
- Read the actual current checks/results. The ADR documents historical branch-protection limitations; do not assume GitHub will technically block an unsafe merge just because this workflow requires passing CI.
- `main` auto-deploys both applications. Merge is a production release action, including for documentation-only changes unless actual deploy configuration proves otherwise. This workflow introduces no separate manual deployment/promote step.
- Before merge, make release scope, config/migration needs, safe smoke checks and rollback plan clear. Operations such as restarts, migrations, restores or job replay require their own explicit approved scope; an accepted ADR or audit recommendation does not grant it.
- After merge, inspect actual backend and frontend deployment outcomes/revisions separately. Perform only the authorized smoke/operational checks. Record failures/partial rollout honestly; do not silently repair production or mark both apps healthy from one deployment's result.

## 4. Status and evidence rules

Track implementation/release stages explicitly in progress:

**planned/design-locked → built locally → verified locally → CI passed → merged → deployed → production verified**

These labels are evidence, not an automatic checklist that every task has already passed. Use `pending`, `blocked` or `not applicable` with a reason; do not equate a design decision with a successful test. For application changes, record backend/frontend stages separately if they differ. A local fix can be complete locally while release remains pending.

A minimal progress/PR record contains:

- Task/outcome and approved scope/non-goals.
- Decision reference: relevant ADR, or the reason no new ADR is needed.
- Slice/implementation state and affected app(s).
- Verification: check/date/environment/revision or dirty-tree scope, actual result and untested limits.
- PR/CI/merge/deployment references **when they exist**, otherwise explicitly pending.
- Risks/rollback requirements where relevant, blocker and next owner/agent action.

HTTP 200 does not prove authentication/feature health; backup objects do not prove restore; dependency-advisory matches do not prove runtime exploitability. Never use historical test totals as fresh evidence. Do not declare a whole task complete until its stated acceptance criteria are verified or an owner-approved scope change is recorded.

For docs-only work, verify changed links/references, decision consistency, diff hygiene and preservation of existing changes. Do not run application/production operations merely to validate prose, and do not claim functional tests were rerun. Required configured CI still applies before an eventual merge.

## 5. Applying this workflow to the October 21 audit

The owner approved **this documentation workflow**, not blanket implementation/release of all findings. The audit is input to separately scoped work:

- **Dependency patch:** maintenance under existing decisions; fresh audits/review/CI/release evidence, not an ADR solely for patch version numbers.
- **Recording queue:** configuration correction may use existing ADRs; a substantive topology/ownership/idempotency choice must be discussed and locked if needed.
- **Chat errors:** diagnose using bounded, redacted evidence before selecting a remedy. No speculative provider switch or paid replay.
- **Source-document storage/recovery:** explicitly settle coverage and the ADR-029 assumption gap; record a superseding/clarifying decision and update affected runbooks before implementation.
- **OCR:** start from ADR-090; changes to retry/processing/completeness guarantees need decision review rather than an unrecorded behavior change.

Do not manufacture one ADR per finding, consolidate unrelated decisions into an oversized ADR, or reorganize the historical document archive as a prerequisite to addressing urgent issues. Preserve the existing ADR numbering/history; add only the documentation the scoped work actually needs.
