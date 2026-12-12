import { ApiError, apiFetch, parseErrorResponse } from "./client";
import { leaderFetch } from "./helpers";
import type { SubscriptionPayment } from "./platform";

export type PaymentCoverage = Pick<SubscriptionPayment, "period_start" | "period_end" | "tier_at_payment">;

type OrganizationEntitlement = {
  tier: SubscriptionPayment["tier_at_payment"];
  agent_limit: number | null;
  monthly_message_quota: number | null;
  monthly_roleplay_quota: number | null;
};

export type PaymentAuditSnapshot = PaymentCoverage & {
  revision: number;
  voided_at: string | null;
  voided_by: number | null;
  organization_entitlement?: OrganizationEntitlement;
};

export type PaymentAuditEvent = {
  id: number;
  payment_revision: number;
  actor_id: number | null;
  actor: { id: number; name: string } | null;
  action: "corrected" | "voided";
  reason: string;
  before: PaymentAuditSnapshot;
  after: PaymentAuditSnapshot;
  created_at: string;
};

export type VersionedSubscriptionPayment = SubscriptionPayment & {
  revision: number;
  voided_at: string | null;
  voided_by: number | null;
  audit_events: PaymentAuditEvent[];
};

export type PaymentChangeResult = {
  subscription_payment: VersionedSubscriptionPayment;
  organization_entitlement_updated: boolean;
};

export type PaymentChangeReview = { reason: string; expected_revision: number };

const conflictCodes = [
  "payment_revision_conflict",
  "payment_voided",
  "payment_period_conflict",
  "entitlement_conflict",
  "unsafe_current_payment_void",
] as const;

export class PaymentConflict extends ApiError {
  constructor(public readonly code: (typeof conflictCodes)[number] | null) {
    super("The subscription payment could not be changed.", 409);
  }
}

function paymentsPath(organizationId: number) {
  return `/api/platform/organizations/${organizationId}/subscription-payments`;
}

export async function listVersionedSubscriptionPayments(organizationId: number): Promise<VersionedSubscriptionPayment[]> {
  const data = await leaderFetch<{ subscription_payments: VersionedSubscriptionPayment[] }>(paymentsPath(organizationId));
  return data.subscription_payments;
}

async function submitChange(path: string, method: "PATCH" | "POST", input: PaymentChangeReview): Promise<PaymentChangeResult> {
  const response = await apiFetch(path, { method, body: JSON.stringify(input) });
  if (response.status === 409) {
    const error: { code?: unknown } | null = await response.json().catch(() => null);
    throw new PaymentConflict(conflictCodes.find((code) => code === error?.code) ?? null);
  }
  if (!response.ok) await parseErrorResponse(response);
  return response.json();
}

export function correctSubscriptionPayment(
  organizationId: number,
  paymentId: number,
  input: PaymentCoverage & PaymentChangeReview,
): Promise<PaymentChangeResult> {
  return submitChange(`${paymentsPath(organizationId)}/${paymentId}`, "PATCH", input);
}

export function voidSubscriptionPayment(
  organizationId: number,
  paymentId: number,
  input: PaymentChangeReview,
): Promise<PaymentChangeResult> {
  return submitChange(`${paymentsPath(organizationId)}/${paymentId}/void`, "POST", input);
}

export function isPaymentEditable(payment: VersionedSubscriptionPayment): boolean {
  // During rollout an older backend may not supply revision. Keep the
  // history readable, but do not offer edits without a concurrency token.
  return Number.isInteger(payment.revision) && payment.revision > 0 && !payment.voided_at;
}
