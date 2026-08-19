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
import DataTableContainer, { STICKY_FIRST_COL_CLASS, STICKY_LAST_COL_CLASS } from "@/components/common/DataTableContainer";
import Badge from "@/components/ui/badge/Badge";
import Button from "@/components/ui/button/Button";
import { Modal } from "@/components/ui/modal";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import FileInput from "@/components/form/input/FileInput";
import Select from "@/components/form/Select";
import {
  ApiError,
  FEATURE_MODULES,
  PlatformOrgUser,
  PlatformOrganization,
  PlatformSharingGroup,
  RecordSubscriptionPaymentInput,
  SubscriptionPayment,
  assignModules,
  assignSharingGroup,
  getPlatformOrganization,
  getReceiptDownloadUrl,
  listPlatformOrgUsers,
  listSharingGroups,
  listSubscriptionPayments,
  presignReceiptUpload,
  reactivatePlatformOrganization,
  recordSubscriptionPayment,
  resetPlatformUserPassword,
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
  const [users, setUsers] = useState<PlatformOrgUser[]>([]);
  const [isLoading, setIsLoading] = useState(true);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [isTogglingStatus, setIsTogglingStatus] = useState(false);

  // docs/adr.md ADR-065 #5/#7 — admin-mediated reset; the new temporary
  // password is returned once and shown in its own modal (fail-safe, same
  // pattern as TeamManager).
  const [resetCredential, setResetCredential] = useState<{ title: string; email: string; password: string } | null>(null);
  const [pendingResetId, setPendingResetId] = useState<number | null>(null);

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
      const [orgData, paymentsData, sharingGroupsData, usersData] = await Promise.all([
        getPlatformOrganization(organizationId),
        listSubscriptionPayments(organizationId),
        listSharingGroups(),
        listPlatformOrgUsers(organizationId),
      ]);
      setOrg(orgData);
      setPayments(paymentsData);
      setSharingGroups(sharingGroupsData);
      setUsers(usersData);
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

  // docs/adr.md ADR-065 #5 — platform admin can reset any user (leader or
  // agent) of this org, cross-org included.
  async function handleResetPassword(user: PlatformOrgUser) {
    setPendingResetId(user.id);
    try {
      const { temporary_password } = await resetPlatformUserPassword(user.id);
      setResetCredential({ title: "Password Reset", email: user.email, password: temporary_password });
    } catch {
      // best-effort — retry is one click away.
    } finally {
      setPendingResetId(null);
    }
  }

  if (isLoading) {
    return <div className="text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">Loading…</div>;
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
      <div className="rounded-xl border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
        <div className="flex flex-wrap items-start justify-between gap-4">
          <div>
            <h3 className="text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">{org.name}</h3>
            <p className="text-theme-xs text-gray-400 dark:text-obsidian-outline">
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
          {isAssigningGroup && <p className="mt-1 text-theme-xs text-gray-400 dark:text-obsidian-outline">Saving…</p>}
          {assignGroupError && <p className="mt-1 text-theme-xs text-error-500">{assignGroupError}</p>}
        </div>
        <div className="mt-5">
          <Label>Feature Modules</Label>
          <div className="space-y-2">
            {FEATURE_MODULES.map((module) => (
              <label key={module.key} className="flex items-center gap-2 text-theme-sm text-gray-700 dark:text-obsidian-on-surface-variant">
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
          {isAssigningModules && <p className="mt-1 text-theme-xs text-gray-400 dark:text-obsidian-outline">Saving…</p>}
          {assignModulesError && <p className="mt-1 text-theme-xs text-error-500">{assignModulesError}</p>}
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
                <Badge size="sm" color={user.status === "active" ? "success" : "light"}>
                  {user.role === "leader" ? "Leader" : "Agent"}
                </Badge>
                <button
                  onClick={() => handleResetPassword(user)}
                  disabled={pendingResetId === user.id}
                  title="Reset password"
                  className="text-theme-xs font-medium text-gray-500 hover:text-brand-800 dark:text-obsidian-on-surface-variant dark:hover:text-brand-500 disabled:opacity-50"
                >
                  {user.must_change_password ? "Reset (temp password pending)" : "Reset password"}
                </button>
              </div>
            </div>
          ))}
        </div>
      </div>

      <div className="rounded-xl border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
        <h4 className="mb-4 text-theme-sm font-semibold text-gray-800 dark:text-obsidian-on-surface">Record Payment</h4>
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
        <h4 className="mb-3 text-theme-sm font-semibold text-gray-800 dark:text-obsidian-on-surface">Payment History</h4>
        {/* ADR-067: lg:1024px split-point, not md:768px. */}
        <div className="hidden lg:block">
        <DataTableContainer>
          <Table>
            <TableHeader className="border-b border-gray-100 dark:border-obsidian-outline-variant">
              <TableRow>
                <TableCell isHeader className={`px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant ${STICKY_FIRST_COL_CLASS}`}>
                  Period
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Amount
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Tier
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Recorded By
                </TableCell>
                <TableCell isHeader className={`whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant ${STICKY_LAST_COL_CLASS}`}>
                  Receipt
                </TableCell>
              </TableRow>
            </TableHeader>
            <TableBody className="divide-y divide-gray-100 dark:divide-obsidian-outline-variant">
              {isLoading && <TableSkeletonRows columns={5} />}
              {!isLoading && payments.length === 0 && (
                <TableRow>
                  <TableCell className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                    No payments recorded yet.
                  </TableCell>
                </TableRow>
              )}
              {payments.map((payment) => (
                <TableRow key={payment.id}>
                  <TableCell className={`whitespace-nowrap px-5 py-4 text-start text-theme-sm text-gray-700 dark:text-obsidian-on-surface-variant ${STICKY_FIRST_COL_CLASS}`}>
                    {formatDate(payment.period_start)} – {formatDate(payment.period_end)}
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
                    {payment.amount ? `RM ${payment.amount}` : "—"}
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
                    {TIER_LABELS[payment.tier_at_payment] ?? payment.tier_at_payment}
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
                    {payment.recorded_by_user?.name ?? "—"}
                  </TableCell>
                  <TableCell className={`whitespace-nowrap px-5 py-4 text-start ${STICKY_LAST_COL_CLASS}`}>
                    {payment.receipt_path ? (
                      <button
                        onClick={() => handleDownloadReceipt(payment.id)}
                        className="text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline"
                      >
                        View
                      </button>
                    ) : (
                      <span className="text-theme-xs text-gray-400 dark:text-obsidian-outline">—</span>
                    )}
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </DataTableContainer>
        </div>

        {/* Card view below lg:1024px (ADR-067), default pattern, see MASTER.md §11. */}
        <div className="space-y-3 lg:hidden">
          {isLoading &&
            Array.from({ length: 2 }).map((_, i) => (
              <div key={i} className="h-24 animate-pulse rounded-lg border border-gray-200 bg-white dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container" />
            ))}
          {!isLoading && payments.length === 0 && (
            <p className="rounded-lg border border-gray-200 bg-white px-4 py-6 text-center text-theme-sm text-gray-500 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-on-surface-variant">
              No payments recorded yet.
            </p>
          )}
          {payments.map((payment) => (
            <div
              key={payment.id}
              className="rounded-lg border border-gray-200 bg-white p-4 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container"
            >
              <div className="flex items-start justify-between gap-3">
                <span className="font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">
                  {formatDate(payment.period_start)} – {formatDate(payment.period_end)}
                </span>
                <span className="shrink-0 text-theme-sm font-medium text-gray-800 dark:text-obsidian-on-surface">
                  {payment.amount ? `RM ${payment.amount}` : "—"}
                </span>
              </div>
              <div className="mt-2 flex items-center justify-between text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                <span>
                  {TIER_LABELS[payment.tier_at_payment] ?? payment.tier_at_payment} · {payment.recorded_by_user?.name ?? "—"}
                </span>
                {payment.receipt_path ? (
                  <button
                    onClick={() => handleDownloadReceipt(payment.id)}
                    className="font-medium text-brand-800 dark:text-brand-500 hover:underline"
                  >
                    View receipt
                  </button>
                ) : (
                  <span className="text-gray-400 dark:text-obsidian-outline">No receipt</span>
                )}
              </div>
            </div>
          ))}
        </div>
      </div>

      <Modal isOpen={resetCredential !== null} onClose={() => setResetCredential(null)} size="md" className="p-6">
        <h4 className="mb-3 text-lg font-medium text-gray-800 dark:text-white/90">{resetCredential?.title}</h4>
        <p className="mb-4 text-sm text-gray-500 dark:text-gray-400">
          Share this temporary password with {resetCredential?.email} — it will not be shown again.
        </p>
        <div className="mb-5 rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 font-mono text-sm text-gray-800 dark:border-white/[0.05] dark:bg-white/[0.03] dark:text-white/90">
          {resetCredential?.password}
        </div>
        <div className="flex justify-end">
          <Button size="sm" onClick={() => setResetCredential(null)}>
            Done
          </Button>
        </div>
      </Modal>
    </div>
  );
}

function formatDate(value: string): string {
  return new Date(value).toLocaleDateString();
}

function Field({ label, value }: { label: string; value: React.ReactNode }) {
  return (
    <div>
      <div className="text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">{label}</div>
      <div className="mt-1 text-theme-sm font-medium text-gray-800 dark:text-obsidian-on-surface">{value}</div>
    </div>
  );
}
