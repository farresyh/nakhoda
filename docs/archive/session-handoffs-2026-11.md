# Nakhoda — handoff replaced on 2026-11-03

The handoff below is preserved verbatim as history. Current state lives in
[../progress.md](../progress.md); the active cursor is
[../SESSION-HANDOFF.md](../SESSION-HANDOFF.md). Links inside the preserved section
retain their original `docs/` base; its dated state is not current verification.

---

# Nakhoda — session handoff

Updated: **2026-10-26 (session 5 close, UTC+08)** — six releases landed (PRs #90-#96), each proved after deploy. This file is now a **cursor only**: the current section is rewritten when a session pauses, and every earlier section lives in [archive/session-handoffs-2026-10.md](archive/session-handoffs-2026-10.md).

> Read `docs/progress.md` for state, this file for what to do next. History is archived, not deleted; when this section is replaced, move it to the archive file rather than stacking another section here.

## Current handoff — five system fixes shipped, and the decisions that are still the owner's

### State

- `main` = `a51e5fc1` (PR #106). Every merge this session is proved by the Forge deployment
  record at the merge SHA plus the post-deploy probes — not by a release label:

  | PR | merge SHA | deployment | what a user noticed |
  | --- | --- | --- | --- |
  | #102 priced model label | `0eb95ef9` | Forge `81326110` | OCR and web-search spend stops reading as $0 |
  | #103 publish keeps chunks | `3c8c53b6` | Forge `81331706` | a failed re-index no longer empties a published item |
  | #104 OCR coverage | `a50a055c` | Forge `81345688` | a partly-read scan says so; a broken scanner stops blaming the file |
  | #105 no empty success | `ef961203` | Forge `81349376` | an empty answer is never saved as a finished one |
  | #106 sweep fails loudly | `a51e5fc1` | Forge `81356042` | the convergence job reports its own failures |

- Probes after every release: `/up` 200, `/signin` 200, `/llm/chat` 307 anonymous and 409 with
  the indicator cookie. **No content-hash readback** was done this session — no SSH window was
  opened, so no deployed file was compared to its merge-SHA blob. Say that plainly rather than
  letting the release id stand in for the files.

### What this session established

1. **A cost label without a rate prices at 0.0.** Two producers wrote `gpt-4o-mini`; the rate
   table had three other labels. The old guard test iterated two of the four labels the app
   writes, which is why this survived review.
2. **Publish deleted the old chunks before the replacement existed.** With no `failed()` on the
   chunk job, an embeddings outage left the item published with zero servable rows. Deletion now
   belongs to the job, after the write.
3. **The OCR fallback reported coverage nowhere.** A 45-page scan read to page 30 arrived as a
   complete transcription; an unavailable scanner arrived as "your file has no text". Rendering
   moved behind `PdfPageRenderer` so the behaviour could be tested at all — Imagick is absent on
   this box.
4. **Three empty-answer paths and four silent fail-open paths in chat.** `respondInstantly()`
   now refuses blank content; quota, history, credential and chunk-refetch branches log their
   status without changing their fail-open policy.
5. **The convergence job reported health during an incident.** It skipped rows, printed
   "Marked 0" and exited 0 with no scheduler marker. Now it exits non-zero and marks the run.

### Next session — the queue is now decisions, not defects

1. **Content (owner), unchanged and still the biggest gap:** 148 open questions; hibah valuation,
   faraid shares per state/heir, eligibility with no assets, the post-presentation closing
   script, and Life First surrender values that need a policy illustration (never invent a
   figure). Drafting blocks come from the `nakhoda-production-resume` skill's
   `references/knowledge-content-authoring.md`.
2. **Font self-hosting (no decision needed).** `backend/vite.config.js` uses
   `laravel-vite-plugin/fonts`' `bunny()` and `frontend/src/app/layout.tsx` uses
   `next/font/google`; both fetch during a build, and one release has already died that way.
3. **Decide the pre-deploy dump (ADR-100 proposal).** The deploy script runs `migrate --force`
   with no dump first; the newest verified artifact can be six days old. Do this before the next
   migration-bearing feature.
4. **Decide, separately:** a leader-visible "published but not indexed" surface (schema), an OCR
   `purpose` value (enum migration), and whether an instant-reply failure should write its marker
   immediately instead of waiting for the sweep.
5. **Re-capture the baseline** with `chat:report-turns --days=7 --bucket=day` after a week on
   this code, then decide the gatekeeper class on that number.

### Do not

- Do not claim a deploy by release id alone, and do not call this session's releases
  content-hash proved.
- Do not raise the OCR page cap without a cost decision; the cap is ADR-090's.
- Do not add a model label anywhere without a `token_models` rate and the label in the guard test.
- Do not delete a superseded version's chunks at publish time again — the job owns that, after
  the write.
- Do not treat ADR-065 #8 (no staging) as a gap to close silently; reversing it is a new ADR.
- Do not retry the 44 historical `failed_jobs` rows.

### Start here next session

1. Read `AGENTS.md`, `docs/progress.md` (state), then this section; `docs/progress-log.md` only
   when you need the reasoning trail, and `docs/adr.md`'s index when you need a decision.
2. Inspect git state and the real remote head before any pull or checkout; never reset or stash
   someone else's work, and never overwrite the ignored env files.
3. Local gates: `vendor/bin/phpunit -c phpunit.xml` in `backend/` (1219 tests today), then
   `npx next typegen && npx tsc --noEmit && npm run lint && npm run build` in `frontend/`.
   PHPUnit's default config is SQLite in-memory, so the Postgres-specific suites only run in CI.
4. A normal build touches two files: `docs/progress.md` (state blocks) and one new entry in
   `docs/progress-log.md`. Do not append a new section to this file unless the session pauses
   mid-work.
