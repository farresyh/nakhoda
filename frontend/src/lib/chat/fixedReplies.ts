/**
 * docs/adr.md ADR-037 Slice 1 / ADR-080 follow-up — the org's single
 * authoritative language setting (`system_settings.enabled_languages`) is
 * already threaded into the real LLM-generated answer via
 * `languageInstruction()` (`frontend/src/lib/roleplay/language.ts`), but the
 * chat turn's FIXED/canned strings never respected it — every one of them
 * was hardcoded English, an inconsistency a founder caught by inspection.
 *
 * This file holds the two fixed strings that needed to become
 * language-aware as part of ADR-080 (they're now directly adjacent to the
 * new disambiguation UI, so leaving them English-only next to a BM answer
 * reads as broken). It's imported from BOTH `completion.ts` (server, picks
 * based on the org's real setting) and `useKnowledgeAssistantChat.ts`
 * (client, "None of these" dismiss, zero backend call) so the two never
 * drift apart into two different copies of the same sentence.
 *
 * Deliberately NOT extended to `QUOTA_EXCEEDED_REPLY` or the gatekeeper's
 * `BLOCKED_MESSAGE`/`GREETING_REPLY` (`gatekeeper.ts`) — those fire on
 * intentionally zero-cost paths, before org language is ever fetched;
 * making them language-aware would mean fetching `system_settings` on a
 * path designed to never call the backend for anything beyond the
 * gatekeeper check itself. Left as a known, separate gap — not decided
 * here.
 */
const INSUFFICIENT_KNOWLEDGE_REPLIES: Record<string, string> = {
  en: "I don't have approved knowledge to answer that confidently yet. I've noted the question so your leader can review it — in the meantime, please check with your leader directly for this one.",
  ms: "Saya tiada maklumat diluluskan untuk jawab soalan ini dengan yakin buat masa ini. Saya dah catatkan soalan ini untuk semakan leader anda — sementara itu, sila semak terus dengan leader anda untuk soalan ini.",
};

// docs/adr.md ADR-080 #2 — shown alongside the disambiguation options.
const DISAMBIGUATION_INTRO_REPLIES: Record<string, string> = {
  en: "I couldn't find an exact match for that. Here's what's closest — let me know if one of these is what you meant, or tell me none of them fit.",
  ms: "Saya tak jumpa maklumat yang tepat untuk soalan ini. Ni yang paling hampir — beritahu saya kalau salah satu ni yang awak maksudkan, atau kalau tiada yang sesuai.",
};

export function insufficientKnowledgeReply(languageCode: string): string {
  return INSUFFICIENT_KNOWLEDGE_REPLIES[languageCode.trim().toLowerCase()] ?? INSUFFICIENT_KNOWLEDGE_REPLIES.en;
}

export function disambiguationIntroReply(languageCode: string): string {
  return DISAMBIGUATION_INTRO_REPLIES[languageCode.trim().toLowerCase()] ?? DISAMBIGUATION_INTRO_REPLIES.en;
}

export function webSearchPrivacyReply(languageCode: string): string {
  return languageCode.trim().toLowerCase() === "ms"
    ? "Carian web tidak diteruskan. Cuba tulis semula soalan umum tanpa nama, nombor IC, telefon atau butiran polisi pelanggan."
    : "Web search was not run. Try a general question without names, ID numbers, phone numbers or customer policy details.";
}

export function missingProductReply(languageCode: string): string {
  return languageCode.trim().toLowerCase() === "ms"
    ? "Pelan mana yang awak maksudkan? Tulis semula soalan bersama nama pelan supaya saya boleh semak syarat yang betul."
    : "Which plan do you mean? Please restate the question with the plan name so I can check the right terms.";
}
