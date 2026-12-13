import type { NextRequest } from "next/server";
import { postRoleplayTurn } from "@/lib/roleplay/turnRoute";

// Old deployments have no v1 endpoint and cannot process this request unsafely.
export const maxDuration = 120;

export async function POST(request: NextRequest) {
  return postRoleplayTurn(request, true);
}
