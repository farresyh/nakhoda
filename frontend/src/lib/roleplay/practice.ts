import type { RoleplaySession } from "@/lib/api/roleplay";

export type PracticeDifficulty = NonNullable<RoleplaySession["difficulty"]>;

export const PRACTICE_DIFFICULTIES = [
  { value: "easy", label: "Mudah" },
  { value: "medium", label: "Sederhana" },
  { value: "hard", label: "Sukar" },
] as const satisfies ReadonlyArray<{ value: PracticeDifficulty; label: string }>;

// Only the existing pillar label is used, never the finding, quote or transcript.
// Allow the Malay and English labels already found in stored coaching reports.
export function isObjectionPillar(pillar: unknown): boolean {
  return typeof pillar === "string" && /\b(?:bantahan|objections?|hesitations?)\b/iu.test(pillar.replace(/_/g, " "));
}
