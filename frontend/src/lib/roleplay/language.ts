// Shared by coaching.ts and completion.ts. Language codes stored on a
// session (ADR-026 #9 snapshot) are short and loose ("en"/"ms"/"mixed",
// leader free-text, not a closed enum) — spelling the name out is more
// reliable than passing the raw code straight into an LLM prompt. Real bug
// found 2026-08-08: a bare code was ignored by DeepSeek on both the
// structured-output coaching report (generateObject) AND the plain-text
// per-round tip (generateText) — the latter usually picks up the
// transcript's own language with no instruction at all, but not reliably
// (2 of 5 rounds came back English in one real test even with a correct
// "ms" snapshot) — so both call sites need this, not just the schema-driven
// one it was first found on.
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
