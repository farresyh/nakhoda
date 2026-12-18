"use client";

import React, { useEffect, useId, useRef, useState } from "react";
import DataTableContainer, { STICKY_FIRST_COL_CLASS, STICKY_LAST_COL_CLASS } from "@/components/common/DataTableContainer";
import { Column, DataTable } from "@/components/ui/data-table/DataTable";
import Badge from "@/components/ui/badge/Badge";
import Button from "@/components/ui/button/Button";
import { Modal } from "@/components/ui/modal";
import CredentialDeliveryNotice from "@/components/auth/CredentialDeliveryNotice";
import type { CredentialDelivery } from "@/lib/api/credentialDelivery";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import FileInput from "@/components/form/input/FileInput";
import {
  ApiError,
  FEATURE_MODULES,
  PlatformOrgUser,
  PlatformOrganization,
  PlatformSharingGroup,
  RecordSubscriptionPaymentInput,
  assignModules,
  setLeaderAcpAssignment,
  assignSharingGroup,
  getPlatformOrganization,
  getReceiptDownloadUrl,
  listPlatformOrgUsers,
  listSharingGroups,
  presignReceiptUpload,
  reactivatePlatformOrganization,
  recordSubscriptionPayment,
  resetPlatformUserPassword,
  suspendPlatformOrganization,
  uploadReceiptToR2,
} from "@/lib/api";
import {
  canAttachReceipt,
  isPaymentEditable,
  listVersionedSubscriptionPayments,
  type PaymentChangeResult,
  type VersionedSubscriptionPayment,
} from "@/lib/api/platformPayments";
import { SubscriptionBadge } from "./PlatformOrganizationsManager";
import SubscriptionPaymentCorrectionDialog, { type PaymentChangeMode } from "./SubscriptionPaymentCorrectionDialog";
import SubscriptionReceiptDialog from "./SubscriptionReceiptDialog";
import { PaymentAuditHistoryDialog, PaymentHistoryActions, PaymentStatusBadge } from "./SubscriptionPaymentHistory";
import { detailSelectClassName, PAYMENT_TIERS, paymentPeriodLabel } from "./subscriptionPaymentPresentation";

type OrganizationOperation =
  | { kind: "suspend" }
  | { kind: "reactivate" }
  | { kind: "resetPassword"; user: PlatformOrgUser }
  | { kind: "leaderAcp"; user: PlatformOrgUser; assigned: boolean; groupId: number; revision: number }
  | { kind: "assignGroup"; value: string; label: string }
  | { kind: "toggleModule"; key: string; label: string; enabled: boolean }
  | { kind: "recordPayment"; input: RecordSubscriptionPaymentInput; receipt: File | null };

type OperationNotice = { message: string; warning?: boolean };

const emptyPaymentForm = {
  period_start: "",
  period_end: "",
  amount: "",
  tier_at_payment: "1" as RecordSubscriptionPaymentInput["tier_at_payment"],
};

export default function PlatformOrganizationDetailClient({ organizationId }: { organizationId: number }) {
  return <OrganizationDetail key={organizationId} organizationId={organizationId} />;
}

