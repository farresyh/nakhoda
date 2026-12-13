import { after, type NextRequest } from "next/server";
import { createRouteAbortSignal } from "@/lib/ai/routeError";
import type { RoleplayMessage, RoleplaySession } from "@/lib/api/roleplay";
import { retryWithJitter } from "@/lib/chat/reliability";
import { withChatSignal } from "@/lib/chat/requestBudget";
import { generateRoleplayReply, logRoleplayUsage, RoleplayTurnError } from "@/lib/roleplay/completion";
import { isRoleplayTurnId } from "@/lib/roleplay/turnIdentity";
import { backendFetch } from "@/lib/server/backendFetch";

export type RoleplayTurnResult = { agent_message: RoleplayMessage; customer_message: RoleplayMessage };

type TurnAck = Partial<RoleplayTurnResult> & {
  state?: string;
  lease_token?: string;
  roleplay_session?: RoleplaySession;
};

const GENERATION_BUDGET_MS = 85_000;
const PERSISTENCE_BUDGET_MS = 18_000;
const PERSISTENCE_ATTEMPT_MS = 5_000;
const REPLY_MAX_LENGTH = 32_000;
const TEMPORARILY_UNAVAILABLE = "Role-play is temporarily unavailable. Try the same message again.";
const SAVE_UNCERTAIN = "Could not confirm the reply. Try the same message again.";

async function turnApi(
  request: NextRequest, path: string, method: "POST" | "PUT", data: object, signal: AbortSignal,
): Promise<TurnAck> {
  const response = await withChatSignal(signal, () => backendFetch(request, path, {
    signal, method, body: JSON.stringify(data),
    headers: { "X-Internal-Api-Secret": process.env.INTERNAL_API_SECRET ?? "" },
  }));
  if (response.status === 204) return {};

  const json = await withChatSignal(signal, () => response.json()).catch(() => null);
  signal.throwIfAborted();
  if (response.status === 404) {
    // An older Laravel release doesn't have this protocol. Never fall back to
    // the old two independently committed messages or start provider work.
    throw new RoleplayTurnError(TEMPORARILY_UNAVAILABLE, 503);
  }
  if (!response.ok) {
    const safeMessage = response.status < 500 && typeof json?.message === "string"
      ? json.message : TEMPORARILY_UNAVAILABLE;
    throw new RoleplayTurnError(safeMessage, response.status);
  }
  if (!json || typeof json !== "object") throw new RoleplayTurnError(SAVE_UNCERTAIN, 502);
  return json as TurnAck;
}

function readPair(ack: TurnAck, sessionId: number): RoleplayTurnResult | undefined {
  const { state, agent_message, customer_message } = ack;
  if (state !== "completed") return;
  if (
    agent_message?.role === "agent" && typeof agent_message.id === "number" &&
    (customer_message?.role === "coach" || customer_message?.role === "simulated_customer") &&
    typeof customer_message.id === "number" && agent_message.roleplay_session_id === sessionId &&
    customer_message.roleplay_session_id === sessionId
  ) return { agent_message, customer_message };
  throw new RoleplayTurnError(SAVE_UNCERTAIN, 502);
}

async function publish(
  request: NextRequest, path: string, sessionId: number, staged?: { lease_token: string; reply: string },
): Promise<RoleplayTurnResult> {
  // A fully generated reply may still be saved after a client disconnect.
  // This separate bounded budget never restarts the provider attempt.
  const saveBudget = AbortSignal.timeout(PERSISTENCE_BUDGET_MS);
  return retryWithJitter(async () => {
    saveBudget.throwIfAborted();
    const signal = AbortSignal.any([saveBudget, AbortSignal.timeout(PERSISTENCE_ATTEMPT_MS)]);
    const saved = readPair(await turnApi(request, path, "PUT", staged ?? {}, signal), sessionId);
    if (!saved) throw new RoleplayTurnError(SAVE_UNCERTAIN, 502);
    return saved;
  }, {
    attempts: 3, baseDelayMs: 200,
    shouldRetry: (error) => !saveBudget.aborted && !(error instanceof RoleplayTurnError && error.status < 500),
  });
}

export async function executeRoleplayTurn(
  request: NextRequest, { sessionId, turnId, message }: { sessionId: number; turnId: string; message: string },
): Promise<RoleplayTurnResult> {
  const path = `/api/roleplay-sessions/${sessionId}/turns/${turnId}`;
  const signal = createRouteAbortSignal(request.signal, GENERATION_BUDGET_MS);

  let claim: TurnAck;
  try {
    claim = await turnApi(request, path + "/claim", "POST", { message }, signal);
  } catch (error) {
    if (error instanceof RoleplayTurnError) throw error;
    throw new RoleplayTurnError(TEMPORARILY_UNAVAILABLE, 503);
  }
  const replay = readPair(claim, sessionId);
  if (replay) return replay;
  if (claim.state === "ready") return publish(request, path, sessionId);

  const lease = claim.lease_token;
  const session = claim.roleplay_session;
  if (claim.state !== "generate" || !isRoleplayTurnId(lease) || session?.id !== sessionId || session.status !== "active") {
    throw new RoleplayTurnError(TEMPORARILY_UNAVAILABLE, 503);
  }

  let generated: Awaited<ReturnType<typeof generateRoleplayReply>>;
  try {
    generated = await generateRoleplayReply(request, session, message, signal);
    // Count actual known generations, not publication retries or replay.
    after(() => logRoleplayUsage(request, generated.usage, AbortSignal.timeout(3_000)));
    if (!generated.text.trim() || generated.text.length > REPLY_MAX_LENGTH) {
      throw new RoleplayTurnError("The reply could not be generated. Try the same message again.", 502);
    }
  } catch (error) {
    await turnApi(request, path + "/release", "POST", { lease_token: lease }, AbortSignal.timeout(3_000)).catch(() => {
      // On an unknown release the existing lease is the safety fence.
      console.error("[llm/roleplay-turn] could not release the generation attempt");
    });
    throw error;
  }

  // On an uncertain save never release this token and immediately regenerate.
  // Retrying resumes the staged result or waits for the attempt lease to expire.
  return publish(request, path, sessionId, { lease_token: lease, reply: generated.text.trim() });
}
