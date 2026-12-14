import { leaderFetch } from "./helpers";
import type { RoleplaySession } from "./roleplay";
import type { PracticeDifficulty } from "@/lib/roleplay/practice";

export type RoleplayPracticePreset = { key: string; title: string; brief: string; opening: string };

export async function listRoleplayPracticePresets(signal?: AbortSignal): Promise<RoleplayPracticePreset[]> {
  const data = await leaderFetch<{ presets: RoleplayPracticePreset[] }>("/api/roleplay-practice-presets", { signal });
  return data.presets;
}

export async function startRoleplayPractice(preset: string, difficulty: PracticeDifficulty): Promise<RoleplaySession> {
  const data = await leaderFetch<{ roleplay_session: RoleplaySession }>("/api/roleplay-sessions/practice", {
    method: "POST",
    body: JSON.stringify({ preset, difficulty }),
  });
  return data.roleplay_session;
}
