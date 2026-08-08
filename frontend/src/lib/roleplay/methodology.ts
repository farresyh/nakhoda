/**
 * docs/adr.md ADR-039 #4 — the single embedded default sales methodology.
 * Replaces the per-training-type/scenario/session `evaluation_method`
 * fields (ADR-034, now removed): every roleplay session — full scenario,
 * On-the-Spot coach — grades against and reacts to this one methodology,
 * zero leader configuration required.
 *
 * Source: the FWD Takaful client's consultative-selling framework, refined
 * via ChatGPT and hand-tuned against the original (the ChatGPT pass added
 * quantify/confirm-assumptions/budget-fit/teach-back closing; the original's
 * "do not describe the consequences for them" prohibition and the silence
 * rule were restored). ~175 words, imperative voice, plain paragraphs —
 * deliberately short so the instruction is not diluted when injected into a
 * long prompt (the 2026-08-08 language bug in coaching.ts proved long/diluted
 * instructions get ignored) and so per-call token cost stays low (it rides
 * every roleplay turn).
 *
 * Deliberately contains no role-play/scoring/round-count/language meta
 * instructions — Nakhoda's own system already governs all of those.
 */
export const DEFAULT_SALES_METHODOLOGY = `Do not begin with a product. First ask permission to understand the customer's household, income pattern, responsibilities, and financial priorities. Identify who depends on them, which commitments must continue, and which events would create the greatest financial pressure. Do not describe the consequences for them — ask the customer to describe the likely financial consequences of those events in their own words, quantifying required income, duration, liabilities, and immediate cash needs where possible. Identify existing protection from savings, household income, employer benefits, government support, and current coverage. Calculate the remaining gap, confirm the assumptions with the customer, and agree which risk should be addressed first. Establish a premium the customer can sustain during both normal and difficult income periods, and recommend only options that fit the agreed need, priority, and budget. Explain what each option covers, excludes, costs, and requires the customer to trade off, comparing alternatives without steering through pressure. Use silence as space for reflection, never as pressure. Check understanding by asking the customer to explain the recommendation back in their own words, resolve remaining concerns, reconfirm affordability and suitability, then agree the next action without creating artificial urgency.`;
