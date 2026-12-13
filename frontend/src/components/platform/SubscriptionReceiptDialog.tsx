"use client";

import { useId, useRef, useState, type FormEvent } from "react";
import Button from "@/components/ui/button/Button";
import { Modal } from "@/components/ui/modal";
import { ApiError } from "@/lib/api/client";
import { uploadReceiptToR2 } from "@/lib/api/platform";
import { attachMissingReceipt, presignMissingReceipt, type PaymentChangeResult, type VersionedSubscriptionPayment } from "@/lib/api/platformPayments";
import { paymentPeriodLabel } from "./subscriptionPaymentPresentation";

export default function SubscriptionReceiptDialog({ organizationId, organizationName, payment, onClose, onSaved, onRefresh }: {
  organizationId: number; organizationName: string; payment: VersionedSubscriptionPayment;
  onClose: () => void; onSaved: (result: PaymentChangeResult) => Promise<void>; onRefresh: () => Promise<void>;
}) {
  const id = useId();
  const [file, setFile] = useState<File | null>(null);
  const [busy, setBusy] = useState(false);
  const [needsReview, setNeedsReview] = useState(false);
  const [error, setError] = useState("");
  const lock = useRef(false);
  function close() { if (!lock.current) onClose(); }

  async function submit(event: FormEvent) {
    event.preventDefault();
    if (lock.current || needsReview) return;
    const extension = file?.name.split(".").pop()?.toLowerCase();
    if (!file || !extension || !["jpg", "jpeg", "png", "pdf"].includes(extension) || file.size < 1 || file.size > 5 * 1024 * 1024) {
      setError("Choose a non-empty PDF, PNG or JPEG up to 5 MB.");
      return;
    }
    lock.current = true;
    setBusy(true);
    setError("");
    let step: "prepare" | "upload" | "attach" = "prepare";
    try {
      const ticket = await presignMissingReceipt(organizationId, payment.id, payment.revision, extension);
      step = "upload";
      await uploadReceiptToR2(ticket.upload_url, ticket.headers, file);
      step = "attach";
      const result = await attachMissingReceipt(organizationId, payment.id, {
        expected_revision: payment.revision, upload_key: ticket.upload_key,
      });
      await onSaved(result);
    } catch (e) {
      const status = e instanceof ApiError ? e.status : null;
      if (step === "upload") {
        setError("Upload did not finish. No receipt was attached. Check the file and try again.");
      } else if (status === 422) {
        setError("The receipt was not accepted. Choose a PDF, PNG or JPEG up to 5 MB and try again.");
      } else if (status === 409 || status === 404 || step === "attach") {
        setNeedsReview(true);
        const message = status === 409 || status === 404
          ? "This payment has changed. No receipt was replaced."
          : "Nakhoda could not confirm the result. Check the payment history before retrying.";
        setError(message);
        try { await onRefresh(); setError(message + " Close to see the latest payment history."); }
        catch { setError(message + " Reload the page to check its current receipt."); }
      } else {
        setError("The upload could not be prepared. Check your session and try again.");
      }
    } finally {
      lock.current = false;
      setBusy(false);
    }
  }
  return <Modal isOpen onClose={close} labelledBy={id + "-title"} showCloseButton={false} size="sm" className="p-6">
    <h4 id={id + "-title"} className="text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">Add receipt</h4>
    <p className="mt-2 text-sm text-gray-600 dark:text-obsidian-on-surface-variant">{organizationName} · Payment #{payment.id} · {paymentPeriodLabel(payment)}</p>
    <p className="mt-2 text-sm text-gray-600 dark:text-obsidian-on-surface-variant">Check the file before attaching it. A receipt cannot be replaced here. The payment and account access stay unchanged.</p>
    <form className="mt-4 space-y-4" onSubmit={submit}>
      <label htmlFor={id + "-file"} className="block text-sm font-medium text-gray-700 dark:text-gray-300">Receipt file (PDF, PNG or JPEG, up to 5 MB)</label>
      <input id={id + "-file"} type="file" accept=".pdf,.png,.jpg,.jpeg" required disabled={busy || needsReview}
        className="block w-full min-w-0 text-sm" onChange={(e) => { setFile(e.target.files?.[0] ?? null); setError(""); }} />
      {error && <p role="alert" className="text-sm text-error-700 dark:text-error-400">{error}</p>}
      <div className="flex flex-wrap justify-end gap-3">
        <Button size="sm" type="button" variant="outline" disabled={busy} onClick={close}>{needsReview ? "Close" : "Cancel"}</Button>
        {!needsReview && <Button size="sm" type="submit" disabled={busy || !file}>{busy ? "Attaching…" : "Attach receipt"}</Button>}
      </div>
    </form>
  </Modal>;
}
