# Nakhoda — current state

**As of 19 December 2026 (Malaysia).** Last verified production application release: [#149](https://github.com/farresyh/nakhoda/pull/149), [`2035efe`](https://github.com/farresyh/nakhoda/commit/2035efe370d5816340e13b7b01a98824a43e7dad). This is a dated baseline, not a live dashboard. For CI and deployment receipts, see the [build log](progress-log.md); for the next session, see the [handoff](SESSION-HANDOFF.md).

## What is available

| Area | What users can do now |
| --- | --- |
| Knowledge Library & Assistant | Leaders can test one saved draft privately before publishing. Agent answers use current approved content; example replies are scripts, not product facts. Instant FAQ answers and their source are saved together. Shared reads expose approved content and display attribution, not private authoring details. [FAQ](https://github.com/farresyh/nakhoda/pull/138) · [answer sources](https://github.com/farresyh/nakhoda/pull/140) · [backend release](https://github.com/farresyh/nakhoda/pull/141) · [draft preview](https://github.com/farresyh/nakhoda/pull/142) · [shared reads](https://github.com/farresyh/nakhoda/pull/143) |
| Agent workspace | Recording Analysis can open a fictional practice scenario from a reviewed objection; ordinary Roleplay still supports scenarios chosen by the agent. Client Tracker is a separate, agency-scoped workflow. The practice shortcut does not establish improved coaching outcomes. [Roleplay](https://github.com/farresyh/nakhoda/pull/139) · [Client Tracker](https://github.com/farresyh/nakhoda/pull/127) |
| Identity & Console | Account setup uses recipient-owned links, browser routing follows verified sessions, and interactive AI calls require verified funding. Admins can correct manual payment records without fabricating a second receipt. After valid credentials, confirmed paid expiry has role-appropriate sign-in guidance; other holds are not labelled non-payment. [setup](https://github.com/farresyh/nakhoda/pull/131) · [sessions](https://github.com/farresyh/nakhoda/pull/135) · [AI funding](https://github.com/farresyh/nakhoda/pull/136) · [corrections](https://github.com/farresyh/nakhoda/pull/124) · [notices](https://github.com/farresyh/nakhoda/pull/146) |
| Agency tools | Agency modules include Faraid and JW Calculators. The Majestic ACP estimator accepts **monthly or annual base contribution**, not the gross payment. It shows annual, conditional cash payments, not investment growth, a guaranteed payout or an official benefit illustration. [module](https://github.com/farresyh/nakhoda/pull/147) · [frequency](https://github.com/farresyh/nakhoda/pull/148) |

## Deployed is not the same as enabled

| Control | Latest verified production state | Boundary |
| --- | --- | --- |
| Manual renewals & paid expiry ([#144](https://github.com/farresyh/nakhoda/pull/144)) | Service-period enrollment **ON**; paid-expiry auto-suspend **ON**. | Recording an early payment does not replace today’s tier. Service periods use inclusive Malaysia dates. A policy-owned expiry is distinct from a manual hold; the ledger is not proof of bank settlement. |
| Scheduler and billing heartbeat ([#145](https://github.com/farresyh/nakhoda/pull/145)) | Probe code deployed; monitoring **OFF** at last verification. | An isolated drill demonstrated detection and recovery. No verified production observer-to-operator alert delivery or uptime SLA. Monitoring is a separate control from billing enforcement. |
| Majestic ACP access ([#149](https://github.com/farresyh/nakhoda/pull/149)) | Selected agency-wide access and individually approved leader grants only. | A deployment or group membership alone grants nothing. A named grant does not enable peers, other tools, or override account/organization restrictions. Recorded grants are not a count of usable accounts. |

## Readiness and remaining work

The evidence supports **an assisted paid pilot**, not a self-service scale or enterprise assurance claim. The latest release passed all six [main CI jobs](https://github.com/farresyh/nakhoda/actions/runs/50323794057); successful checks are not the same as required branch rules. The [handoff](SESSION-HANDOFF.md) orders the next checks.

- **Release governance:** reconcile required checks with the checks actually run. Treat independent review and merge policy as separate from CI success.
- **Operations:** prove external alert delivery and recovery on an isolated monitor, and restore into an independent environment with the application role and private files. A verified database checkpoint is not a full-service recovery drill; production RTO/RPO are unmeasured.
- **Scale and quality:** limited synthetic database measurements are not concurrent end-to-end load tests. Knowledge fixtures and Roleplay smoke tests do not establish real-world answer or coaching quality. Recheck these before expanding usage or promising service levels.

Historical investigations, deferred product ideas and their original evidence remain in the [build log](progress-log.md) and [archived baseline](archive/session-handoffs-2026-12.md). They are not a second current backlog.
