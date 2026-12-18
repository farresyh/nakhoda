# Nakhoda — current state

Last updated: **2026-12-17** (agency sign-in notices, verified locally).

## Where we are

- **Jadual Anggaran ACP:** annual-base schedule live in [#147](https://github.com/farresyh/nakhoda/pull/147), gated by verified agency membership and both JW Calculators and ACP module flags. A follow-up for monthly-base input and clearer contribution/certificate terms is verified locally only. No flags, funding logic, or database changes in the follow-up. See the [build log](progress-log.md).

- **Agency sign-in notices, local candidate:** verified credentials for a blocked member now stay on the sign-in form. Confirmed paid expiry uses role-specific renewal copy; manual or unconfirmed cases do not request payment. Existing sessions are still revoked, and the user re-enters credentials for an explanation. No migration, billing change, or public support endpoint. See the [build log](progress-log.md).

- **Manual payment service dates (ADR-121), local candidate only:** early renewals no longer change today’s tier on enrolled organizations. Enrollment defaults off; no historic backfill, production changes, or automatic activation of paid expiry. See the [build log](progress-log.md) and [release gates](deploy-runbook.md#manual-subscription-service-periods-adr-121).

- **Shared Knowledge reads (ADR-030), local candidate:** read-only agency partners receive display attribution and released content. Owner-only provenance and pending versions stay in the owning agency; catalog reads and category reorder use the same display contract. No release or migration for this change. See the [build log](progress-log.md).
- **Knowledge Library draft test (ADR-120), live in [#142](https://github.com/farresyh/nakhoda/pull/142):** an owning leader can test one saved draft and review supporting excerpts before publishing. Unsaved fields are reviewable, not silently tested. Deployment and both sets of CI were verified on `70ca261`; the AI flow was tested with synthetic local fixtures, not by running production inference.

- The recording-to-Roleplay pilot (ADR-116) is verified locally: from an objection card, the member chooses a fictional exercise and difficulty and previews the customer opening. The session starts without a model call or recording data; later turns use normal Roleplay. Additive nullable column only, no backfill, no production release. See the [build log](progress-log.md) for the 360 px and privacy checks.

- **Instant FAQ (ADR-117), verified locally:** an exact answer and its reference now commit together. An interrupted write leaves no completed answer in history; a replay does not duplicate sources. No migration. Phase 2 removes the temporary write fallback after both phase-1 live builds and the drain window (ADR-118). See the [build log](progress-log.md).

- **Interactive AI funding (ADR-115), locally verified:** existing member tools run only with an explicit platform decision or the agency's required key. Authoring tools also require Laravel's existing leader decision. A temporary lookup failure asks the caller to retry, never to switch payers. No migration, new subscription rule or background recording change. Deploy the additive backend route before the frontend when possible; see the [build log](progress-log.md) for compatibility, tests and limits.

- **Browser session continuity (ADR-114), local release candidate:** closing the tab does not end an otherwise valid session. Genuine activity renews the routing hint with Laravel's idle deadline. A temporary profile outage shows retry rather than signing the user out; a real expiry or explicit sign-out still requires login. No migration, session wipe, role or lifetime change. See the [build log](progress-log.md) for scope and evidence.

- **Automatic receipt cutoff (ADR-113 follow-on), locally verified:** after choosing a rule and entering expiry, the agent sees the last receipt date before submitting. The same server calculation determines the final timing outcome. No migration, leader setup change or effect on ordinary chat. Release pending CI and production verification.

- **Renewal receipt deadline, live in #133:** the Knowledge Library now supports a dedicated leader-authored rule whose number of calendar days belongs to the approved version. The Knowledge Assistant offers a separate, read-only check using agent-entered receipt and expiry dates. It neither generates an AI reply nor states that renewal was approved. Existing documents and chat retrieval are unchanged. The migration is additive/nullable, with no backfill or automatic conversion. Synthetic staging and the release approval/checks are tracked separately.


- **Account setup (ADR-111), local release candidate:** authorized issuers send one-time links; the backend enforces pending-account access and invalidates prior sessions on credential replacement. See the [build log](progress-log.md) for the synthetic validation and its limits.
- **Approved answer evidence (ADR-110), merged in #130:** publishing, withdrawing and updating the index share one lock. A matching FAQ with no answer uses approved content or the existing insufficient-evidence reply. No migration, re-index of existing data for this change. See the [build log](progress-log.md) for tests.
- **Paid expiry (ADR-108/109), verified locally:** the platform console previews recorded coverage as of today in Malaysia. The last recorded day is inclusive and grace is zero. Automatic suspension and renewal-based reactivation are off by default; release approval does not activate them. The migration adds an empty audit table and does not backfill billing data. See the [build log](progress-log.md) for local tests.
- **Roleplay turn recovery (ADR-106), local only:** a retry or refresh can recover the same send and its staged reply; the transcript never publishes only one half of a new turn. Verified on actual Next.js/Laravel/loopback PostgreSQL with a fake provider and a first-turn save failure. A new send still gets its own identity. No real provider charge proof, production migration or deploy.
- Web-search privacy PR #123 merged at `9174f37`; post-merge CI passed 5/5 and Vercel reported deployment successful. Public sign-in returned HTTP 200; no actual provider call or customer workflow was exercised.
- Released Console Ops ([#124](https://github.com/farresyh/nakhoda/pull/124), `37a22fc`) retains all five mobile destinations and adds explicit confirmation and useful failure feedback to high-impact organization actions. A read-only MY-time coverage view shows paid-through dates, due soon, overdue, gaps and genuine upcoming coverage independently of access.
- ADR-103 adds audited tier/date correction and void to existing manual payments, expected revision checks and same-period duplicate guards. The local Tier 1 to Unlimited case passes without creating a new payment, touching access or losing the receipt. No production rows were cleaned, no auto-suspend added, no payment/refund integration.
- **Verified locally:** 1,264 backend tests / 5,049 assertions on isolated SQLite with locked Laravel 13.30.0 and scoped Pint; 162 frontend tests (14 Console, 106 chat, 28 recording, 14 calculator) on locked Next 16.3.8, lint, typecheck and build (58/58 pages). Chrome loopback/synthetic UI covered mobile nav 320/360/390 (shell fixture), actual 360/390 pages, coverage filters, suspend confirmation/failed request, and the correction form.
- **Release evidence for #124:** all six post-merge CI jobs passed; Forge deployment `85603890` completed, with a verified pre-migration checkpoint before the correction migration. Vercel succeeded. Public console sign-in and API health returned 200. No real customer billing workflow was exercised.
- **Receipt #125:** Merged at `98480c4` under ADR-104. Attaches a missing receipt to an existing payment; no new payment or entitlement change. Recorded local receipt verification: 1,274 PHP tests / 5,141 assertions, 17 Console tests, lint, build and loopback 360 px upload flow with a fake PDF. Production deployment verification is separate from the directory work.
- **Organization directory (ADR-105), live:** [#126](https://github.com/farresyh/nakhoda/pull/126) merged at `4332502`; Forge, Vercel and all six post-merge checks passed. Server-side name/code search, bounded pages and search-wide billing counts without a migration or access change.
- **First stability release, deployed** ([#127](https://github.com/farresyh/nakhoda/pull/127), `79d2051`): unpaid-trial expiry rechecks under the billing lock (ADR-044); Client Tracker uses server pages, whole-result sorting and independent import matching (ADR-107); the mobile tabs and More dialog preserve fit and keyboard focus (ADR-048/076). No migration, paid-expiry policy change, or access reactivation. See [build log](progress-log.md) for local evidence.

- Prior hardening baseline (`#115`–`#118` at `ad2ef95`): all **five** post-merge CI check-runs (`Backend (Laravel)`, `Backup snapshot consistency (PostgreSQL)`, `Chat completion replay (PostgreSQL)`, `Recording concurrency (PostgreSQL + Redis)`, `Frontend (Next.js)`) passed on `ad2ef95`, Vercel status reported `Deployment has completed` (`HkXS8yo5znHvhnWyr3oVPYtQRSG4`), and owner confirmed Forge backend deployment completed.
- Authenticated read-only browser smoke check on `https://account.appnakhoda.com` (Leader role, `GET /api/me` HTTP `200`, sign-in `/signin` also checked `200`) confirmed clean console/runtime rendering and zero `4xx`/`5xx` XHR responses across `/`, `/faraid/cases`, `/support`, `/roleplay-scenarios`, `/leader/knowledge-items`, and `/tools` (`calc=life_first`). `console.appnakhoda.com` (`platform_admin`), agent-role live sessions, write mutations, and paid `/llm/*` turns were not exercised.
- Historical production anchor (#102–#110, #113): Forge deploy `82081218` at `7687cab` and earlier deployment table remain recorded in [progress-log.md](progress-log.md); content hashes and Forge deploy-log readback are not accessible from this host (no SSH path/Forge log scope).
- Every app deploys from `main` automatically (Forge for `backend/`, Vercel for
  `frontend/`). The previous session shipped five fixes, one release at a time, then
  #108 removed build-time font downloads; #109 corrects backup source/snapshot ownership:

  | PR | merge SHA | deployment | what changed for a user |
  | --- | --- | --- | --- |
  | #102 | `0eb95ef9` | Forge `81326110` | OCR pages and web-search answers stop costing $0 on the usage report |
  | #103 | `3c8c53b6` | Forge `81331706` | publishing an edit can no longer leave the item with nothing to answer from |
  | #104 | `a50a055c` | Forge `81345688` | a partly-read scanned PDF says so; a broken scanner is no longer reported as a bad file |
  | #105 | `ef961203` | Forge `81349376` | an empty answer is no longer saved as a finished one; four fail-open paths log their status |
  | #106 | `a51e5fc1` | Forge `81356042` | the stuck-message sweep exits non-zero and marks the scheduler when a row cannot be converged |
  | #108 | `9761b1a6` | Forge `81359233` | both builds stop depending on a remote font download; the frontend keeps Outfit locally |
  | #109 | `00025433` | Forge `81900099` | dump and manifest use one resolved source and one repeatable-read snapshot; unsupported/missing state fails closed |
  | #110 | `76bc5870` | Forge `81978746` | a deploy now writes one verified checkpoint before `migrate --force`, and stops if it cannot |

  Rows #102–#108 retain their historical evidence. #109 has fresh deployment-file
  hash readback (3/3), both alias/HTML identities and HTTP probes. Four queue workers
  point into the new current release; the scheduler and shared storage remain present.
  This proves activation/process layout, not completion of every queued job.
- The font-download failure observed on 2026-10-26 was resolved by #108 (merged
  2026-10-28, UTC+08). Both local builds passed in that session; the served frontend
  preloaded the two vendored Outfit files and its latin font returned 200 / 32,292
  bytes. Those runtime observations are historical, not re-run on 2026-11-03. This
  removes the font dependency, not every network dependency in a deployment.

## Slice S1 — released #109; production backup/restore drill executed and verified

- Owner approved local S1, then push/PR and finally production release. This restores
  ADR-099's existing same-source/same-snapshot invariant; no new ADR was needed.
  ADR-100, retention, process locking and the Forge hook remain unaccepted proposals.
- Code checkpoint `9efdb83`, published head `6ed6cc3`, squash merge `00025433` (PR #109).
  Publication and post-merge CI evidence are recorded in the PR; the follow-up here is
  documentation only and must not be mistaken for another unshipped S1 code change.
- `BackupCatalog::configuration()` owns the same explicit, cached PostgreSQL source used
  for snapshot/counts; pg_dump uses its Laravel-resolved settings and TLS options rather
  than reading a second raw configuration. Snapshot is explicitly REPEATABLE READ READ
  ONLY; missing snapshot/ambiguous target fails closed, callers' transactions are not
  nested, and the snapshot closes after dump+counts, before validation/storage.
- Corrected-tree local gates: SQLite Unit/Feature **1242 tests / 4936 assertions**
  (unchanged-code baseline 1219 / 4867), separate PostgreSQL 16.15 suite **5 / 17**,
  focused backup group **56 / 170**, scoped Pint and diff checks passed. Seven deliberate
  mutations fail their named tests; reverted copy passes again. Tests run from sanitized
  copies on isolated `nakhoda_backup_test` in the existing local container. No new
  container/package. The initial baseline copy omitted views/contracts; corrected before
  attributing failures. Full dirty-tree fingerprint `e952855530a5846b83898f7bab55a28422d3e8f89f061e8537b637ff08caa854` identifies the corrected
  functional gates; subsequent docs updates do not change those application/test bytes.
- Review round 1's introduced harness blocker is corrected: runtime identity and successful
  probe creation gate destructive cleanup; caller-owned resources survive failed setup;
  alternate dotenv/cache paths fail before bootstrap. New pure lifecycle tests also pass
  with a synthetic nonempty outer `.env`, as in CI. Default tests use their own synthetic
  checkout root without bypassing the guard. Parent verified child RED/GREEN receipts and
  reran full/focused/Postgres gates. Independent review **round 2 passed**, no security/logic blockers or suggestions.
  Parent verified the exact reviewed diff still matches executed functional gates.
- The dedicated PostgreSQL backup CI job passed both the PR head and merge SHA,
  alongside the four existing jobs. Branch protection now requires **five** contexts,
  including `Backup snapshot consistency (PostgreSQL)` (set 2026-11-03, read back after the
  change); force-push, deletion and review settings were untouched.
- Drill S1 (2026-11-03, 15:35 UTC+08) ran the released path for real: one manual dump,
  restored into scratch database `nakhoda_drill_20261103153220_782f198fbaa54ba2`
  (oid 27830) and verified against its own manifest, then dropped. Result: attempt,
  artifact, restore, file-cleanup and database-cleanup all true, `unknown_creation`
  false, exit 0. Independent readback: `nakhoda_drill_*` count 0, scratch oid absent,
  staging empty, instrument/receipt directories removed. `defaultdb` identity unchanged
  (oid 16472, 46 tables, 576 servable chunks, 107 users).
- Drill limits: same cluster, so roles, tablespaces and `pg_hba` stay a fresh-cluster
  exercise; configured TLS is `prefer` (an encrypted session was observed, not
  `verify-full`); the provider may retain the dropped scratch copy in its own
  recovery history; no restore under concurrent load.
- R2 listing read after the drill: the new manual pair `backups/manual/
  nakhoda-20261103-073539.dump` (6,648,926 bytes) and its `.json` manifest is now the
  newest artifact; its manifest hash matches the receipt and the bytes verified before
  restore. The earlier 2026-11-01 scheduled dump is unchanged and nothing was pruned.
- Evidence: [production release readback](https://github.com/farresyh/nakhoda/pull/109#issuecomment-6586166007),
  [post-merge CI](https://github.com/farresyh/nakhoda/actions/runs/41507273293); local index
  `C:/Users/User/.config/nakhoda/audits/2026-11-03-s1-release/00-release-evidence-index.json`.
  Local build/review receipts remain under `2026-11-03-pre-migration/`.

## ADR-100 slice 1 — released #110; the gate line is in the deploy script

- Squash merge `76bc5870` (PR #110). Forge deployment `81978746` finished at that commit
  (13:35:57Z → 13:36:27Z). All five post-merge CI checks passed on the merge SHA and
  `refs/heads/main` was read back equal to it. The PR carried five commits: the ADR-100 code,
  ADR-100 itself, the progress/progress-log update, and the drill session's documentation.
- Deploy script edited 2026-11-03 and read back: **16 lines**, with
  `$FORGE_PHP artisan backup:pre-migration || exit 1` on line 11 and
  `$FORGE_PHP artisan migrate --force` on line 12, every other line unchanged. The API token
  cannot write the script (`PUT` → 403 "Invalid scope(s) provided"), so this was a dashboard
  edit and the readback is what proves it landed. Cosmetic: lines 3-16 carry two leading
  spaces and the file no longer ends with a newline; harmless to bash.
- The command exists in the live release: a read-only
  `php artisan list | grep -c backup:pre-migration` returned `1` (owner-reported; not
  independently re-run here).
- **What this means:** from the next deployment onward, `migrate --force` cannot run before a
  verified checkpoint exists, or before the gate proves no migration is pending. It does not
  apply retroactively to `81978746`, which ran without it.
- **Not proved:** no deployment has exercised the gate in production yet. The first one is the
  release carrying this documentation; its log must show either
  `no pending migrations — no checkpoint needed` or the `Checkpoint backups/pre-migration/…`
  identity. The deployment-log endpoint is outside the token's scope (403), so that line is
  read in the dashboard.

**Observed on deployment `81992776` (merge `74fd16d7`, 2026-11-03 15:30Z):** the log printed
`no pending migrations — no checkpoint needed`, then `INFO Nothing to migrate.`, then
`Activating release` / `Restarting queue workers` / `Deployment complete`. The gate ran on the
host, answered "no pending" against the live migration history, created no artifact, and the
release went through. What that leaves unproven is narrow and stated: the branch that creates a
checkpoint, and the branch that stops a deploy.

## Chat turn metrics — first measurement on the post-#105 code (2026-11-03)

`chat:report-turns --days=7` on release `74fd16d7`, window 2026-10-27..2026-11-03:

- 21 turns created, 21 terminal, 0 leftover, 0 failed turns, no unknown statuses — the
  one-owner terminal contract holds. 18 of the 21 arrived in the last two days, so this is two
  active days and five quiet ones, not a steady week.
- Statuses: 15 `answered`, 5 `disambiguation`, 1 `gatekeeper_match`. Answered rate **0.75**
  over a cohort of 20 (`15/20`); the two active days alone are `15/18` (0.83).
- Latency: median 23 s, max 43 s over the 15 answered turns. The printed `slow_share=0.38`
  **understates** it: the numerator counts answered turns over 20 s (8 of 15) but the
  denominator is every terminal turn (21), so the honest share of answered turns that were
  slow is 8/15 = 0.53. Recorded as an open item; the reading, not the print, is what the
  latency work should start from.
- **Gatekeeper class decided: no extra model call per turn.** Non-knowledge traffic is 1 turn of
  21 (≈5 %), while the real non-answer class in the same window is disambiguation — 5 of 21
  (≈24 %) — which a gatekeeper cannot fix. A sequential classification call would slow the 95 %
  of turns that are real questions, on a path already at a 23 s median, to save one turn a week.
  Revisit when a week carries enough volume to separate 5 % from 20 % (`n` ≥ 100), or if a
  deterministic pre-check can catch greetings and fragments without a paid call.

## Analyze a Recording — speaker roles and language fixed (ADR-101, 2026-11-04)

Measured on one real 20.5-minute recording (`Kampung Padang Behor`, Malay with a Kelantanese
accent, mono 48 kHz AAC 65 kbps). Evidence and instruments:
`C:/Users/User/.config/nakhoda/audits/2026-11-04-recording-accuracy/`.

- **What was wrong.** The service split every recording at 600 s and labelled `speaker_0` as
  `[Ejen]`. Each segment's diarization restarts, so that label meant a different person per
  segment. The client spoke first in this recording (owner-confirmed), so minutes 0-10 and the
  final 30 s stored the client's words as the agent's — the discovery half that pillar 1 and the
  client profile are built from. Each 10-minute segment also came back `ind` (Indonesian,
  probability 0.45-0.56) for Malay, and the split dropped ~2% of the words and mangled the tail.
  Stage 1 (`gpt-4o`) inherited the inversion and added its own role errors, so the analysis layer
  cannot be relied on to repair it.
- **What changed (ADR-101).** One request per recording instead of N; the request asks for
  `detect_speaker_roles=true` and maps `agent -> [Ejen]`, `customer -> [Klien]`, other ids ->
  `[Klien]` with a distinct-count log; `language_code` from the org's first enabled language;
  keyterms from `config/recording.php`; and a response carrying neither role fails the job instead
  of storing a guessed transcript. `MAX_CHUNKS`, the split path and its tests are gone.
- **Same file, before and after** (both formatted by the shipped formatter; before = the old
  three-segment path rebuilt from its own stored responses, after = the patched service run
  locally in 41.7 s):

  | | before | after |
  | --- | --- | --- |
  | first turn | `[Ejen]: Dia, dia, dia macam ni, dia rajinlah.` (the client) | `[Klien]: Dia, dia, dia macam ni, dia rajinlah.` |
  | last turn | `[Klien]: Okey, lima dua babi.` | `[Ejen]: Okey, nak buat bagi` |
  | language | `ind`, 0.45-0.56 per segment | `msa`, 1.00 |
  | tokens / turns | 4,135 / 348 | 4,209 / 372 |
  | requests | 3 | 1 |

- **Local gates.** Backend suite **1257 / 1257, 4888 assertions**, exit 0; focused
  `Recording|ElevenLabs` 66/66; scoped Pint clean. Six former chunk-path cases went with the path
  (nine-chunk rejection, split-without-outputs, prior-chunk time, and the split rows of the
  conversion and timeout providers) and four arrived (one request for a 20-minute file,
  client-first labelled `[Klien]`, a response without roles failing closed, the
  language/keyterm payload).
- **Released and exercised.** Squash merge `7687cab` (PR #113), five of five post-merge checks
  green, Forge `82081218` finished at that SHA, and afterwards `/up` 200, signin 200, console
  200, chat 307 anonymous and 409 at the no-protocol gate.
- **One real upload has run it** (recording 63, 2026-11-04): the owner listened to the first five
  minutes and reported the transcript matches what the client actually said, and the first turn
  is `[Klien]` where the old path had `[Ejen]`. The stored row and the Stage-2 report were not
  read back here, so this is the owner's listening, not a database readback.
- **Not proved.** Word error rate (no human reference transcript); a 90-minute single request
  (proven at 20.5 minutes); a three-voice meeting; role detection on other accents.

## Analyze a Recording — the coaching layer (ADR-102, design in progress, nothing shipped)

ADR-101 fixed who-said-what; the owner then reported the *coaching* is still wrong on the same
recording: the report quoted `[Ejen]: Siapa tinggal?` and concluded the agent "only asked short
questions and failed to explore the real financial impact", while the agent had asked the
consequence question about a minute later and the client answered with a disclosed hibah.

- **Instrument.** A 12-step checklist derived from the embedded methodology, reviewed
  independently by three Agency specialists (Sales Coach, Discovery Coach, Prompt Engineer), then
  extended with external evidence: BNM's *Prohibited Business Conduct* policy document defines
  pressure as repeated solicitation after a consumer communicates disinterest (9.5(a)), not as
  vocabulary, and LAER (Carew International) is the standard objection-handling structure.
  Evidence: `C:/Users/User/.config/nakhoda/audits/2026-11-04-recording-accuracy/`.
- **Owner decisions (2026-11-04).** Step 10 becomes behaviour: no manufactured deadline, a
  factual consequence stated once, and no re-solicitation after a decision — one clarifying
  question allowed, a second pitch not. Step 13 (LAER) is added and owns the
  `objection_handling` pillar, which previously had no steps and could only score 0/0. A single
  factual loss statement is acceptable house style.
- **Measured on recording 63's transcript, three variants, one pass each.** v2 (single grading
  pass) flagged 8 steps and still missed both the repeated pitching and the unhandled objection;
  its coaching items went to a boundary artefact instead of the real gaps. v3 (added step 13,
  rewrote step 10) graded steps 10 **and** 13 `done` — both wrong. v4 (an inventory pass, then
  grading with that inventory injected) got steps 10, 13 and 11 right and produced the two
  findings the owner wanted, but flipped steps 6-9 to `done` although no gap, premium, fit or
  exclusion was ever discussed, and one gap cited a client turn, which the contract rejects.
- **Conclusion.** One grading call over 384 turns cannot hold 13 standards: every prompt fix
  moved the error somewhere else. The blocker is the architecture, not the wording. Proposed
  next design: one small call per step with the transcript as a cached prefix (~USD0.30-0.40 per
  recording), evidence validated in code, one retry on a rejected finding.
- **Still open:** per-step grading versus the two-pass shape; whether the report keeps four
  pillar scores (recommendation: keep, computed in code with the denominator printed). No ADR-102
  has been written and no analysis code has changed.

## Historical production aggregates (2026-10-26; not re-measured by the #109 release)

- Knowledge index: **576 servable chunks / 57 versions**; `approved_content` max 600
  characters with 0 over target; 14 `question_variations` and 17 `customer_response_example`
  rows still above 600.
- Chat volume: ~7 assistant rows/day over the last 7 days (chat + builder together).
- `unanswered_questions`: **148 open**, 15 of them new in the last 7 days, and only 5 ever
  published as knowledge — content debt is the dominant product gap.
- `failed_jobs`: **44**, all on the `default` queue, nothing since 2026-09-29 (pre-ADR-091
  history, triaged and deliberately not retried). `queue:assert-clean` covers new ones.
- Recordings: 27 completed, 16 ready_for_review, 2 failed (a 2026-08-18 provider 401), 1
  `analyzing` since 2026-09-09 whose token predates ownership.
- Backups: 8 scheduled artifacts + 1 manifest under `backups/scheduled/`, 3 operator
  checkpoints under `backups/manual/`, 0 legacy objects. The newest artifact was restored
  and verified against its own manifest (46/46 tables, 319/319 indexes).
- Logs: `llm_usage_logs` 1,844 and `re_ranker_logs` 219, both pruned at 180 days.

## What is guaranteed now (shipped invariants)

- An assistant row reaches `answered` only through the versioned completion contract, with
  at least one visible source; the unversioned write is rejected with 409
  `completion_version_required`.
- Retrieval and citation visibility share one predicate; a publish→unpublish race cannot
  leave servable chunks behind.
- A turn's fate is recorded by one owner: persistence has its own budget, the sweep is the
  only convergence path, and a failure marker cannot fake an answer.
- A backup is only a backup when its artifact is verified (listing + data-section read +
  table count + stored byte count), and retention cannot delete an unverified object.
  **Proved on 2026-11-03:** a production-source artifact with a same-snapshot manifest
  was restored into an isolated scratch database and matched that manifest exactly.
- A failed job is visible daily, and both log tables age out on a configured cutoff.
- The chat status vocabulary is a contract asserted by both apps.
- **A transcript's speaker labels come from the provider's role detection**, never from the order
  of the speaker ids (ADR-101); a response without `agent`/`customer` fails the recording instead
  of being coached as a guess.
- **Every model label the app writes has a rate**, and the test iterates all four labels
  rather than the two it used to; the OCR service exposes its label so a model change goes
  red instead of pricing at 0.0.
- **A publish either serves the new version or keeps the old chunks**: they are deleted by
  the chunk job only after the replacement is written, and an exhausted job logs
  `knowledge.chunk_failed` with the item and version ids.
- **A partially read scanned PDF says so on the row the leader reviews**; an unavailable
  scanner is reported as unavailable, not as an unreadable file, and parser failures are
  logged with the exception class.
- **A chat turn cannot be persisted as a successful empty answer**, and the quota, history,
  credential and selected-chunk paths log their status while keeping their fail-open policy.
- **A deploy cannot migrate without first proving a restore point exists** — the Forge script
  runs `backup:pre-migration || exit 1` immediately above `migrate --force` (script read back
  2026-11-03). The **skip** branch is proved in production (deployments `81992776` and
  `82081218` both reported no pending migration and activated); the **checkpoint** branch and
  the **stop** branch have still never run.
- **The stuck-message sweep fails loudly**: it counts rows it could not converge, returns
  FAILURE and carries an `onFailure` marker on its five-minute schedule.

## Open items (ranked by what a customer would notice first)

1. **Content (owner).** 148 open gaps; the recurring ones are how a hibah is valued,
   faraid shares per state and per heir, eligibility for a client with no assets, the
   post-presentation closing script, and Life First surrender values for RM300/RM350 over
   20 years — that last one needs a policy illustration, and inventing a figure is worse
   than an unanswered question.
2. **Closed — build-time font fetch, PR #108.** The backend removed its unused remote
   font integration; the frontend uses vendored Outfit through `next/font/local`.
   Retained here to reconcile the previous handoff, not as pending work.
3. **Closed — gatekeeper class.** Measured 2026-11-03 on the post-#105 code: 1 non-knowledge
   turn of 21 (≈5 %), against 5 disambiguation turns (≈24 %) and a 23 s median. Decision: no
   extra model call per turn, because it slows the real questions to save one turn a week. The
   lever is disambiguation and the library, not a classifier. Numbers and the revisit condition
   are in the metrics block above.
4. **Item 42 duplicate (content).** "FWD Life First — Faedah Kemalangan…" produces two
   identical `question_variations` chunks.
5. **A verified dump before `migrate --force` — ADR-100 slice 1 released and wired (#110).** The
   Forge deploy script creates the release, builds, runs `migrate --force` and activates. The
   owner chose fail-closed on 2026-11-03. `backup:pre-migration` takes a process-lifetime lock,
   writes one verified checkpoint into `backups/pre-migration/` only when a migration is
   pending, and exits non-zero so the deploy stops before the schema moves;
   `BackupArtifactCreator` is the one producer of a verified artifact, so the gate does not
   inherit the weekly command's namespace or retention policy; `backup:prune-checkpoints` owns
   checkpoint retention outside the release path. The deploy script was edited on 2026-11-03
   and read back (16 lines, gate on line 11), and the first gated deployment `81992776` took
   the "no pending" branch. **Prerequisite closed:** the same-snapshot/resolved-target correction
   shipped in #109 and its deployed bytes are verified — do not rebuild or re-release S1.
   Still open from ADR-100: the abandoned-attempt sweep, a second backup host's
   coordination, and every artifact-pipeline question the four design reviews raised.

6. **A "published but not indexed" surface for the leader (needs a decision).** Today the
   only trace of a failed chunk job is the daily `queue:assert-clean` count and the
   `knowledge.chunk_failed` marker; a leader cannot see it on the item.
7. **OCR spend still lands in the chat row.** `purpose` is a DB enum without an OCR value,
   so giving it its own line needs a migration plus the validation/label ripple.
8. **An empty instant reply fails the turn, but the marker is not immediate.** The guarded
   rejection bypasses the handler's `try/catch` (the branches `return respondInstantly(...)`,
   a promise), so the row converges through the five-minute sweep instead of at once.
9. **Decisions not yet taken:** R2 tamper resistance (a scoped token without delete, or
   Object Lock) and a fresh-cluster restore (roles, tablespaces, `pg_hba` — outside
   `pg_dump -F c`).
10. **Staging remains a recorded decision, not a gap.** ADR-065 #8 accepted "no staging
    environment"; reversing it is a new ADR, not a cleanup.
11. **Fixed in PR 3 (`fix/reliability-timeouts-and-usage`) — `slow_share` denominator.**
    `ChatTurnMetricsReport` now divides `slow + failed` by `answered + failed` (`slow_denominator`)
    instead of all terminal turns, and `chat:report-turns` prints `slow_denom=%d`. Covered by
    `ChatTurnMetricsReportTest`.

## Not proved

- The drill proves a same-snapshot dump restores on the *same* cluster. It does not prove
  fresh-cluster recovery, a `verify-full` TLS policy, or that provider-side recovery
  history no longer holds the dropped scratch copy.
- No authenticated chat turn has been run since #105; the guard and the logging are proved by
  tests that run the real route with synthetic I/O, not by a real turn.
- OCR has still never run against a host with Imagick. Every new OCR test injects a fake
  renderer, so the page cap, the per-page failure count and the unavailable-scanner branch are
  proved; the `ImagickPdfPageRenderer` itself is not.
- **Recording transcription is measured against arms, not ground truth.** There is no human
  transcript of the audited recording, so the ADR-101 before/after shows labels, language and
  word counts — not a word error rate. A 90-minute single request, a three-voice meeting and role
  detection on other accents are untested.
- The frontend release is identified by the served `data-dpl-id`, not by a source hash.
- Backend hash readback covers all three changed runtime files, not every vendor/build
  asset in the release. HTTP probes do not prove authenticated business behavior.
- **The gate's checkpoint branch has never run in production.** Only the skip branch has
  (deployment `81992776`: `no pending migrations — no checkpoint needed`, then `Nothing to
  migrate.`). The branch that creates an artifact on the host — lock path writable and shared,
  `pg_dump` version and permissions, the 180 s budget against a real database — will first run
  on the next release that ships a migration. The branch that stops a deploy has never run
  either.
- **The answered rate is one week of a low-volume window.** 0.75 over `15/20` with 18 of the
  21 turns in two days is not a stable rate; the earlier 46 % figure came from a different
  window and denominator (ADR-095). Do not compare them as a trend.
- Content hash of the deployed #110, #111 and #113 releases was not read: the Forge token cannot
  read the deployment log (403) and there is no SSH path from this host. Release identity rests
  on each deployment finishing at its merge SHA, plus the owner's `grep -c` = 1 proving the gate
  command exists in the live release.

## Hardening PRs #115–#118 — released on `main` (`ad2ef95`)

- **PR #115 (`729a3db`)**: Enforced `organization` middleware boundary (`EnsureUserBelongsToOrganization`), reset-password throttling, unified `KnowledgePublishingService`, `OrgSequenceNumber::createWithNextNumber()`, `organization_id` indexes (`2026_12_01_000001_add_missing_organization_id_indexes`), `LlmCredentialAuthError` 401/403 fail-closed guard, auth/layout cleanup.
- **PR #116 (`286f74a`)**: Pruned unused demo packages/routes and dormant transcription services, enforced `vendor/bin/pint --test` in CI and `eslint . --max-warnings=0`, synced `.env.example` and `/` health JSON.
- **PR #117 (`fc71ea5`)**: Bounded `/llm/*` timeouts (`maxDuration` + `createRouteAbortSignal()`), centralized model constants, wired `recordAiSdkUsageSafe()` across helper/builder/recording calls, fixed `slow_share` denominator (`answered + failed`), logged silent failures.
- **PR #118 (`ad2ef95`)**: Extracted `App\Faraid\Http\FaraidInputBuilder`, `FaraidCaseSerializer`, and `UsageService::enforceRoleplayQuota()`; split `frontend/src/lib/api/rest.ts` into domain modules (barrel preserved, ADR-072 intact); wired `VoiceRecordButton` to `transcribeShortAudio()`; aligned `TextArea`/`Select`/`FileInput`/`Alert` tokens with `MASTER.md`.
- **Gates & release stage:** All 5 CI checks passed on each PR and on `main` at `ad2ef95` (local final gates before merge: backend `1246/1246`, `pint --test`; frontend `next typegen`, `tsc --noEmit`, `eslint --max-warnings=0`, `test:recordings` `28/28`, `test:chat` `94/94`, `next build` `58/58`). Deployed (Forge owner-confirmed + Vercel `Deployment has completed`) and read-only smoke verified on `account.appnakhoda.com`.

## Next order

1. **Decide the coaching analysis architecture (ADR-103).** Per-step grading is the recommended
   shape: thirteen small calls with the transcript as a cached prefix, verdicts and evidence
   validated in code, one retry per rejected finding. Validate any variant against recording 63
   with three pass conditions: the "Siapa tinggal?" criticism is gone, steps 10 and 13 are
   `missing` with the decline/repeat evidence, and steps 6-9 are not credited as `done`.
2. **Content debt is still the dominant product gap** (148 open gaps as of 2026-10-26, not
   re-measured): the recurring questions are hibah valuation, faraid shares, eligibility with no
   assets, the closing script, and Life First surrender values that need a policy illustration.
3. **The rest of ADR-100 stays proposals** until its own decision: the abandoned-attempt sweep, a
   second backup host's coordination, and any artifact-orchestration change. The gate's checkpoint
   branch first runs on a release that ships a migration — do not manufacture one.
4. Recorded decisions unchanged: staging (ADR-065 #8), R2 tamper resistance, and fresh-cluster
   restore.

## How to update this file

Rewrite the affected blocks; do not append. A normal build changes exactly two files: this
one (the state blocks) and one new entry in [progress-log.md](progress-log.md). An ADR
changes only when a decision changes, a runbook only when a procedure changes, and the
handoff only when a session pauses mid-work. The full rules and the trigger matrix are in
[development-workflow.md](development-workflow.md).
