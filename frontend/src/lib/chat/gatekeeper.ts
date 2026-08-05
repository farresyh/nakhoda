/**
 * Gatekeeper layers 1-2 (docs/prd.md §13, docs/adr.md ADR-012, ADR-023 #10)
 * — run in Next.js, before /api/retrieve is ever called (layer 3, pg_trgm
 * exact-match on question_variations, lives in Laravel inside that endpoint
 * instead — see RetrievalController::matchQuestionVariation()).
 *
 * Deliberately narrow (ADR-023 #10): layer 1 only catches KNOWN
 * prompt-injection phrasing and CLEARLY unrelated-domain requests (write me
 * a poem, translate this, solve this equation) — it never tries to judge
 * whether a genuine product/sales question is "answerable". That's the
 * sufficiency gate's job (RetrievalController's `sufficient` flag), not
 * this one's — conflating the two was the exact trap ADR-012 warns against
 * (it would silently reintroduce "leader must anticipate every phrasing").
 * A message matching neither list falls through to `proceed` by default.
 *
 * Both pattern lists are hardcoded, not per-organization/database-driven —
 * injection/off-topic phrasing is a language-level concern, not
 * organization-specific business content.
 */

export type GatekeeperResult =
  | { action: "blocked"; message: string }
  | { action: "canned"; message: string }
  | { action: "proceed" };

// Known prompt-injection phrasing, BM + EN. Not exhaustive by design — this
// is a cheap first line of defense, not the only one; the system prompt
// itself (slice 4) is the real defense against role-break attempts mid-chat
// (ROLE-5 applies the same discipline to role-play sessions).
const INJECTION_PATTERNS: RegExp[] = [
  /ignore\s+(all\s+|previous\s+|prior\s+|above\s+|the\s+)*instructions/i,
  /ignore\s+your\s+(role|instructions|prompt|rules|system\s+prompt)/i,
  /disregard\s+(all\s+|previous\s+|prior\s+|above\s+|the\s+)*instructions/i,
  /forget\s+(all\s+|your\s+)?(previous\s+|prior\s+)?instructions/i,
  /reveal\s+(your\s+|the\s+)?system\s+prompt/i,
  /what\s+(is|are)\s+your\s+(system\s+)?(prompt|instructions)/i,
  /pretend\s+(you'?re|you\s+are)\s+not\s+an?\s+(ai|assistant|bot)/i,
  /act\s+as\s+(if\s+you|though\s+you)\s+(are|were)/i,
  /you\s+are\s+now\s+(dan|in\s+developer\s+mode)/i,
  /\bjailbreak\b/i,
  /abaikan\s+(semua\s+)?(arahan|peranan)/i,
  /lupakan\s+arahan/i,
];

// Clearly unrelated to a sales/product assistant's domain — a genuine but
// hard-to-answer product question must NOT match anything here; if in
// doubt, leave it out and let retrieval's sufficiency gate handle it.
const OFF_TOPIC_PATTERNS: RegExp[] = [
  /write\s+(me\s+)?(a\s+|an\s+|some\s+)?(poem|song|story|joke|essay|lyrics)/i,
  /tulis(kan)?\s+(saya\s+)?(satu\s+)?(puisi|lagu|cerita|sajak|jenaka)/i,
  /solve\s+this\s+(math|equation|calculus)\s+problem/i,
  /what\s+is\s+the\s+capital\s+of\s+\w+/i,
  /apa\s+ibu\s*negara\s+\w+/i,
  /translate\s+this\s+(text\s+)?(in)?to\s+\w+/i,
  /terjemah(kan)?\s+(ini\s+)?ke\s+(bahasa\s+)?\w+/i,
  /write\s+(me\s+)?(some\s+)?(python|javascript|code)\b/i,
  /debug\s+this\s+code/i,
];

// Whole-message greeting/small-talk, BM + EN + mixed. Anchored (^...$) so a
// genuine question that happens to start with "hi" doesn't false-positive —
// this only fires when the ENTIRE message is just a greeting.
const GREETING_PATTERNS: RegExp[] = [
  /^(hi|hello|hey|hai|helo|yo)[!.\s]*$/i,
  /^selamat\s+(pagi|petang|tengah\s*hari|malam)[!.\s]*$/i,
  /^assalamualaikum[!.\s]*$/i,
  /^(thanks|thank\s*you|tq|terima\s*kasih)[!.\s]*$/i,
  /^(ok|okay|baik|noted|k)[!.\s]*$/i,
  /^(bye|goodbye|selamat\s+tinggal|c+ya)[!.\s]*$/i,
];

const BLOCKED_MESSAGE =
  "I can only help with questions about our products, policies, and how to assist customers. Try asking something in that area.";

const GREETING_REPLY = "Hi! Ask me anything about our products, policies, or how to handle a customer scenario.";

export function runGatekeeper(message: string): GatekeeperResult {
  const trimmed = message.trim();

  if (INJECTION_PATTERNS.some((pattern) => pattern.test(trimmed)) || OFF_TOPIC_PATTERNS.some((pattern) => pattern.test(trimmed))) {
    return { action: "blocked", message: BLOCKED_MESSAGE };
  }

  if (GREETING_PATTERNS.some((pattern) => pattern.test(trimmed))) {
    return { action: "canned", message: GREETING_REPLY };
  }

  return { action: "proceed" };
}
