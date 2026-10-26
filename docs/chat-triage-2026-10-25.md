# Chat reliability triage — October 25, 2026 (UTC+08)

> **Snapshot, 2026-10-25 — frozen.** Not current state; that is [`progress.md`](progress.md). One of its conclusions was withdrawn the next day: preparation was not unbounded — ADR-092 had already bounded it at 240 s. The correction is in [`progress-log.md`](progress-log.md) (entry dated 2026-10-26). The two recorded defects it proves are still the right reading of the code at that revision.

## Outcome and scope

Owner-authorized **read-only diagnosis**, not implementation or release. Two application defects are reproducible locally: unsafe re-ranker indices/empty grounding sets, and incomplete/error streams treated as answered. Historical Laravel HTTP 429 failures are now traced to OpenAI embedding during retrieval. The exact cause of the historical Vercel error entries, the OpenAI 429 subtype and current provider-account health remain unproved.

Application revision: `84a19511a5b4b3af72c63a3706c3ad071a21c1c4`; investigation branch `investigate/chat-error-triage` starts from preserved local release-docs checkpoint `d63fd29`. Overnight production observations recorded backend release `81107397` at that main SHA and Vercel production `dpl_J5nVv66hqf9AfprPEmPwUv1aLygZ` READY at the same SHA. These production reads were not repeated during the October 25 morning resume; they are point-in-time observations, not a new current-runtime claim. This task made no application/env/dependency change, deploy, restart, migration, DB query, replay, storage mutation, customer-content export or paid-provider request.

## 1. Production evidence collected during the overnight diagnosis

### Vercel: error counts do not establish one outage or one cause

Fixed UTC window **2026-10-20 15:00 through 2026-10-21 15:00**, production, error/fatal, `group_by=requestPath`:

| Displayed route | Error log entries | Entries matching DeepSeek text |
| --- | ---: | ---: |
| `/llm/chat` | 18 | 13 |
| `/llm/chat/follow-ups` | 11 | 10 |
| Displayed sum | 29 | 23 |

These reproduce the October 21 signal, but are **log entries**, not unique requests/users or a failure-rate denominator. The provider labels the result top-25 grouping, potentially omitting other groups. DeepSeek text is not a provider-status/cause classification. Searches for status numbers and selected timeout/balance/auth/parser/log-label phrases returned no groups; absence of those text matches excludes none of those causes.

At the overnight query time, rolling past-24-hour production error grouping, past-24-hour all-level grouping, and current-deployment past-three-hour error grouping returned **no groups**. There is no observed successful-chat denominator; quiet/empty logs are not proof the incident has been fixed. No raw Vercel log messages or prompts were requested.

### Laravel: all 16 retained HTTP 429 blocks include embedding/retrieval frames

A non-root on-host parser inspected the single current shared `laravel.log`, bounded to 4 MiB, and exported only counts, file metadata, fixed source-frame names and allowlisted fingerprints. Actual file was **273,486 bytes**, completely scanned, mtime **2026-10-20 15:19:25 UTC**. It has **16** error headers: nine dated October 19 and seven October 20 in logger-local timestamps; logger timezone was not independently established.

All 16 have the HTTP-429 header signature and include both `app/Services/OpenAiEmbeddingService.php` and `app/Http/Controllers/RetrievalController.php` source frames. This narrows those historical failures to the OpenAI embedding/retrieval path; it does **not** demonstrate a DeepSeek completion failure, associate the records with particular Vercel requests, or distinguish platform keys from BYOK. Allowlisted quota/rate-limit error-code/message fingerprints were absent, so neither a balance top-up nor a transient-rate retry remedy is justified from these logs alone. OpenAI documents multiple HTTP-429 causes; status alone is insufficient.

Source trace: `backend/app/Http/Controllers/RetrievalController.php:72` invokes embedding; `backend/app/Services/OpenAiEmbeddingService.php:31–48` calls the OpenAI embeddings endpoint and throws on non-OK responses. `frontend/src/lib/chat/completion.ts:520–526` forwards non-OK retrieval as `ChatError`; its route returns that status without the explicit unexpected-error console log. Thus these backend failures cannot simply be counted as the same Vercel console-error entries.

## 2. Confirmed local mechanism: invalid re-ranker output is trusted

- `frontend/src/lib/chat/reRanker.ts:18–35` accepts `relevant_chunk_indices` as arbitrary numbers, with no integer/bounds check or nonempty condition when `sufficient=true`.
- `completion.ts:657–659` directly maps those indices into the actual retrieved array.
- `completion.ts:202–203` dereferences each resulting chunk while constructing the prompt.

With exactly one synthetic approved chunk, the **actual route, completion module, re-ranker schema and installed SDK** produce:

| Model verdict | Observed result |
| --- | --- |
| `sufficient=true`, indices `[0]` | Baseline HTTP 200, grounded stream, saved answered |
| Indices `[1]`, `[-1]` or `[0.5]` | Each schema-valid verdict reaches a TypeError and generic HTTP 502; zero final-answer stream calls |
| `sufficient=true`, indices `[]` | HTTP 200, final-answer stream invoked with no synthetic approved fact in its system prompt, saved answered |

The empty-set path bypasses the intended approved-chunk grounding gate. It does not prove real customer misinformation or historical exploitation. A narrow fail-closed bounds/integer/nonempty validation fix restores existing CHAT-6/ADR-038 intent; no provider/model change is needed. Decide the conservative invalid-verdict response and regression criteria before implementation; do not invent a new architecture solely for this validation.

## 3. Confirmed local mechanism: error/incomplete stream saved as answered

