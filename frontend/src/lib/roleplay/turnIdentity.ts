import type { RoleplayMessage } from "@/lib/api/roleplay";

export type PendingRoleplayTurn = { id: string; message: string };

export const ROLEPLAY_MESSAGE_MAX_LENGTH = 16_000;

export function isRoleplayTurnId(value: unknown): value is string {
  return typeof value === "string" && /^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i.test(value);
}

export function roleplaySendIdentity(
  pending: PendingRoleplayTurn | null, message: string, makeId: () => string = () => crypto.randomUUID(),
): PendingRoleplayTurn {
  return pending?.message === message ? pending : { id: makeId(), message };
}

export function reconcileRoleplayMessages(
  history: RoleplayMessage[], incoming: RoleplayMessage[],
): RoleplayMessage[] {
  const messages = new Map(history.map((message) => [message.id, message]));
  for (const message of incoming) messages.set(message.id, message);
  return [...messages.values()].sort((a, b) => a.id - b.id);
}
