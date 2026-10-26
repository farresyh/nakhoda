import { retryWithJitter } from "@/lib/chat/reliability";

/**
 * ADR-098 — recording that a turn failed is a durable obligation, so it gets a
 * bounded retry instead of the single best-effort call it had.
 *
 * The bound is deliberately small: the sweep is the convergence owner, so a
 * marker that cannot land is not worth a long retry inside the agent's request
 * (it used to run in the critical path, before the error frame reached them).
 *
 * "preserved" means the backend kept an already-saved answer (ADR-093 PRESERVE
 * on `answered → sync_failed`), which is success, not failure: retrying it would
 * only produce a 409.
 */
export type FailureWriteResult = "recorded" | "preserved";

export async function recordTurnFailure(
  save: () => Promise<FailureWriteResult>,
  log: (stage: "failure_save", error: unknown) => void,
  {
    attempts = 3,
    baseDelayMs = 500,
    shouldRetry = (error: unknown) => !(typeof (error as { status?: unknown })?.status === "number"
      && ((error as { status: number }).status >= 400 && (error as { status: number }).status < 500)),
  }: {
    attempts?: number;
    baseDelayMs?: number;
    shouldRetry?: (error: unknown) => boolean;
  } = {},
): Promise<void> {
  try {
    await retryWithJitter(save, { attempts, baseDelayMs, shouldRetry });
  } catch (error) {
    log("failure_save", error);
  }
}
