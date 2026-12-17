"use client";

import { FormEvent, useId, useRef, useState } from "react";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import Button from "@/components/ui/button/Button";
import { Modal } from "@/components/ui/modal";
import { ApiError } from "@/lib/api/client";
import {
  correctSubscriptionPayment,
  PaymentConflict,
  voidSubscriptionPayment,
  type PaymentChangeResult,
  type PaymentCoverage,
  type VersionedSubscriptionPayment,
} from "@/lib/api/platformPayments";
import { detailSelectClassName, PAYMENT_TIERS, paymentDateInput, paymentPeriodLabel } from "./subscriptionPaymentPresentation";

export type PaymentChangeMode = "correct" | "void";

const REASON_LIMIT = 500;

type Props = {
  organizationId: number;
  organizationName: string;
  mode: PaymentChangeMode;
  payment: VersionedSubscriptionPayment;
  onClose: () => void;
  onRefresh: () => Promise<void>;
  onSaved: (result: PaymentChangeResult) => Promise<void>;
};

export default function SubscriptionPaymentCorrectionDialog({
  organizationId, organizationName, mode, payment, onClose, onRefresh, onSaved,
}: Props) {
  const id = useId();
  const original: PaymentCoverage = {
    period_start: paymentDateInput(payment.period_start),
    period_end: paymentDateInput(payment.period_end),
    tier_at_payment: payment.tier_at_payment,
  };
  const [draft, setDraft] = useState(original);
  const [reason, setReason] = useState("");
  const [error, setError] = useState("");
  const [isPending, setIsPending] = useState(false);
  const [needsReview, setNeedsReview] = useState(false);
  const pending = useRef(false);
  const isVoid = mode === "void";

  function close() {
    if (!pending.current) onClose();
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (pending.current || needsReview) return;

    const auditReason = reason.trim();
    if (!auditReason || auditReason.length > REASON_LIMIT) {
      setError("Enter a reason of 1–500 characters.");
      return;
    }
    if (!isVoid) {
      if (!draft.period_start || !draft.period_end || draft.period_end < draft.period_start) {
        setError("Enter both dates. The end date must be on or after the start date.");
        return;
      }
      if (draft.period_start === original.period_start && draft.period_end === original.period_end &&
        draft.tier_at_payment === original.tier_at_payment) {
        setError("Change at least one date or the tier before saving.");
        return;
      }
    }

    pending.current = true;
    setIsPending(true);
    setError("");
    const review = { reason: auditReason, expected_revision: payment.revision };
    try {
      const result = isVoid
        ? await voidSubscriptionPayment(organizationId, payment.id, review)
        : await correctSubscriptionPayment(organizationId, payment.id, { ...draft, ...review });
      await onSaved(result);
    } catch (failure) {
      const status = failure instanceof ApiError ? failure.status : null;
      if (status === 422) {
        setError(isVoid
          ? "The reason was not accepted. Check the reason and try again."
          : "The correction was not accepted. Check the dates, tier, and reason.");
      } else if (status === 429) {
        setError("Too many requests. Wait a moment before trying again.");
      } else if (status === 401 || status === 403 || status === 419) {
        setNeedsReview(true);
        setError("Your session or permission could not be verified. Close this dialog and sign in again.");
      } else {
        setNeedsReview(true);
        const message = paymentChangeError(failure, status);
        setError(message);
        try {
          await onRefresh();
          setError(message + " Payment History was refreshed. Close this dialog to review the latest record.");
        } catch {
          setError(message + " The latest history could not be loaded. Reload this page before making another change.");
        }
      }
    } finally {
      pending.current = false;
      setIsPending(false);
    }
  }

  return (
    <Modal isOpen onClose={close} labelledBy={id + "-title"} showCloseButton={false} size="md" className="p-6">
      <section aria-labelledby={`${id}-title`}>
        <h4 id={`${id}-title`} className="text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">
          {isVoid ? "Void payment" : "Correct payment"}
        </h4>
        <p className="mt-1 text-sm text-gray-600 dark:text-obsidian-on-surface-variant">{organizationName} · Payment #{payment.id}</p>
        <p className="mt-3 text-sm text-gray-600 dark:text-obsidian-on-surface-variant">
          {isVoid
            ? "The payment will be marked void, not deleted. Its receipt remains available. This does not issue a refund. Nakhoda blocks a void that would leave the organization without an equivalent current payment."
            : "Only the dates and tier can change. The recorded amount and receipt stay the same. Correcting a tier may update the organization’s tier and limits if this payment controls current entitlement."}
        </p>
        <form onSubmit={submit} className="mt-4 space-y-4">
          <div className="grid gap-2 rounded-lg border border-gray-200 p-3 text-sm sm:grid-cols-2 dark:border-obsidian-outline-variant">
            <div>
              <p className="font-semibold text-gray-800 dark:text-obsidian-on-surface">Before</p>
              <p className="text-gray-600 dark:text-obsidian-on-surface-variant">{paymentPeriodLabel(original)}</p>
              <p className="text-gray-600 dark:text-obsidian-on-surface-variant">{PAYMENT_TIERS[original.tier_at_payment]}</p>
            </div>
            <div>
              <p className="font-semibold text-gray-800 dark:text-obsidian-on-surface">After</p>
              {isVoid ? <p className="text-error-700 dark:text-error-400">Voided · receipt retained</p> : (
                <>
                  <p className="text-gray-600 dark:text-obsidian-on-surface-variant">{paymentPeriodLabel(draft)}</p>
                  <p className="text-gray-600 dark:text-obsidian-on-surface-variant">{PAYMENT_TIERS[draft.tier_at_payment]}</p>
                </>
              )}
            </div>
          </div>
          {!isVoid && (
            <div className="grid gap-3 sm:grid-cols-2">
              <div>
                <Label htmlFor={`${id}-start`}>Period start</Label>
                <Input id={`${id}-start`} type="date" value={draft.period_start}
                  onChange={(event) => setDraft({ ...draft, period_start: event.target.value })} disabled={isPending || needsReview} />
              </div>
              <div>
                <Label htmlFor={`${id}-end`}>Period end</Label>
                <Input id={`${id}-end`} type="date" value={draft.period_end} min={draft.period_start}
                  onChange={(event) => setDraft({ ...draft, period_end: event.target.value })} disabled={isPending || needsReview} />
              </div>
              <div className="sm:col-span-2">
                <Label htmlFor={`${id}-tier`}>Tier</Label>
                <select id={`${id}-tier`} className={detailSelectClassName} value={draft.tier_at_payment}
                  onChange={(event) => setDraft({ ...draft, tier_at_payment: event.target.value as PaymentCoverage["tier_at_payment"] })}
                  disabled={isPending || needsReview}>
                  {Object.entries(PAYMENT_TIERS).map(([value, label]) => <option value={value} key={value}>{label}</option>)}
                </select>
              </div>
            </div>
          )}
          <div>
            <Label htmlFor={`${id}-reason`}>Reason (required)</Label>
            <textarea id={`${id}-reason`} aria-describedby={`${id}-reason-hint`}
              required maxLength={REASON_LIMIT} rows={3} value={reason}
              onChange={(event) => setReason(event.target.value)} disabled={isPending || needsReview}
              className="w-full resize-y rounded-md border border-gray-300 bg-white p-3 text-sm text-gray-800 focus:border-brand-300 focus:ring-3 focus:ring-brand-500/10 disabled:opacity-60 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90"
            />
            <p id={`${id}-reason-hint`} className="mt-1 text-xs text-gray-600 dark:text-obsidian-on-surface-variant">
              Saved in the audit history. Do not include card or personal details.
            </p>
          </div>
          {error && <p role="alert" className="rounded-md bg-error-50 p-3 text-sm text-error-700 dark:bg-error-500/15 dark:text-error-400">{error}</p>}
          <div className="flex flex-wrap items-center justify-end gap-3">
            <Button type="button" size="sm" variant="outline" onClick={close} disabled={isPending}>{needsReview ? "Close" : "Cancel"}</Button>
            {!needsReview && (
              <Button type="submit" size="sm" disabled={isPending}>
                {isPending ? "Saving…" : isVoid ? "Void payment" : "Save correction"}
              </Button>
            )}
          </div>
          {isPending && <p role="status" className="sr-only">Waiting for Nakhoda to confirm the result.</p>}
        </form>
      </section>
    </Modal>
  );
}

function paymentChangeError(failure: unknown, status: number | null): string {
  if (failure instanceof PaymentConflict) {
    switch (failure.code) {
      case "payment_revision_conflict":
        return "Another operator changed this payment. Your changes were not saved.";
      case "payment_voided":
        return "This payment is already voided and can no longer be changed.";
      case "payment_period_conflict":
        return "Another active payment already covers those exact dates. Your changes were not saved.";
      case "payment_tier_overlap":
        return "Different tiers cannot cover the same Malaysia service day. Review the overlapping dates.";
      case "unsafe_current_period_move":
        return "This would move the only period supporting the current plan. Review today's coverage first.";
      case "entitlement_conflict":
        return "The organization’s tier or limits were updated separately. Review them before correcting this tier.";
      case "unsafe_current_payment_void":
        return "This is the current payment without an identical replacement. It was not voided; correct it instead.";
      default:
        return "This payment could not be changed safely. Your changes were not saved.";
    }
  }
  if (status === 404) return "The payment is no longer available.";
  return "Nakhoda could not confirm the result. Check the latest history before retrying.";
}