`completion.ts:310–364` returns `streamText().toTextStreamResponse()` and its deferred persistence saves `result.text` as `answered` without checking a successful completion outcome. Installed `ai 7.0.52` text conversion forwards text deltas only (`node_modules/ai/src/text-stream/to-text-stream.ts:12–19`). Browser `client.ts:85–97` treats normal EOF as a successful stream; `src/hooks/useKnowledgeAssistantChat.ts:103–114` marks streamed results answered.

The actual application route/completion/client with installed SDK and `MockLanguageModelV4`, consuming the response and executing deferred callbacks against a fake backend, demonstrated:

| Synthetic stream | HTTP/browser result | Actual deferred save against fake backend |
| --- | --- | --- |
| Completed text + normal finish | 200 / stream success | answered, 24 synthetic characters |
| Text then structured provider error | 200 / stream success, no browser error | answered, 24 synthetic characters |
| Structured provider error before text | 200 / stream success, no browser error | answered, empty content |
| Text then EOF without finish | 200 / stream success, no browser error | answered, 24 synthetic characters |

The SDK emitted an error log for the two error-part fixtures; that did not change HTTP/browser success or the saved status. Separately, a genuinely errored `ReadableStream` caused the actual browser reader to reject as expected. Do not conflate structured error parts/clean partial EOF with every possible transport failure.

This is a deterministic local defect proof, **not proof those fixtures caused the historical Vercel incident**. Correctness criteria: incomplete/failed output must not become answered or trigger success-only downstream behavior, successful streaming/persistence/source links must remain compatible, and no automatic paid replay may be introduced. A public streaming/signalling contract or persistence-guarantee change needs explicit decision review under the development workflow; this investigation selects no replacement protocol.

## 4. Other distinctions and remaining unknowns

- Follow-up failure is deliberately silent under ADR-081: actual client characterization returns `[]` on HTTP 502 or transport exception, once with no browser retry. This is not automatically a lost main answer. Follow-up usage-log failure is separately caught and can coexist with successful suggestions.
- Malformed synthetic re-ranker JSON through the real SDK resulted in `AI_NoObjectGeneratedError`, one model-generation call and generic HTTP 502. That proves a possible parsing failure path, not its historical occurrence.
- Installed SDK retry defaults and application retry helpers differ. Do not read ADR-081's no-browser-retry behavior as proof of zero underlying SDK transport retries; do not add nested retry loops or increase provider spend without a chosen budget.
- Existing raw exception logging is not stage-safe evidence: SDK/schema exceptions may include generated text or provider response metadata. Future diagnostics should explicitly allowlist stage, error class, safe upstream status/code and completion outcome; exclude prompts, customer text, keys and provider bodies. Cross-service incident correlation remains missing.

## 5. Actual verification and evidence

Local environment: **PHP 8.4.25, Node 24.14.1**, installed **ai 7.0.52 / DeepSeek adapter 3.0.22 / TypeScript 5.9.3**. This is not exact Node 22 CI parity.

- Actual embedding service: **3 passing synthetic characterization cases** (429-rate fixture, 429-quota fixture, success); Http fake plus preventStrayRequests, one recorded fake call each, no Laravel boot/.env/DB.
- Actual browser client: **7/7 Node characterization tests passed**; injected fetch responses only.
- Actual route/completion/re-ranker/browser + installed SDK: **9 characterization cases completed with assertions, exit 0**, covering baseline, three bad stream variants, three unsafe indices, empty grounding set and malformed JSON. Backend, credentials, memory, provider and deferred scheduler integrations were synthetic; retry helper was a no-delay wrapper because fixture backend writes succeed. No real backend/session/LLM interaction or full React/browser rendering.
- The October 25 morning resume reran all three archived characterization commands successfully, with the same **3 / 7 / 9** case counts and unchanged protected source. Fresh receipt/source hashes/link checks: `resume-20261025T023653Z/verification.json` in the private audit directory. This rerun did not repeat production access.
- Passing characterization tests assert the **current behavior, including defects**; they are not passing regression tests for a fix. Temporary probes and receipts are outside Git. No full application suite/build/CI was run in this diagnosis.
- Parent validated the independent review's key source references and executed the probes; review was not accepted solely on self-report.
- Git comparison shows the inspected chat/client/re-ranker/embedding/retrieval paths unchanged between historical production `fb81c46` and current `84a1951`. This supports relevance of source inspection, not attribution of individual old events.

Private sanitized receipts/probe sources: `C:\Users\User\.config\nakhoda\audits\2026-10-25-chat-triage\`, especially `vercel-aggregate-readbacks.json`, `backend-log-classification.json`, `backend-characterization.*`, `client-characterization.*`, `pipeline-observations.json` and its exact command/source-hash receipt. Only allowlisted production metadata and synthetic content are stored.

Primary documentation cross-checks: OpenAI API error-code guide (`https://developers.openai.com/api/docs/guides/error-codes`) and AI SDK error-handling guide (`https://ai-sdk.dev/docs/ai-sdk-core/error-handling`). Installed source/executed fixtures, not latest online API examples, establish this revision's exact behavior.

## Next decision, not permission already granted

1. Approve a bounded **local** chat reliability correction: fail-closed re-ranker verdict validation, truthful completion/persistence outcome and safe stage-level diagnostics, with synthetic RED/GREEN regressions. Keep providers, models, privacy, org isolation, grounding and intentional silent follow-up behavior unchanged. Lock any necessary streaming-contract decision before changing it.
2. Preserve separate publication/PR/CI, merge/deploy and paid-smoke approvals. Do not bundle document storage/backup/OCR, replay legacy work, change billing/keys or infer a need to switch providers.
3. To name the historical upstream cause, obtain safe correlated stage/error-code metadata or an explicitly scoped provider-account inspection; a live paid reproduction is not authorized by this investigation.
