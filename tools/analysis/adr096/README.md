# ADR-096 read-only analysis instruments

These are the tools that produced the ADR-096 evidence. They are kept so the next
measurement reruns a known instrument instead of rebuilding one, which is how the
last two comparisons stayed attributable.

Every script here is **read-only with respect to the database**: it selects rows,
computes in memory, and prints. The only file writes are to `/tmp`.

## Preconditions

- Run from a Forge site directory that has the app's `.env` (the backend site for
  the PHP steps; any site on the same host for the Node step, which locates
  `DEEPSEEK_API_KEY` by scanning `.env`, `/home/forge/*/current/.env`).
- `php` steps run through `php artisan tinker --execute="require '<file>';"` so the
  container is booted; they are not standalone scripts.
- Node steps are plain ESM and need Node 18+ for global `fetch`.

## Order

1. `corpus-simulation.php` — not kept here; the version used for ADR-096 lives in
   the session audit folder. It counts what the splitter would produce at several
   targets without embedding anything.
2. `similarity-replay.php` — embeds every distinct `re_ranker_logs.question_text`
   once and compares the best cosine under the live index against the score
   recorded at the time. Cheap, and it answers "did the best unit get more
   similar" — not "did the system answer more".
3. `two-arm-reranker-step1.php` — rebuilds the **old** 2,000/200 chunk set in
   memory from the same `approved_content`, embeds it, and writes
   `/tmp/adr096-rerank-both.json` containing both arms' top-5 per question.
   Its control: the reconstruction must produce exactly the number of chunk texts
   the live index held before the rebuild (223 for this corpus). If it does not,
   the arm is not the old index and the comparison is void.
4. `two-arm-reranker-step2.mjs` — judges both arms with the same model in one run
   (`deepseek-chat`, temperature 0, JSON mode) and prints the sufficient-rate
   comparison, the flips with the model's own reasons, and agreement with the
   verdicts recorded historically.

## Pitfalls learned the hard way

- **`response_format: json_object` needs the word "json" in the prompt.** DeepSeek
  returns 400 `Prompt must contain the word 'json'` otherwise, and a replay that
  swallows the error reports `n: 0, errors: 167` with no cause. Print the status
  and body of the first failure.
- **Never compare a fresh verdict against a recorded one as the primary result.**
  The upstream model moved (`deepseek-chat` now answers as `deepseek-flash`), so
  the recorded verdict is a weak sanity check at best (0.72 agreement here). Two
  arms, one model, one run is the only attributable design.
- **Keep the payload free of double quotes** if it travels through a Forge command
  box as base64; a stripped quote fails at parse with a misleading line number.
  Verify `wc -c` against the expected size after decoding.
- **A paired comparison must search the same space on both sides**, or state the
  asymmetry in the result. The similarity replay gave the new index 510 chunks
  against the old side's five, which makes its +0.005 read as generous rather
  than neutral.
