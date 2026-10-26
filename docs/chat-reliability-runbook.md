# Chat reliability — ADR-092 release and verification

This is a procedure, not authorization or proof of execution. Implementation/build/CI/deployment stages belong in progress. No paid provider request, production mutation or historical request replay is implied.

## Compatibility

- Backend must advertise `chat_completion_version: 1` when creating an assistant message and support versioned atomic completion before the new frontend is activated.
- New chat browsers send `X-Chat-Protocol: 1`. New Next.js routes reject old/absent versions before writes or paid work; cached old pages need refresh. New clients reject legacy plain-text streamed answers. Instant JSON outcomes remain JSON.
- The streamed body is NDJSON: provisional text frames, followed by exactly one terminal complete/error. EOF, partial text or HTTP 200 alone does not prove success.
- Final answer success requires explicit normal model stop, nonblank content and acknowledged atomic message/source save. Generation and persistence failures have distinct terminal codes; existing `sync_failed` is only the durable non-answer/recovery marker. On reload it cannot identify the provider failure subtype.
- No schema migration, new queue, dependency/provider/model change or legacy backfill is part of this correction. A later, separate change (ADR-094, `b118f64`) did add one additive `knowledge_items.published_at` migration for source visibility — see `docs/adr.md` ADR-094 and `docs/progress.md`; it is not part of ADR-092.

## Before any approved merge/release

1. Verify exact candidate revision, actual backend/frontend CI and local/independent-review evidence; do not transfer an older head's pass. Required frontend steps include `npm run test:chat`, recording regressions, typegen/TypeScript, zero-warning lint and build. Backend includes configured Unit/Feature suites and new completion/history/isolation cases.
2. Read actual deployment automation and agree backend-first activation before new frontend traffic. Both apps normally auto-deploy independently from main, so merge alone does not enforce this sequence. Use a separately authorized compatibility window/control plan, not an improvised pause or promotion.
3. Confirm route maxDuration supports the checked-in 300-second ceiling against the single 240-second request-wide budget that starts before body parsing and covers every preparation and generation stage, plus the separately bounded 10-second persistence/failure requests. These are local configuration choices, not proof of actual provider execution limits or a production-duration soak. The budget is not renewed when streaming starts: the stream takes the budget's *remaining* time (ADR-098), so a slow preparation stage reduces the time available for generation rather than extending the request. The sweep that closes a row nobody finished measures its five-minute window from `created_at` — the same basis the outcome report counts `leftover` on — and the window must stay longer than the budget plus the bounded failure marker.
4. Preserve existing production data/backups. No migration, restart, replay, blanket retry, account-credit change or provider switch is required merely to activate this API addition.

## Approved operational checks

- Read back actual backend revision and protocol capability using only the agreed authenticated/synthetic scope. Never create a customer chat or call a provider merely to inspect the capability.
- Verify both frontend aliases/revision and client/server protocol compatibility. Public login/health HTTP 200 is reachability only.
- Authenticated/synthetic chat smoke is a separate permission because embeddings, re-ranker, title, generation and follow-ups may each consume provider spend. A preview URL is not isolated storage/backend proof.
- For permitted smoke, assert the final saved answer has its source links, only completed answers enter memory/follow-ups, a failed/partial response remains visibly non-answer, and diagnostics contain only allowlisted metadata. Do not export conversation content or raw exception/provider bodies.

## Failure/rollback

- Disable/drain new submissions and let active streams settle under an approved rollback scope before removing backend completion capability. Do not roll the backend back beneath an in-flight new frontend stream.
- Keep a compatible frontend/client-route pair; an old open page should be refreshed, not retried automatically. An absent capability or unknown outcome must fail closed, not fall back to the old non-atomic save.
- Never replay generation to repair persistence. The backend accepts an identical completion retry without duplicate sources, refuses a different completed payload and cannot downgrade an answered message through a late failure callback.
- If a process dies or failure reporting is unavailable, the existing stuck-message sweep remains recovery. It marks old `in_progress` rows `sync_failed`; it does not generate anything. Historical rows are not automatically repaired by this change.
- Historical HTTP 429 and DeepSeek keyword matches remain separate diagnosis. Safe upstream status/code/stage metadata or an explicitly approved account inspection is needed before selecting a billing/rate-limit remedy.

## Evidence limits

Synthetic SDK/provider/fetch tests and SQLite transactions are not live-provider correctness, full React/browser QA, competing PostgreSQL-process locking or deployment proof. Report each stage separately and obtain scope for any additional verification.
