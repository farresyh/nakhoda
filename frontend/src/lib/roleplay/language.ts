// Shared by coaching.ts, completion.ts (both chat and roleplay). Language
// codes are now sourced from system_settings.enabled_languages (org-level,
// leader-set, binary English/Bahasa Malaysia — docs/adr.md ADR-037 Slice 1)
// rather than session/scenario/user preferences which were dead code or
// inconsistent.
//
// enabled_languages is a JSON array like ["ms"] or null (defaults to "ms").
// Extraction happens at call sites; this module just resolves a single code
// to a human-readable name and builds LLM instructions from it.
const LANGUAGE_NAMES: Record<string, string> = {
  en: "English",
  ms: "Bahasa Melayu (Malay)",
};

export function resolveLanguageName(languageCode: string): string {
  return LANGUAGE_NAMES[languageCode.trim().toLowerCase()] ?? languageCode;
}

// For plain generateText call sites (e.g. completion.ts's per-round tip).
export function languageInstruction(languageCode: string): string {
  const name = resolveLanguageName(languageCode);
  return `Write your entire response in ${name}, not English, unless ${name} literally is English.`;
}
