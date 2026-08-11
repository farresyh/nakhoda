"use client";

import React, { useEffect, useState } from "react";
import {
  Table,
  TableBody,
  TableCell,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import TableSkeletonRows from "@/components/ui/table/TableSkeletonRows";
import DataTableContainer from "@/components/common/DataTableContainer";
import Badge from "@/components/ui/badge/Badge";
import Button from "@/components/ui/button/Button";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import FileInput from "@/components/form/input/FileInput";
import Select from "@/components/form/Select";
import {
  ApiError,
  FEATURE_MODULES,
  PlatformOrganization,
  PlatformSharingGroup,
  RecordSubscriptionPaymentInput,
  SubscriptionPayment,
  assignModules,
  assignSharingGroup,
  getPlatformOrganization,
  getReceiptDownloadUrl,
  listSharingGroups,
  listSubscriptionPayments,
  presignReceiptUpload,
  reactivatePlatformOrganization,
  recordSubscriptionPayment,
  suspendPlatformOrganization,
  uploadReceiptToR2,
} from "@/lib/api";
import { SubscriptionBadge } from "./PlatformOrganizationsManager";

const TIER_LABELS: Record<string, string> = { "1": "Tier 1", "2": "Tier 2", "3": "Tier 3", custom: "Unlimited" };

const emptyPaymentForm = {
  period_start: "",
  period_end: "",
  amount: "",
  tier_at_payment: "1" as RecordSubscriptionPaymentInput["tier_at_payment"],
};

export default function PlatformOrganizationDetailClient({ organizationId }: { organizationId: number }) {
  const [org, setOrg] = useState<PlatformOrganization | null>(null);
  const [payments, setPayments] = useState<SubscriptionPayment[]>([]);
  const [isLoading, setIsLoading] = useState(true);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [isTogglingStatus, setIsTogglingStatus] = useState(false);

  const [sharingGroups, setSharingGroups] = useState<PlatformSharingGroup[]>([]);
  const [isAssigningGroup, setIsAssigningGroup] = useState(false);
  const [assignGroupError, setAssignGroupError] = useState<string | null>(null);

  const [isAssigningModules, setIsAssigningModules] = useState(false);
  const [assignModulesError, setAssignModulesError] = useState<string | null>(null);

  const [paymentForm, setPaymentForm] = useState(emptyPaymentForm);
  const [receiptFile, setReceiptFile] = useState<File | null>(null);
  const [isRecording, setIsRecording] = useState(false);
  const [progressLabel, setProgressLabel] = useState<string | null>(null);
  const [recordError, setRecordError] = useState<string | null>(null);

  async function refresh() {
    setIsLoading(true);
    setLoadError(null);
    try {
      const [orgData, paymentsData, sharingGroupsData] = await Promise.all([
        getPlatformOrganization(organizationId),
        listSubscriptionPayments(organizationId),
        listSharingGroups(),
      ]);
      setOrg(orgData);
      setPayments(paymentsData);
      setSharingGroups(sharingGroupsData);
    } catch (err) {
      setLoadError(err instanceof ApiError ? err.message : "Unable to load this organization.");
    } finally {
      setIsLoading(false);
    }
  }

  useEffect(() => {
    refresh();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [organizationId]);

  async function handleToggleStatus() {
    if (!org) return;
    setIsTogglingStatus(true);
    try {
      const updated =
        org.status === "active"
          ? await suspendPlatformOrganization(org.id)
          : await reactivatePlatformOrganization(org.id);
      setOrg(updated);
    } catch {
      // list still shows the pre-toggle status; a retry is one click away.
    } finally {
      setIsTogglingStatus(false);
    }
  }

  // docs/adr.md ADR-045 #1 — the one actual-assign call site; the Sharing
  // Groups page only manages the group entity itself, never assigns here.
  async function handleAssignGroup(value: string) {
    if (!org) return;
    setAssignGroupError(null);
    setIsAssigningGroup(true);
    try {
      const updated = await assignSharingGroup(org.id, value === "none" ? null : Number(value));
      setOrg(updated);
    } catch (err) {
      setAssignGroupError(err instanceof ApiError ? err.message : "Unable to update the sharing group.");
    } finally {
      setIsAssigningGroup(false);
    }
  }

  // docs/adr.md ADR-046 #7 — org-specific feature module toggle, same
  // detail-page-checkbox pattern as the Sharing Group dropdown above.
  async function handleToggleModule(key: string, checked: boolean) {
    if (!org) return;
    const current = org.enabled_modules ?? [];
    const next = checked ? [...current, key] : current.filter((m) => m !== key);
    setAssignModulesError(null);
    setIsAssigningModules(true);
    try {
      const updated = await assignModules(org.id, next);
      setOrg(updated);
    } catch (err) {
      setAssignModulesError(err instanceof ApiError ? err.message : "Unable to update feature modules.");
    } finally {
      setIsAssigningModules(false);
    }
  }

  async function handleRecordPayment(e: React.FormEvent) {
    e.preventDefault();
    setRecordError(null);
    setIsRecording(true);
    try {
      let receiptPath: string | null = null;

      if (receiptFile) {
        setProgressLabel("Uploading receipt…");
        const extension = receiptFile.name.split(".").pop()?.toLowerCase() || "pdf";
        const { upload_url, headers, receipt_path } = await presignReceiptUpload(organizationId, extension);
        await uploadReceiptToR2(upload_url, headers, receiptFile);
        receiptPath = receipt_path;
      }

      setProgressLabel("Recording payment…");
      await recordSubscriptionPayment(organizationId, {
        period_start: paymentForm.period_start,
        period_end: paymentForm.period_end,
        amount: paymentForm.amount ? Number(paymentForm.amount) : null,
        receipt_path: receiptPath,
        tier_at_payment: paymentForm.tier_at_payment,
      });

      setPaymentForm(emptyPaymentForm);
      setReceiptFile(null);
      await refresh();
    } catch (err) {
      setRecordError(err instanceof ApiError ? err.message : "Unable to record this payment.");
    } finally {
      setIsRecording(false);
      setProgressLabel(null);
    }
  }

  async function handleDownloadReceipt(paymentId: number) {
    try {
      const url = await getReceiptDownloadUrl(organizationId, paymentId);
      window.open(url, "_blank", "noopener,noreferrer");
    } catch {
      // best-effort — the row's receipt link staying clickable is retry enough.
    }
  }

  if (isLoading) {
    return <div className="text-theme-sm text-gray-500 dark:text-gray-400">Loading…</div>;
  }

  if (loadError || !org) {
    return (
      <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
        {loadError ?? "Organization not found."}
      </div>
    );
  }

  const canRecordPayment = paymentForm.period_start && paymentForm.period_end;

  return (
    <div className="space-y-6">
      <div className="rounded-xl border border-gray-200 bg-white p-5 dark:border-white/[0.05] dark:bg-white/[0.03]">
        <div className="flex flex-wrap items-start justify-between gap-4">
          <div>
            <h3 className="text-lg font-semibold text-gray-800 dark:text-white/90">{org.name}</h3>
            <p className="text-theme-xs text-gray-400 dark:text-gray-500">
              {org.code} · {org.vertical}
            </p>
          </div>
          <Button size="sm" variant="outline" onClick={handleToggleStatus} disabled={isTogglingStatus}>
            {isTogglingStatus ? "Saving…" : org.status === "active" ? "Suspend Account" : "Reactivate Account"}
          </Button>
        </div>
        <div className="mt-5 grid grid-cols-2 gap-4 sm:grid-cols-4">
          <Field label="Tier" value={TIER_LABELS[org.tier] ?? org.tier} />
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
          <Select
            options={[
              { value: "none", label: "Ungrouped" },
              ...sharingGroups.map((group) => ({ value: String(group.id), label: group.name })),
            ]}
            defaultValue={org.knowledge_sharing_group_id ? String(org.knowledge_sharing_group_id) : "none"}
            onChange={handleAssignGroup}
          />
          {isAssigningGroup && <p className="mt-1 text-theme-xs text-gray-400 dark:text-gray-500">Saving…</p>}
          {assignGroupError && <p className="mt-1 text-theme-xs text-error-500">{assignGroupError}</p>}
        </div>
        <div className="mt-5">
          <Label>Feature Modules</Label>
          <div className="space-y-2">
            {FEATURE_MODULES.map((module) => (
              <label key={module.key} className="flex items-center gap-2 text-theme-sm text-gray-700 dark:text-gray-300">
                <input
                  type="checkbox"
                  checked={(org.enabled_modules ?? []).includes(module.key)}
                  onChange={(e) => handleToggleModule(module.key, e.target.checked)}
                  disabled={isAssigningModules}
                  className="h-4 w-4 rounded border-gray-300 text-brand-800 dark:text-brand-500 focus:ring-brand-500"
                />
                {module.label}
              </label>
            ))}
          </div>
          {isAssigningModules && <p className="mt-1 text-theme-xs text-gray-400 dark:text-gray-500">Saving…</p>}
          {assignModulesError && <p className="mt-1 text-theme-xs text-error-500">{assignModulesError}</p>}
        </div>
      </div>

      <div className="rounded-xl border border-gray-200 bg-white p-5 dark:border-white/[0.05] dark:bg-white/[0.03]">
        <h4 className="mb-4 text-theme-sm font-semibold text-gray-800 dark:text-white/90">Record Payment</h4>
        <form onSubmit={handleRecordPayment} className="space-y-5">
          {recordError && (
            <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
              {recordError}
            </div>
          )}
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
                disabled={isRecording}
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
                disabled={isRecording}
              />
            </div>
            <div>
              <Label htmlFor="amount">Amount (RM)</Label>
              <Input
                id="amount"
                type="number"
                value={paymentForm.amount}
                onChange={(e) => setPaymentForm({ ...paymentForm, amount: e.target.value })}
                disabled={isRecording}
              />
            </div>
            <div>
              <Label htmlFor="tier-at-payment">Tier</Label>
              <Select
                options={[
                  { value: "1", label: "Tier 1" },
                  { value: "2", label: "Tier 2" },
                  { value: "3", label: "Tier 3" },
                  { value: "custom", label: "Unlimited" },
                ]}
                defaultValue={paymentForm.tier_at_payment}
                onChange={(value) =>
                  setPaymentForm({ ...paymentForm, tier_at_payment: value as RecordSubscriptionPaymentInput["tier_at_payment"] })
                }
              />
            </div>
          </div>
          <div>
            <Label htmlFor="receipt">Receipt (optional)</Label>
            <FileInput
              accept="application/pdf,image/*"
              className={isRecording ? "pointer-events-none opacity-50" : ""}
              onChange={(e) => setReceiptFile(e.target.files?.[0] ?? null)}
            />
          </div>
          <Button size="sm" disabled={!canRecordPayment || isRecording}>
            {isRecording ? (progressLabel ?? "Recording…") : "Record Payment"}
          </Button>
        </form>
      </div>

      <div>
        <h4 className="mb-3 text-theme-sm font-semibold text-gray-800 dark:text-white/90">Payment History</h4>
        <DataTableContainer>
          <Table>
            <TableHeader className="border-b border-gray-100 dark:border-white/[0.05]">
              <TableRow>
                <TableCell isHeader className="px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Period
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Amount
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Tier
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Recorded By
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Receipt
                </TableCell>
              </TableRow>
            </TableHeader>
            <TableBody className="divide-y divide-gray-100 dark:divide-white/[0.05]">
              {isLoading && <TableSkeletonRows columns={5} />}
              {!isLoading && payments.length === 0 && (
                <TableRow>
                  <TableCell className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-gray-400">
                    No payments recorded yet.
                  </TableCell>
                </TableRow>
              )}
              {payments.map((payment) => (
                <TableRow key={payment.id}>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start text-theme-sm text-gray-700 dark:text-gray-300">
                    {formatDate(payment.period_start)} – {formatDate(payment.period_end)}
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start text-theme-sm text-gray-500 dark:text-gray-400">
                    {payment.amount ? `RM ${payment.amount}` : "—"}
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start text-theme-sm text-gray-500 dark:text-gray-400">
                    {TIER_LABELS[payment.tier_at_payment] ?? payment.tier_at_payment}
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start text-theme-sm text-gray-500 dark:text-gray-400">
                    {payment.recorded_by_user?.name ?? "—"}
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start">
                    {payment.receipt_path ? (
                      <button
                        onClick={() => handleDownloadReceipt(payment.id)}
                        className="text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline"
                      >
                        View
                      </button>
                    ) : (
                      <span className="text-theme-xs text-gray-400 dark:text-gray-500">—</span>
                    )}
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </DataTableContainer>
      </div>
    </div>
  );
}

function formatDate(value: string): string {
  return new Date(value).toLocaleDateString();
}

function Field({ label, value }: { label: string; value: React.ReactNode }) {
  return (
    <div>
      <div className="text-theme-xs text-gray-500 dark:text-gray-400">{label}</div>
      <div className="mt-1 text-theme-sm font-medium text-gray-800 dark:text-white/90">{value}</div>
    </div>
  );
}