function OrganizationDetail({ organizationId }: { organizationId: number }) {
  const [org, setOrg] = useState<PlatformOrganization | null>(null);
  const [periodBilling, setPeriodBilling] = useState(false);
  const [payments, setPayments] = useState<VersionedSubscriptionPayment[]>([]);
  const [users, setUsers] = useState<PlatformOrgUser[]>([]);
  const [isLoading, setIsLoading] = useState(true);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [sharingGroups, setSharingGroups] = useState<PlatformSharingGroup[]>([]);
  const [operation, setOperation] = useState<OrganizationOperation | null>(null);
  const [operationError, setOperationError] = useState<string | null>(null);
  const [operationNotice, setOperationNotice] = useState<OperationNotice | null>(null);
  const [isWorking, setIsWorking] = useState(false);
  const [needsReview, setNeedsReview] = useState(false);
  const operationLock = useRef(false);
  const operationHeadingId = useId();
  const resetHeadingId = useId();

  // ADR-065 #7: keep the existing one-time safety fallback, only in memory
  // while the confirmed reset's result is open.
  const [resetCredential, setResetCredential] = useState<{ email: string; delivery?: CredentialDelivery } | null>(null);

  const [paymentForm, setPaymentForm] = useState(emptyPaymentForm);
  const [receiptFile, setReceiptFile] = useState<File | null>(null);
  const [receiptInputKey, setReceiptInputKey] = useState(0);
  const [recordError, setRecordError] = useState<string | null>(null);
  const [receiptError, setReceiptError] = useState<string | null>(null);
  const [billingNotice, setBillingNotice] = useState<OperationNotice | null>(null);
  const [paymentEditor, setPaymentEditor] = useState<{ payment: VersionedSubscriptionPayment; mode: PaymentChangeMode | "receipt" } | null>(null);
  const [auditPaymentId, setAuditPaymentId] = useState<number | null>(null);
  const [isCheckingPayment, setIsCheckingPayment] = useState(false);
  const paymentReadLock = useRef(false);

  async function refresh() {
    setIsLoading(true);
    setLoadError(null);
    try {
      const [orgData, paymentsData, sharingGroupsData, usersData] = await Promise.all([
        getPlatformOrganization(organizationId),
        listVersionedSubscriptionPayments(organizationId),
        listSharingGroups(),
        listPlatformOrgUsers(organizationId),
      ]);
      setOrg(orgData);
      setPeriodBilling(orgData.service_period_billing === true);
      setPayments(paymentsData);
      setSharingGroups(sharingGroupsData);
      setUsers(usersData);
    } catch {
      setLoadError("Unable to load this organization. Reload the page to try again.");
    } finally {
      setIsLoading(false);
    }
  }

  useEffect(() => {
    refresh();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [organizationId]);

  async function refreshBilling() {
    const [updatedOrg, updatedPayments] = await Promise.all([
      getPlatformOrganization(organizationId),
      listVersionedSubscriptionPayments(organizationId),
    ]);
    setOrg(updatedOrg);
    setPeriodBilling(updatedOrg.service_period_billing === true);
    setPayments(updatedPayments);
  }

  const dialogBusy = isWorking || operation !== null || resetCredential !== null ||
    isCheckingPayment || paymentEditor !== null || auditPaymentId !== null;
  const operationsDisabled = dialogBusy || needsReview;

  async function openPaymentEditor(paymentId: number, mode: PaymentChangeMode | "receipt") {
    if (operationsDisabled || operationLock.current || paymentReadLock.current) return;
    paymentReadLock.current = true;
    setIsCheckingPayment(true);
    setBillingNotice(null);
    try {
      const latest = await listVersionedSubscriptionPayments(organizationId);
      setPayments(latest);
      const payment = latest.find((item) => item.id === paymentId);
      if (!payment || !isPaymentEditable(payment) || (mode === "receipt" && !canAttachReceipt(payment))) {
        setBillingNotice({
          warning: true,
          message: payment?.voided_at
            ? "This payment has already been voided. Review its change history."
            : mode === "receipt" && payment?.receipt_path
              ? "A receipt is already attached. Use Receipt in the updated payment history."
              : "This payment is no longer editable. The latest Payment History is shown below.",
        });
        return;
      }
      setPaymentEditor({ payment, mode });
    } catch {
      setBillingNotice({ warning: true, message: "Unable to load the latest payment. Wait and try opening it again." });
    } finally {
      setIsCheckingPayment(false);
      paymentReadLock.current = false;
    }
  }

  async function reconcilePaymentHistory() {
    try {
      await refreshBilling();
    } catch {
      setNeedsReview(true);
      setBillingNotice({ warning: true, message: "The latest billing details could not be loaded. Reload before making any changes." });
      throw new Error("Billing refresh failed.");
    }
  }

  async function handlePaymentChange(result: PaymentChangeResult, notice?: string) {
    // Render the committed server row even if the following reconciliation fails.
    const updated = result.subscription_payment;
    setPayments((current) => current.map((payment) => payment.id === updated.id ? updated : payment));
    const outcome = notice ?? (updated.voided_at
      ? "Payment voided. The original record and any receipt were retained."
      : result.organization_entitlement_updated
        ? "Payment corrected. The organization’s tier and limits were updated."
        : "Payment corrected. The organization’s tier and limits were not changed.");
    try {
      await refreshBilling();
      setBillingNotice({ message: outcome });
    } catch {
      setNeedsReview(true);
      setBillingNotice({ warning: true, message: outcome + " Reload to see the latest billing summary." });
    }
    setPaymentEditor(null);
  }

  function requestOperation(next: OrganizationOperation) {
    if (operationsDisabled || operationLock.current) return;
    setOperationError(null);
    setOperationNotice(null);
    setOperation(next);
  }

  function closeOperation() {
    if (operationLock.current) return;
    setOperation(null);
    setOperationError(null);
  }

  function preparePayment(event: React.FormEvent) {
    event.preventDefault();
    if (operationsDisabled || operationLock.current) return;
    const { period_start, period_end, amount, tier_at_payment } = paymentForm;
    setRecordError(null);
    if (!period_start || !period_end || period_end < period_start) {
      setRecordError("Enter a payment period with an end date on or after the start date.");
      return;
    }
    const paymentAmount = amount === "" ? null : Number(amount);
    if (paymentAmount !== null && (!Number.isFinite(paymentAmount) || paymentAmount < 0)) {
      setRecordError("Enter a non-negative amount, or leave it blank.");
      return;
    }
    requestOperation({
      kind: "recordPayment",
      input: { period_start, period_end, amount: paymentAmount, tier_at_payment },
      receipt: receiptFile,
    });
  }

  async function confirmOperation() {
    if (!org || !operation || operationLock.current || needsReview) return;
    operationLock.current = true;
    setIsWorking(true);
    setOperationError(null);
    let submitted = false;

    try {
      switch (operation.kind) {
        case "suspend":
          setOrg(await suspendPlatformOrganization(org.id));
          setOperationNotice({ message: "Organization suspended. Its users no longer have access." });
          break;
        case "reactivate":
          setOrg(await reactivatePlatformOrganization(org.id));
          setOperationNotice({ message: "Organization reactivated. Billing was not changed." });
          break;
        case "resetPassword": {
          const { user, credential_delivery } = await resetPlatformUserPassword(operation.user.id);
          setUsers((current) => current.map((item) => item.id === user.id ? { ...item, ...user } : item));
          setResetCredential({ email: user.email, delivery: credential_delivery });
          break;
        }
        case "leaderAcp": {
          const assignment = await setLeaderAcpAssignment(org.id, operation.user.id, operation.groupId, operation.revision, operation.assigned);
          setUsers((current) => current.map((item) => item.id === operation.user.id ? { ...item, acp_assignment: assignment } : item));
          setOperationNotice({ message: operation.assigned
            ? `Individual ACP access recorded for ${operation.user.name}. Existing sign-in and subscription restrictions still apply.`
            : `Individual ACP access removed for ${operation.user.name}. Organization-wide access, if enabled, is unchanged.` });
          break;
        }
        case "assignGroup": {
          const groupId = operation.value === "none" ? null : Number(operation.value);
          setOrg(await assignSharingGroup(org.id, groupId));
          setUsers(await listPlatformOrgUsers(org.id));
          setOperationNotice({ message: "Sharing group updated." });
          break;
        }
        case "toggleModule": {
          const current = org.enabled_modules ?? [];
          const next = operation.enabled
            ? Array.from(new Set([...current, operation.key]))
            : current.filter((key) => key !== operation.key);
          setOrg(await assignModules(org.id, next));
          setOperationNotice({ message: `${operation.label} ${operation.enabled ? "enabled" : "disabled"}.` });
          break;
        }
        case "recordPayment": {
          let receiptPath: string | null = null;
          if (operation.receipt) {
            const extension = operation.receipt.name.split(".").pop()?.toLowerCase() || "pdf";
            const { upload_url, headers, receipt_path } = await presignReceiptUpload(org.id, extension);
            await uploadReceiptToR2(upload_url, headers, operation.receipt);
            receiptPath = receipt_path;
          }

          submitted = true;
          const recorded = await recordSubscriptionPayment(org.id, { ...operation.input, receipt_path: receiptPath });
          setPaymentForm(emptyPaymentForm);
          setReceiptFile(null);
          setReceiptInputKey((current) => current + 1);

          try {
            await refreshBilling();
            setOperationNotice({ message: recorded.effect?.state === "scheduled"
              ? "Payment recorded. The new tier is scheduled for the service start date (Malaysia time); today's tier is unchanged."
              : recorded.effect?.state === "history" ? "Historical payment recorded. Today's tier is unchanged."
              : "Payment recorded." });
          } catch {
            setNeedsReview(true);
            setOperationNotice({
              warning: true,
              message: "Payment was recorded, but the latest billing details could not be loaded. Reload and check Payment History. Do not record it again.",
            });
          }
          break;
        }
      }
      setOperation(null);
    } catch (error) {
      if (operation.kind === "recordPayment" && submitted && error instanceof ApiError && error.status === 409) {
        try {
          await refreshBilling();
        } catch {
          setNeedsReview(true);
        }
      }
      const problem = operationFailure(operation, error, submitted);
      setOperationError(problem.message);
      if (problem.warning) {
        setNeedsReview(true);
        setOperationNotice(problem);
      }
    } finally {
      operationLock.current = false;
      setIsWorking(false);
    }
  }

  async function handleDownloadReceipt(paymentId: number) {
    setReceiptError(null);
    try {
      const url = await getReceiptDownloadUrl(organizationId, paymentId);
      window.open(url, "_blank", "noopener,noreferrer");
    } catch {
      setReceiptError("Unable to open this receipt. Try again or reload the payment history.");
    }
  }

  if (isLoading) {
    return <div role="status" className="text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">Loading…</div>;
  }

  if (loadError || !org) {
    return (
      <OperationFeedback warning message={loadError ?? "Organization not found."} />
    );
  }

  const canRecordPayment = paymentForm.period_start && paymentForm.period_end;
  const confirmation = operation ? describeOperation(operation, org.name, periodBilling) : null;
  const auditPayment = auditPaymentId === null ? null : payments.find((payment) => payment.id === auditPaymentId);

  function paymentActions(payment: VersionedSubscriptionPayment) {
    return <PaymentHistoryActions
      payment={payment}
      disabled={dialogBusy}
      changeDisabled={operationsDisabled}
      onChange={(mode) => openPaymentEditor(payment.id, mode)}
      onReceipt={() => handleDownloadReceipt(payment.id)}
      onAddReceipt={() => openPaymentEditor(payment.id, "receipt")}
      onHistory={() => setAuditPaymentId(payment.id)}
    />;
  }

  return (
    <div className="space-y-6">
      {operationNotice && (!operation || !operationNotice.warning) && <OperationFeedback {...operationNotice} />}
      <div className="rounded-xl border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
        <div className="flex flex-wrap items-start justify-between gap-4">
          <div>
            <h3 className="text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">{org.name}</h3>
            <p className="text-theme-xs text-gray-400 dark:text-obsidian-outline">
              {org.code} · {org.vertical}
            </p>
          </div>
          <Button
            size="sm"
            variant="outline"
            onClick={() => requestOperation({ kind: org.status === "active" ? "suspend" : "reactivate" })}
            disabled={operationsDisabled}
          >
            {org.status === "active" ? "Suspend Account" : "Reactivate Account"}
          </Button>
        </div>
        <div className="mt-5 grid grid-cols-2 gap-4 sm:grid-cols-4">
          <Field label="Tier" value={PAYMENT_TIERS[org.tier] ?? org.tier} />
          <Field label="Subscription" value={<SubscriptionBadge status={org.subscription_status} />} />
          <Field
            label="Access"
            value={
              <Badge size="sm" color={org.status === "active" ? "success" : "light"}>
                {org.status === "active" ? "Active" : "Suspended"}
              </Badge>
            }
          />
          <Field
            label="Trial ends"
            value={org.trial_ends_at ? new Date(org.trial_ends_at).toLocaleDateString() : "—"}
          />
        </div>
        <div className="mt-5 max-w-xs">
          <Label htmlFor="sharing-group">Sharing Group</Label>
          <select
            id="sharing-group"
            className={detailSelectClassName}
            value={org.knowledge_sharing_group_id ?? "none"}
            disabled={operationsDisabled}
            onChange={(event) => {
              const value = event.target.value;
              const label = value === "none" ? "Ungrouped" : sharingGroups.find((group) => String(group.id) === value)?.name;
              if (label) requestOperation({ kind: "assignGroup", value, label });
            }}
          >
            <option value="none">Ungrouped</option>
            {sharingGroups.map((group) => <option key={group.id} value={group.id}>{group.name}</option>)}
          </select>
        </div>
        <div className="mt-5">
          <Label>Feature Modules</Label>
          <div className="space-y-2">
            {FEATURE_MODULES.map((module) => (
              <label key={module.key} className="flex items-center gap-2 text-theme-sm text-gray-700 dark:text-obsidian-on-surface-variant">
                <input
                  type="checkbox"
                  checked={(org.enabled_modules ?? []).includes(module.key)}
                  onChange={(e) => requestOperation({
                    kind: "toggleModule",
                    key: module.key,
                    label: module.label,
                    enabled: e.target.checked,
                  })}
                  disabled={operationsDisabled}
                  className="h-4 w-4 rounded border-gray-300 text-brand-800 dark:text-brand-500 focus:ring-brand-500"
                />
                {module.label}
              </label>
            ))}
          </div>
        </div>
      </div>

      <div className="rounded-xl border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
        <h4 className="mb-4 text-theme-sm font-semibold text-gray-800 dark:text-obsidian-on-surface">Users</h4>
        <div className="space-y-3">
          {users.length === 0 && (
            <p className="text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">No users yet.</p>
          )}
          {users.map((user) => (
            <div key={user.id} className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-100 px-4 py-3 dark:border-obsidian-outline-variant">
              <div className="min-w-0">
                <span className="block truncate font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">
                  {user.name}
                </span>
                <span className="block truncate text-theme-xs text-gray-400 dark:text-obsidian-outline">{user.email}</span>
              </div>
              <div className="flex items-center gap-3">
                {user.acp_assignment && org.knowledge_sharing_group_id !== null &&
                  (user.role === "leader" || user.acp_assignment.assigned) && (
                  <button
                    type="button"
                    className="text-theme-xs font-medium text-brand-800 dark:text-brand-500 disabled:opacity-50"
                    aria-label={`${user.acp_assignment.assigned ? "Revoke" : "Grant"} individual ACP for ${user.name}`}
                    disabled={operationsDisabled}
                    onClick={() => requestOperation({ kind: "leaderAcp", user, assigned: !user.acp_assignment!.assigned,
                      groupId: org.knowledge_sharing_group_id!, revision: user.acp_assignment!.revision })}
                  >
                    {user.acp_assignment.assigned ? "Revoke individual ACP" : "Grant individual ACP"}
                  </button>
                )}
                <Badge size="sm" color={user.status === "active" ? "success" : "light"}>
                  {user.role === "leader" ? "Leader" : "Agent"}
                </Badge>
                <button
                  type="button"
                  onClick={() => requestOperation({ kind: "resetPassword", user })}
                  disabled={operationsDisabled || user.status !== "active"}
                  aria-label={`Send password link to ${user.name}`}
                  className="text-theme-xs font-medium text-gray-500 hover:text-brand-800 dark:text-obsidian-on-surface-variant dark:hover:text-brand-500 disabled:opacity-50"
                >
                  {user.must_change_password ? "Send setup link" : "Send reset link"}
                </button>
              </div>
            </div>
          ))}
        </div>
      </div>

      <div className="rounded-xl border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
        <h4 className="mb-4 text-theme-sm font-semibold text-gray-800 dark:text-obsidian-on-surface">Record Payment</h4>
        <form onSubmit={preparePayment} className="space-y-5">
          {recordError && <OperationFeedback warning message={recordError} />}
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
              <Label htmlFor="period-start">
                Period start <span className="text-error-500">*</span>
              </Label>
              <Input
                id="period-start"
                type="date"
                value={paymentForm.period_start}
                onChange={(e) => setPaymentForm({ ...paymentForm, period_start: e.target.value })}
                disabled={operationsDisabled}
              />
            </div>
            <div>
              <Label htmlFor="period-end">
                Period end <span className="text-error-500">*</span>
              </Label>
              <Input
                id="period-end"
                type="date"
                value={paymentForm.period_end}
                onChange={(e) => setPaymentForm({ ...paymentForm, period_end: e.target.value })}
                disabled={operationsDisabled}
              />
            </div>
            <div>
              <Label htmlFor="amount">Amount (RM)</Label>
              <Input
                id="amount"
                type="number"
                value={paymentForm.amount}
                onChange={(e) => setPaymentForm({ ...paymentForm, amount: e.target.value })}
                disabled={operationsDisabled}
              />
            </div>
            <div>
              <Label htmlFor="tier-at-payment">Tier</Label>
              <select
                id="tier-at-payment"
                className={detailSelectClassName}
                value={paymentForm.tier_at_payment}
                onChange={(e) => setPaymentForm({ ...paymentForm, tier_at_payment: e.target.value as RecordSubscriptionPaymentInput["tier_at_payment"] })}
                disabled={operationsDisabled}
              >
                {Object.entries(PAYMENT_TIERS).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
              </select>
            </div>
          </div>
          <fieldset disabled={operationsDisabled} className="disabled:opacity-60">
            <label>
              <span className="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400">Receipt (optional)</span>
              <FileInput
                key={receiptInputKey}
                accept="application/pdf,image/*"
                onChange={(e) => setReceiptFile(e.target.files?.[0] ?? null)}
              />
            </label>
          </fieldset>
          <Button type="submit" size="sm" disabled={!canRecordPayment || operationsDisabled}>
            Record Payment
          </Button>
        </form>
      </div>

      <div>
        <h4 className="mb-3 text-theme-sm font-semibold text-gray-800 dark:text-obsidian-on-surface">Payment History</h4>
        {isCheckingPayment && <OperationFeedback message="Checking the latest payment record…" />}
        {billingNotice && !paymentEditor && <div className="mb-3"><OperationFeedback {...billingNotice} /></div>}
        {receiptError && <div className="mb-3"><OperationFeedback warning message={receiptError} /></div>}
        {/* ADR-067: lg:1024px split-point, not md:768px. */}
        <div className="hidden lg:block">
          <DataTableContainer>
            <DataTable
              value={payments}
              paginator
              rows={10}
              rowsPerPageOptions={[10, 25, 50]}
              emptyMessage={
                <div className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                  No payments recorded yet.
                </div>
              }
            >
              <Column
                field="period_start"
                header="Period"
                sortable
                headerClassName={STICKY_FIRST_COL_CLASS}
                bodyClassName={STICKY_FIRST_COL_CLASS}
                body={(payment: VersionedSubscriptionPayment) => (
                  <span className="whitespace-nowrap text-theme-sm text-gray-700 dark:text-obsidian-on-surface-variant">
                    {paymentPeriodLabel(payment)}
                  </span>
                )}
              />
              <Column
                field="amount"
                header="Amount"
                sortable
                body={(payment: VersionedSubscriptionPayment) => (
                  <span className="whitespace-nowrap text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
                    {payment.amount ? `RM ${payment.amount}` : "—"}
                  </span>
                )}
              />
              <Column
                field="tier_at_payment"
                header="Tier"
                sortable
                body={(payment: VersionedSubscriptionPayment) => (
                  <span className="whitespace-nowrap text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
                    {PAYMENT_TIERS[payment.tier_at_payment] ?? payment.tier_at_payment}
                  </span>
                )}
              />
              <Column
                field="recorded_by_user.name"
                header="Recorded By"
                sortable
                body={(payment: VersionedSubscriptionPayment) => (
                  <span className="whitespace-nowrap text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
                    {payment.recorded_by_user?.name ?? "—"}
                  </span>
                )}
              />
              <Column header="Status" body={(payment: VersionedSubscriptionPayment) => <PaymentStatusBadge payment={payment} />} />
              <Column
                header="Actions"
                headerClassName={STICKY_LAST_COL_CLASS}
                bodyClassName={STICKY_LAST_COL_CLASS}
                body={paymentActions}
              />
            </DataTable>
          </DataTableContainer>
        </div>

        {/* Card view below lg:1024px (ADR-067), default pattern, see MASTER.md §11. */}
        <div className="space-y-3 lg:hidden">
          {payments.length === 0 && (
            <p className="rounded-lg border border-gray-200 bg-white px-4 py-6 text-center text-theme-sm text-gray-500 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-on-surface-variant">
              No payments recorded yet.
            </p>
          )}
          {payments.map((payment) => (
            <div
              key={payment.id}
              className="rounded-lg border border-gray-200 bg-white p-4 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container"
            >
              <div className="flex flex-wrap items-start justify-between gap-2">
                <span className="font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">
                  {paymentPeriodLabel(payment)}
                </span>
                <span className="text-theme-sm font-medium text-gray-800 dark:text-obsidian-on-surface">
                  {payment.amount ? `RM ${payment.amount}` : "—"}
                </span>
              </div>
              <div className="mt-2 flex flex-wrap items-center justify-between gap-2 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                <span>
                  {PAYMENT_TIERS[payment.tier_at_payment] ?? payment.tier_at_payment} · {payment.recorded_by_user?.name ?? "—"}
                </span>
                <PaymentStatusBadge payment={payment} />
              </div>
              <div className="mt-2 border-t border-gray-100 pt-1.5 dark:border-obsidian-outline-variant">
                {paymentActions(payment)}
              </div>
            </div>
          ))}
        </div>
      </div>

      {paymentEditor?.mode === "receipt" && (
        <SubscriptionReceiptDialog
          organizationId={organizationId}
          organizationName={org.name}
          payment={paymentEditor.payment}
          onClose={() => setPaymentEditor(null)}
          onRefresh={reconcilePaymentHistory}
          onSaved={(result) => handlePaymentChange(result, "Receipt attached. The original payment and account access are unchanged.")}
        />
      )}
      {paymentEditor && paymentEditor.mode !== "receipt" && (
        <SubscriptionPaymentCorrectionDialog
          key={`${paymentEditor.mode}:${paymentEditor.payment.id}:${paymentEditor.payment.revision}`}
          organizationId={organizationId}
          organizationName={org.name}
          mode={paymentEditor.mode}
          payment={paymentEditor.payment}
          onClose={() => setPaymentEditor(null)}
          onRefresh={reconcilePaymentHistory}
          onSaved={handlePaymentChange}
        />
      )}
      {auditPayment && <PaymentAuditHistoryDialog payment={auditPayment} onClose={() => setAuditPaymentId(null)} />}

      {confirmation && (
        <Modal isOpen onClose={closeOperation} labelledBy={operationHeadingId} showCloseButton={false} size="sm" className="p-6">
          <section aria-labelledby={operationHeadingId}>
            <h4 id={operationHeadingId} className="mb-3 text-lg font-medium text-gray-800 dark:text-white/90">{confirmation.title}</h4>
            <p className="mb-5 text-sm text-gray-600 dark:text-gray-400">{confirmation.message}</p>
            {operationError && <OperationFeedback warning message={operationError} />}
            <div className="mt-5 flex flex-wrap items-center justify-end gap-3">
              <Button type="button" size="sm" variant="outline" onClick={closeOperation} disabled={isWorking}>
                {needsReview ? "Close" : "Cancel"}
              </Button>
              {!needsReview && (
                <Button type="button" size="sm" onClick={confirmOperation} disabled={isWorking}>
                  {isWorking ? "Working…" : confirmation.label}
                </Button>
              )}
            </div>
            {isWorking && <p role="status" className="sr-only">Waiting for confirmation from the server.</p>}
          </section>
        </Modal>
      )}

      <Modal isOpen={resetCredential !== null} onClose={() => setResetCredential(null)} labelledBy={resetHeadingId} showCloseButton={false} size="md" className="p-6">
        <h4 id={resetHeadingId} className="mb-3 text-lg font-medium text-gray-800 dark:text-white/90">Password link</h4>
        {resetCredential && <CredentialDeliveryNotice email={resetCredential.email} delivery={resetCredential.delivery} />}
        <div className="flex justify-end">
          <Button size="sm" onClick={() => setResetCredential(null)}>
            Done
          </Button>
        </div>
      </Modal>
    </div>
  );
}

function describeOperation(operation: OrganizationOperation, organization: string, periodBilling: boolean) {
  switch (operation.kind) {
    case "suspend":
      return {
        title: `Suspend ${organization}?`,
        label: "Suspend Account",
        message: "Suspending blocks access for all users in this organization. Open sessions will be signed out when they next contact Nakhoda. Billing and records are not changed.",
      };
    case "reactivate":
      return {
        title: `Reactivate ${organization}?`,
        label: "Reactivate Account",
        message: "This removes the organization suspension. It does not renew a subscription or reactivate individual disabled accounts.",
      };
    case "resetPassword":
      return {
        title: `Send a password link to ${operation.user.name}?`,
        label: "Send link",
        message: `Nakhoda will email a password link to ${operation.user.email}. When the user chooses a new password, their old sessions will end.`,
      };
    case "leaderAcp":
      return {
        title: `${operation.assigned ? "Grant" : "Revoke"} individual ACP for ${operation.user.name}?`,
        label: operation.assigned ? "Grant individual ACP" : "Revoke individual ACP",
        message: `This changes only the named account in ${organization}. It does not change organization modules, subscription status or other members. Existing sign-in requirements still apply.`,
      };
    case "assignGroup":
      return {
        title: `Change sharing group for ${organization}?`,
        label: "Change sharing group",
        message: `New sharing group: ${operation.label}. This changes which organizations can access shared knowledge and role-play scenarios; individual ACP grants from the previous group will end. It does not move or delete knowledge records.`,
      };
    case "toggleModule":
      return {
        title: `${operation.enabled ? "Enable" : "Disable"} ${operation.label}?`,
        label: operation.enabled ? "Enable feature" : "Disable feature",
        message: operation.enabled
          ? `Users in ${organization} will be given access to this feature.`
          : `Users in ${organization} will lose access to this feature. Saved records are not deleted.`,
      };
    case "recordPayment": {
      const { period_start, period_end, tier_at_payment, amount } = operation.input;
      return {
        title: `Record payment for ${organization}?`,
        label: "Record Payment",
        message: `${period_start} to ${period_end}, ${PAYMENT_TIERS[tier_at_payment]}, ${amount == null ? "no amount entered" : `RM ${amount}`}. ${periodBilling ? "The plan follows the service period in Malaysia. A future renewal will not change today's tier; an ended period is recorded as history only." : "This creates a payment record and sets the organization's billing status and tier."} Only confirm if the payment was received.`,
      };
    }
  }
}

function operationFailure(operation: OrganizationOperation, failure: unknown, paymentSubmitted: boolean): OperationNotice {
  const status = failure instanceof ApiError ? failure.status : null;

  if (status === 401 || status === 403 || status === 419) {
    return { warning: true, message: "Your session or permission could not be verified. Sign in again before making changes." };
  }
  if (operation.kind === "recordPayment" && !paymentSubmitted) {
    return { message: "The receipt could not be uploaded. No payment was recorded. Try again, or cancel and check the file." };
  }
  if (operation.kind === "recordPayment" && status === 409) {
    return {
      message: "No payment was recorded. Check Payment History for duplicate dates or overlapping tiers, and review any custom limits before retrying.",
    };
  }
  if (operation.kind === "leaderAcp" && status === 409) return { warning: true, message: "The assignment or sharing group changed. Reload before deciding again." };
  if (status === 422) {
    return {
      message: operation.kind === "recordPayment"
        ? (failure instanceof ApiError ? (failure.errors?.period_start ? "Check the service dates. For a first paid period, include today in Malaysia." : "The payment details were not accepted. Cancel and check the dates, amount, and receipt.") : "Check the payment details.")
        : "The change was not accepted. Cancel and review the current settings before trying again.",
    };
  }
  if (status === 429) return { message: "Too many requests. Wait a moment before trying again." };
  if (status === 404) return { warning: true, message: "This record could not be found. Reload the page and review the latest information." };
  if (operation.kind === "resetPassword") {
    return {
      warning: true,
      message: "Nakhoda could not confirm delivery. The recipient may already have received a message. Reload and verify their inbox before sending another link.",
    };
  }
  if (operation.kind === "recordPayment") {
    return {
      warning: true,
      message: "Nakhoda could not confirm whether the payment was recorded. Reload and check Payment History before trying again.",
    };
  }
  return { warning: true, message: "Nakhoda could not confirm the change. Reload and review the current settings before trying again." };
}

function OperationFeedback({ message, warning }: OperationNotice) {
  return (
    <p
      role={warning ? "alert" : "status"}
      className={warning
        ? "rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-700 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400"
        : "rounded-lg border border-success-300 bg-success-50 px-4 py-3 text-sm text-success-800 dark:border-success-500/30 dark:bg-success-500/15 dark:text-success-400"}
    >
      {message}
    </p>
  );
}

function Field({ label, value }: { label: string; value: React.ReactNode }) {
  return (
    <div>
      <div className="text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">{label}</div>
      <div className="mt-1 text-theme-sm font-medium text-gray-800 dark:text-obsidian-on-surface">{value}</div>
    </div>
  );
}
