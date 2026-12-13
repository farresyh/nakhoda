import type { NextRequest } from "next/server";
import { postRoleplayTurn } from "@/lib/roleplay/turnRoute";

// Existing loaded bundles use this compatibility path (ADR-106).
export const maxDuration = 120;

export async function POST(request: NextRequest) {
  return postRoleplayTurn(request, false);
}
