"use client";

import { useId } from "react";
import Badge from "@/components/ui/badge/Badge";
import Button from "@/components/ui/button/Button";
import { Modal } from "@/components/ui/modal";
import {
  canAttachReceipt,
  isPaymentEditable,
  type PaymentAuditSnapshot,
  type VersionedSubscriptionPayment,
} from "@/lib/api/platformPayments";
import type { PaymentChangeMode } from "./SubscriptionPaymentCorrectionDialog";
import { auditTimeLabel, PAYMENT_TIERS, paymentPeriodLabel } from "./subscriptionPaymentPresentation";

export function PaymentStatusBadge({ payment }: { payment: VersionedSubscriptionPayment }) {
  if (payment.voided_at) return <Badge size="sm" color="error">Voided</Badge>;
  switch (payment.effect?.state) {
    case "scheduled": return <Badge size="sm" color="info">Tier scheduled</Badge>;
    case "review": return <Badge size="sm" color="warning">Tier needs review</Badge>;
    case "applied": return <Badge size="sm" color="success">Tier applied</Badge>;
    case "history": return <Badge size="sm" color="light">History only</Badge>;
    default: return <Badge size="sm" color="light">Recorded</Badge>;
  }
}

export function PaymentHistoryActions({
  payment, disabled, changeDisabled, onReceipt, onAddReceipt, onChange, onHistory,
}: {
  payment: VersionedSubscriptionPayment;
  disabled: boolean;
  changeDisabled: boolean;
  onReceipt: () => void;
  onAddReceipt: () => void;
  onChange: (mode: PaymentChangeMode) => void;
  onHistory: () => void;
}) {
  const label = `payment #${payment.id}`;
  const actionClass = "inline-flex min-h-11 items-center rounded px-1.5 py-2 text-theme-xs font-medium text-brand-800 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-500 disabled:opacity-50 dark:text-brand-500";
  return (
    <div className="flex flex-wrap items-center gap-1">
      {payment.receipt_path && (
        <button type="button" onClick={onReceipt} aria-label={`View receipt for ${label}`} className={actionClass}>
          Receipt
        </button>
      )}
      {canAttachReceipt(payment) && (
        <button type="button" disabled={changeDisabled} onClick={onAddReceipt} aria-label={`Add receipt for ${label}`} className={actionClass}>
          Add receipt
        </button>
      )}
      {isPaymentEditable(payment) && (
        <>
          <button type="button" disabled={changeDisabled} onClick={() => onChange("correct")}
            aria-label={`Correct ${label}`} className={actionClass}>Correct</button>
          <button type="button" disabled={changeDisabled} onClick={() => onChange("void")}
            aria-label={`Void ${label}`} className={actionClass}>Void</button>
        </>
      )}
      {((payment.audit_events?.length ?? 0) > 0 || payment.voided_at) && (
        <button type="button" onClick={onHistory} disabled={disabled} aria-label={`History for ${label}`} className={actionClass}>
          History
        </button>
      )}
    </div>
  );
}

export function PaymentAuditHistoryDialog({
  payment, onClose,
}: {
  payment: VersionedSubscriptionPayment;
  onClose: () => void;
}) {
  const titleId = useId();
  // API returns ascending payment revisions, not wall-clock order.
  const events = [...(payment.audit_events ?? [])].reverse();
  return (
    <Modal isOpen onClose={onClose} labelledBy={titleId} showCloseButton={false} size="md" className="p-6">
      <section aria-labelledby={titleId}>
        <h4 id={titleId} className="text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">
          Change history · Payment #{payment.id}
        </h4>
        <div className="mt-2"><PaymentStatusBadge payment={payment} /></div>
        {events.length === 0 ? (
          <p className="mt-4 text-sm text-gray-600 dark:text-obsidian-on-surface-variant">No change events are available.</p>
        ) : (
          <ol className="mt-4 space-y-3">
            {events.map((event) => (
              <li key={event.id} className="rounded-lg border border-gray-200 p-3 text-sm dark:border-obsidian-outline-variant">
                <p className="font-semibold text-gray-800 dark:text-obsidian-on-surface">
                  {{ corrected: "Corrected", voided: "Voided", receipt_attached: "Receipt added" }[event.action] ?? "Payment updated"} · Revision {event.payment_revision}
                </p>
                <p className="mt-1 text-xs text-gray-600 dark:text-obsidian-on-surface-variant">
                  {event.actor?.name ?? (event.actor_id == null ? "Operator unavailable" : `Operator #${event.actor_id}`)}
                  {" · "}
                  <time dateTime={event.created_at}>{auditTimeLabel(event.created_at)}</time>
                </p>
                <p className="mt-2 whitespace-pre-wrap text-gray-700 [overflow-wrap:anywhere] dark:text-obsidian-on-surface-variant">
                  <span className="font-medium">Reason: </span>{event.reason}
                </p>
                <dl className="mt-3 grid gap-2 sm:grid-cols-2">
                  <AuditSnapshot title="Before" snapshot={event.before} />
                  <AuditSnapshot title="After" snapshot={event.after} />
                </dl>
              </li>
            ))}
          </ol>
        )}
        <div className="mt-5 flex justify-end">
          <Button type="button" size="sm" variant="outline" onClick={onClose}>Close</Button>
        </div>
      </section>
    </Modal>
  );
}

function AuditSnapshot({ title, snapshot }: { title: string; snapshot: PaymentAuditSnapshot }) {
  const entitlement = snapshot.organization_entitlement;
  return (
    <div className="rounded-md bg-gray-50 p-2.5 dark:bg-obsidian-surface">
      <dt className="font-medium text-gray-800 dark:text-obsidian-on-surface">{title}</dt>
      <dd className="mt-1 text-xs text-gray-600 dark:text-obsidian-on-surface-variant">
        <div>{paymentPeriodLabel(snapshot)}</div>
        <div>{PAYMENT_TIERS[snapshot.tier_at_payment]}</div>
        <div>{snapshot.voided_at ? "Voided" : "Recorded"}</div>
        {snapshot.has_receipt !== undefined && <div>{snapshot.has_receipt ? "Receipt attached" : "No receipt"}</div>}
        {entitlement && (
          <ul className="mt-2 space-y-0.5">
            <li>Organization tier: {PAYMENT_TIERS[entitlement.tier]}</li>
            <li>Agent limit: {entitlement.agent_limit ?? "Unlimited"}</li>
            <li>Monthly messages: {entitlement.monthly_message_quota ?? "Unlimited"}</li>
            <li>Monthly role-plays: {entitlement.monthly_roleplay_quota ?? "Unlimited"}</li>
          </ul>
        )}
      </dd>
    </div>
  );
}
