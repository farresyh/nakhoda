# Nakhoda — session handoff

Updated: **2026-12-02 (UTC+08), after Life First v2 ANB birth-date UX & 4-decimal precision fix (`fix/life-first-anb-and-precision`)**.
Current state: [progress.md](progress.md). The replaced cursor is archived verbatim in
[November archive](archive/session-handoffs-2026-11.md).

## Current cursor — Life First ANB & `/tools` suite complete; the coaching layer (`ADR-103`) is the next product task

### Already complete — do not repeat

- **Life First v2 & `/tools` calculator suite refactor (`#120` `dfaef53`, `#121` `523f190`, + `fix/life-first-anb-and-precision`)**: Replaced hardcoded `lifeFirstData.ts` with 264-row official parametric engine (`src/lib/tools/lifeFirst/`), added `ADR-102` + `npm run test:tools` CI gate, extracted all remaining 8 `/tools` calculator engines into `src/lib/tools/*` (`14/14` in `test:tools`), live browser smoke-verified all 9 `/tools` tabs on `https://account.appnakhoda.com/tools`, and upgraded Life First to compute Malaysian Takaful **ANB** automatically from `Tarikh Lahir` (or `Umur Sekarang` + birthday-passed toggle) with 4-decimal rate precision (`264/264` Base & CI Waiver exact `RM 0.00`).
- **Codebase hardening & modularization (`#115` `729a3db`, `#116` `286f74a`, `#117` `fc71ea5`, `#118` `ad2ef95`)**: Released to `main` with 5/5 CI checks green, Forge & Vercel deployed, and read-only Leader portal smoke check verified on `https://account.appnakhoda.com`.
- **ADR-101 is released**: PR #113, squash merge `7687cab`, Forge deployment `82081218` finished at
  that commit, five of five post-merge checks green, backend suite **1257/1257, 4888 assertions**.
  Afterwards `/up` 200, signin 200, console 200, chat 307 anonymous and 409 at the no-protocol gate.
  The 600-second split is gone, one request per recording, roles come from
  `detect_speaker_roles` (`agent -> [Ejen]`, `customer -> [Klien]`), `language_code` and keyterms
  are sent, and a response without roles fails the job instead of storing a guess.
- **One real upload has exercised it** (recording 63): the first turn is `[Klien]` where the old
  path had `[Ejen]`, and the owner listened to the first five minutes and reported it matches what
  the client said. That is the production evidence; no database readback was made.
- **The transcription audit is closed** — do not re-run it. Conclusions, instruments and raw
  provider arms live in `C:/Users/User/.config/nakhoda/audits/2026-11-04-recording-accuracy/`
  (`report.md`, `doctrine-questions-evidence.md`, `coaching-checklist-draft.md` v3, `raw/*.json`).
  It proved: chunking inverted the agent/client labels for half a recording, per-chunk language
  detection said `ind`, the split lost ~2 % of words and mangled the tail, and Stage 1 inherits
  the inversion rather than repairing it.

### Owner decisions locked this session — do not re-litigate without new evidence

- **Transcription**: one request per recording; provider roles, never speaker order; fail closed
  when roles are absent; language from the org's first enabled language; keyterms from
  `config/recording.php`; `num_speakers` deliberately not sent.
- **Coaching rubric**: step 10 is behaviour (no manufactured deadline, a factual consequence once,
  no re-solicitation after the client communicates a decision — one clarifying question allowed).
  Step 13 (LAER: listen, acknowledge, explore, respond) is added and owns the `objection_handling`
  pillar, which previously had no steps. A single factual loss statement is acceptable house style.
- **Not doing**: fine-tuning, a graph database, buying the Plaud recorder before the analysis is
  trustworthy, Obsidian as a runtime dependency. Where the playbook is authored is still open.

### Next session — in this order

1. **Decide the coaching architecture (ADR-103).** Recommended: per-step grading — one small call
   per step with the transcript as a cached prefix, evidence validated in code, one retry per
   rejected finding (~USD0.30-0.40 per recording). The alternative is the two-pass shape (inventory
   then grade), which was measured and still over-credited steps 6-9.
2. **Validate any variant on recording 63's transcript** with three pass conditions: the "Siapa
   tinggal?" criticism is gone; steps 10 and 13 are `missing` citing the decline and the repeated
   offer; steps 6-9 are not credited `done`. The transcript is in
   `.../audits/2026-11-04-recording-accuracy/` only as the owner's paste in session history — ask
   for it again or export it from recording 63.
3. **Then** write ADR-102 and build it in one slice. The doctrine edit ships with it: the
   methodology constant gains the step-13 LAER paragraph and the step-10 wording.
4. **Then** self-learning slice 1: the leader marks each finding true/false and we aggregate
   patterns; scope (per org or per sharing group) is still undecided. Do not build it before
   findings are trustworthy — labelling false findings accumulates junk with a label on it.

### Harness facts a later session will need

- Turn ids must be stamped by the renderer (`[[t0213]]`); a model cannot count paragraphs.
- A quote must be the turn text only — including `[Ejen]:` in the quote fails the substring check.
- One grading call over ~384 turns drifts: v2 was too harsh, v3 too lenient, v4 fixed two steps and
  broke four. That is the measured reason for the per-step design.

### Explicit non-goals for the next session

- Timestamps, keyterm management UI, a distinct third-speaker label, dialect model evaluation,
  knowledge-library fact checking inside the analysis, staging (ADR-065), R2 Object Lock,
  fresh-cluster restore, the OCR purpose enum, and the latency-share denominator (its own RED test).
- No deploy, migration, settings change or R2 deletion without separate approval in that session.
