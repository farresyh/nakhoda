"use client";

import React, { useState } from "react";
import DataTableContainer, { STICKY_FIRST_COL_CLASS, STICKY_LAST_COL_CLASS } from "@/components/common/DataTableContainer";
import { Column, DataTable } from "@/components/ui/data-table/DataTable";
import Badge from "@/components/ui/badge/Badge";
import Button from "@/components/ui/button/Button";
import { Modal } from "@/components/ui/modal";
import { useModal } from "@/hooks/useModal";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import Select from "@/components/form/Select";
import Radio from "@/components/form/input/Radio";
import IconActionButton from "@/components/common/IconActionButton";
import ConfirmDialog from "@/components/common/ConfirmDialog";
import ClientImportModal from "./ClientImportModal";
import { EyeIcon, PencilIcon, PlusIcon, TrashBinIcon } from "@/icons";
import {
  ApiError,
  ClientRecord,
  ClientRecordInput,
  ClientRecordPaymentMethod,
  ClientRecordPaymentStatus,
  ClientRecordPolicyStatus,
  createClientRecord,
  deleteClientRecord,
  updateClientRecord,
} from "@/lib/api";
import { useAuth } from "@/context/AuthContext";
import { CLIENT_DIRECTORY_SORT_FIELDS } from "@/lib/api/clients";
import { ClientDirectoryMobileSort, ClientDirectoryPager } from "./ClientDirectoryControls";
import { malaysiaDateInput } from "./clientDate";
import { useClientDirectory } from "./useClientDirectory";

// docs/adr.md ADR-077 #7 — badges follow the user's spec: Inforce=green
// (success), Lapsed=red (error), Pending=yellow (warning); payment mirrors.
const POLICY_BADGE: Record<ClientRecordPolicyStatus, "success" | "error" | "warning"> = {
  inforce: "success",
  lapsed: "error",
  pending: "warning",
};

const PAYMENT_BADGE: Record<ClientRecordPaymentStatus, "success" | "warning"> = {
  done: "success",
  pending: "warning",
};

const POLICY_FILTER_OPTIONS = [
  { value: "inforce", label: "Inforce" },
  { value: "lapsed", label: "Lapsed" },
  { value: "pending", label: "Pending" },
];

const PAYMENT_FILTER_OPTIONS = [
  { value: "done", label: "Done" },
  { value: "pending", label: "Pending" },
];

const PAYMENT_METHOD_OPTIONS: { value: ClientRecordPaymentMethod; label: string }[] = [
  { value: "biro_angkasa", label: "Biro Angkasa" },
  { value: "card", label: "Card" },
  { value: "bank", label: "Bank" },
];

const PAYMENT_COLLECTED_OPTIONS = [
  { value: "1", label: "1 Month" },
  { value: "2", label: "2 Months" },
  { value: "3", label: "3 Months" },
];

// String-based form state so every native <input> maps 1:1; typed values are
// converted in formToPayload() on submit (monthly as RM text -> monthly_sen,
// wasiat/retired as yes/no -> boolean/null).
type ClientForm = {
  client_name: string;
  date: string;
  ic_number: string;
  certificate_number: string;
  phone_number: string;
  payment_status: "" | ClientRecordPaymentStatus;
  monthly: string;
  payment_collected: "" | "1" | "2" | "3";
  payment_method: "" | ClientRecordPaymentMethod;
  due_date: string;
  issue_date: string;
  policy_status: "" | ClientRecordPolicyStatus;
  wasiat: "" | "yes" | "no";
  birthday: string;
  area: string;
  school_name: string;
  retired: "" | "yes" | "no";
};

const emptyForm: ClientForm = {
  client_name: "",
  date: "",
  ic_number: "",
  certificate_number: "",
  phone_number: "",
  payment_status: "",
  monthly: "",
  payment_collected: "",
  payment_method: "",
  due_date: "",
  issue_date: "",
  policy_status: "",
  wasiat: "",
  birthday: "",
  area: "",
  school_name: "",
  retired: "",
};

function recordToForm(record: ClientRecord): ClientForm {
  return {
    client_name: record.client_name,
    date: record.date,
    ic_number: record.ic_number ?? "",
    certificate_number: record.certificate_number ?? "",
    phone_number: record.phone_number ?? "",
    payment_status: record.payment_status ?? "",
    monthly: record.monthly_sen != null ? (record.monthly_sen / 100).toFixed(2) : "",
    payment_collected: record.payment_collected != null ? (String(record.payment_collected) as ClientForm["payment_collected"]) : "",
    payment_method: record.payment_method ?? "",
    due_date: record.due_date ?? "",
    issue_date: record.issue_date ?? "",
    policy_status: record.policy_status ?? "",
    wasiat: record.wasiat == null ? "" : record.wasiat ? "yes" : "no",
    birthday: record.birthday ?? "",
    area: record.area ?? "",
    school_name: record.school_name ?? "",
    retired: record.retired == null ? "" : record.retired ? "yes" : "no",
  };
}

function formToPayload(form: ClientForm): ClientRecordInput {
  const monthly = parseFloat(form.monthly);
  return {
    client_name: form.client_name.trim(),
    date: form.date,
    ic_number: form.ic_number.trim() || null,
    certificate_number: form.certificate_number.trim() || null,
    phone_number: form.phone_number.trim() || null,
    payment_status: form.payment_status || null,
    monthly_sen: form.monthly.trim() && !Number.isNaN(monthly) ? Math.round(monthly * 100) : null,
    payment_collected: form.payment_collected ? (Number(form.payment_collected) as 1 | 2 | 3) : null,
    payment_method: form.payment_method || null,
    due_date: form.due_date || null,
    issue_date: form.issue_date || null,
    policy_status: form.policy_status || null,
    wasiat: form.wasiat === "yes" ? true : form.wasiat === "no" ? false : null,
    birthday: form.birthday || null,
    area: form.area.trim() || null,
    school_name: form.school_name.trim() || null,
    retired: form.retired === "yes" ? true : form.retired === "no" ? false : null,
  };
}

function formatMonthly(sen: number | null): string {
  if (sen == null) return "—";
  return `RM ${(sen / 100).toLocaleString("ms-MY", { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

export default function ClientTrackerManager() {
  const { user } = useAuth();
  const isLeader = user?.role === "leader";

  const { query, result, pending, hasSettled, error: listError, changeCriteria, changePage, refresh } = useClientDirectory();
  const { search, policy: policyFilter, payment: paymentFilter } = query;
  const records = result?.client_records ?? [];
  const isLoading = pending && !result;
  const isRefetching = pending && !!result;

  const { isOpen, openModal, closeModal } = useModal();
  const [editing, setEditing] = useState<ClientRecord | null>(null);
  const [isViewOnly, setIsViewOnly] = useState(false);
  const [form, setForm] = useState<ClientForm>(emptyForm);
  const [formError, setFormError] = useState<string | null>(null);
  const [actionError, setActionError] = useState<string | null>(null);
  const [isSaving, setIsSaving] = useState(false);
  const [pendingDelete, setPendingDelete] = useState<ClientRecord | null>(null);
  const [isDeleting, setIsDeleting] = useState(false);
  const [showImport, setShowImport] = useState(false);

  // docs/adr.md ADR-077 #2 — a row is editable only by its owner (agent's own
  // record, or a leader's own record). A leader viewing an agent's record
  // gets the read-only modal; the backend 403s regardless, this just never
  // offers the action (same mirror-the-server discipline as
  // RoleplayScenariosManager::canEdit()).
  function isOwner(record: ClientRecord): boolean {
    return !!user && record.created_by === user.id;
  }

  function openCreateModal() {
    setEditing(null);
    setIsViewOnly(false);
    // Read the calendar when Add opens, not when the browser imports this module.
    setForm({ ...emptyForm, date: malaysiaDateInput() });
    setFormError(null);
    setActionError(null);
    openModal();
  }

  function openEditModal(record: ClientRecord) {
    setEditing(record);
    setIsViewOnly(false);
    setForm(recordToForm(record));
    setFormError(null);
    setActionError(null);
    openModal();
  }

  function openViewModal(record: ClientRecord) {
    setEditing(record);
    setIsViewOnly(true);
    setForm(recordToForm(record));
    setFormError(null);
    setActionError(null);
    openModal();
  }

  async function handleSubmit() {
    setFormError(null);
    setIsSaving(true);
    try {
      const payload = formToPayload(form);
      if (editing) {
        await updateClientRecord(editing.id, payload);
      } else {
        await createClientRecord(payload);
      }
      closeModal();
      refresh();
    } catch (err) {
      setFormError(err instanceof ApiError ? err.message : "Unable to save client record.");
    } finally {
      setIsSaving(false);
    }
  }

  async function handleDelete() {
    if (!pendingDelete) return;
    setIsDeleting(true);
    try {
      await deleteClientRecord(pendingDelete.id);
      setPendingDelete(null);
      setActionError(null);
      refresh();
    } catch (err) {
      setActionError(err instanceof ApiError ? err.message : "Unable to delete client record.");
      setPendingDelete(null);
    } finally {
      setIsDeleting(false);
    }
  }

  const emptyMessage = (
    <div className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
      {search || policyFilter || paymentFilter
        ? "No client records match your search and filters."
        : "No client records yet — add your first client to start tracking."}
    </div>
  );

  return (
    <div className="space-y-4">
      {/* Toolbar: search + status filters + Add (desktop/tablet). */}
      <div className="flex flex-wrap items-center gap-3">
        <div className="w-full max-w-xs">
          <label htmlFor="client-record-search" className="sr-only">Search client records</label>
          <Input
            id="client-record-search"
            placeholder="Search name, IC, phone, certificate..."
            maxLength={120}
            value={search}
            onChange={(e) => changeCriteria({ search: e.target.value })}
          />
        </div>
        <select
          value={policyFilter}
          onChange={(e) => changeCriteria({ policy: e.target.value as ClientRecordPolicyStatus | "" })}
          aria-label="Filter by policy status"
          className="h-11 rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-700 focus:border-brand-300 focus:outline-hidden focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90"
        >
          <option value="">All Policy Status</option>
          {POLICY_FILTER_OPTIONS.map((o) => (
            <option key={o.value} value={o.value}>
              {o.label}
            </option>
          ))}
        </select>
        <select
          value={paymentFilter}
          onChange={(e) => changeCriteria({ payment: e.target.value as ClientRecordPaymentStatus | "" })}
          aria-label="Filter by payment status"
          className="h-11 rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-700 focus:border-brand-300 focus:outline-hidden focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90"
        >
          <option value="">All Payment Status</option>
          {PAYMENT_FILTER_OPTIONS.map((o) => (
            <option key={o.value} value={o.value}>
              {o.label}
            </option>
          ))}
        </select>
        <ClientDirectoryMobileSort query={query} showOwner={isLeader}
          onSort={(sort, direction) => changeCriteria({ sort, direction })} />
        {(search || policyFilter || paymentFilter) && (
          <Button size="sm" variant="outline" onClick={() => changeCriteria({ search: "", policy: "", payment: "" })}>
            Clear filters
          </Button>
        )}
        <div className="ml-auto flex items-center gap-3">
          <Button size="sm" variant="outline" onClick={() => setShowImport(true)}>
            Import
          </Button>
          <Button size="sm" startIcon={<PlusIcon />} onClick={openCreateModal}>
            Add Client
          </Button>
        </div>
      </div>

      {(listError || actionError) && (
        <div role="alert" className="flex flex-wrap items-center gap-2 rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
          {listError ?? actionError}
          {listError && <Button size="sm" variant="outline" onClick={refresh}>Retry</Button>}
        </div>
      )}

      {/* Desktop/tablet: table. ADR-067: lg:1024px split-point, not md:768px. */}
      <div className="hidden lg:block">
        <DataTableContainer>
          {isLoading && !hasSettled ? (
            <div className="divide-y divide-gray-100 dark:divide-obsidian-outline-variant">
              {Array.from({ length: 4 }).map((_, i) => (
                <div key={i} className="flex gap-5 px-5 py-4">
                  {Array.from({ length: 8 }).map((__, j) => (
                    <div
                      key={j}
                      className="h-4 animate-pulse flex-1 rounded bg-gray-200 dark:bg-white/[0.06]"
                      style={{ flexBasis: j === 0 ? "8%" : j === 2 ? "30%" : "12%" }}
                    />
                  ))}
                </div>
              ))}
            </div>
          ) : !listError && (
            <DataTable
              value={records}
              className={isRefetching ? "opacity-60" : ""}
              lazy
              sortField={query.sort === "owner" ? "creator.name" : query.sort}
              sortOrder={query.direction === "asc" ? 1 : -1}
              onSort={(event) => {
                const field = event.sortField === "creator.name" ? "owner" : event.sortField;
                const sort = CLIENT_DIRECTORY_SORT_FIELDS.find((key) => field === key);
                if (sort) changeCriteria({ sort, direction: event.sortOrder === 1 ? "asc" : "desc" });
              }}
              emptyMessage={isLoading ? <p className="px-5 py-6 text-sm">Updating client records…</p> : emptyMessage}
            >
              <Column
                field="id"
                header="No"
                sortable
                headerClassName={STICKY_FIRST_COL_CLASS}
                bodyClassName={STICKY_FIRST_COL_CLASS}
                body={(record: ClientRecord) => (
                  <span className="text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">{record.id}</span>
                )}
              />
              <Column
                field="date"
                header="Date"
                sortable
                body={(record: ClientRecord) => (
                  <span className="whitespace-nowrap text-gray-700 text-theme-sm dark:text-obsidian-on-surface-variant">{record.date}</span>
                )}
              />
              <Column
                field="client_name"
                header="Client Name"
                sortable
                body={(record: ClientRecord) => (
                  <span className="font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">{record.client_name}</span>
                )}
              />
              <Column
                field="ic_number"
                header="IC Number"
                body={(record: ClientRecord) => (
                  <span className="whitespace-nowrap text-gray-700 text-theme-sm dark:text-obsidian-on-surface-variant">
                    {record.ic_number ?? "—"}
                  </span>
                )}
              />
              <Column
                field="phone_number"
                header="Phone Number"
                body={(record: ClientRecord) => (
                  <span className="whitespace-nowrap text-gray-700 text-theme-sm dark:text-obsidian-on-surface-variant">
                    {record.phone_number ?? "—"}
                  </span>
                )}
              />
              <Column
                field="monthly_sen"
                header="Monthly"
                sortable
                body={(record: ClientRecord) => (
                  <span className="whitespace-nowrap text-gray-700 text-theme-sm dark:text-obsidian-on-surface-variant">
                    {formatMonthly(record.monthly_sen)}
                  </span>
                )}
              />
              <Column
                field="payment_status"
                header="Payment Status"
                sortable
                body={(record: ClientRecord) =>
                  record.payment_status ? (
                    <Badge size="sm" color={PAYMENT_BADGE[record.payment_status]}>
                      {record.payment_status === "done" ? "Done" : "Pending"}
                    </Badge>
                  ) : (
                    <span className="text-gray-400 text-theme-sm dark:text-obsidian-on-surface-variant">—</span>
                  )
                }
              />
              <Column
                field="policy_status"
                header="Policy Status"
                sortable
                body={(record: ClientRecord) =>
                  record.policy_status ? (
                    <Badge size="sm" color={POLICY_BADGE[record.policy_status]}>
                      {record.policy_status.charAt(0).toUpperCase() + record.policy_status.slice(1)}
                    </Badge>
                  ) : (
                    <span className="text-gray-400 text-theme-sm dark:text-obsidian-on-surface-variant">—</span>
                  )
                }
              />
              {isLeader && (
                <Column
                  field="creator.name"
                  header="Owner"
                  sortable
                  body={(record: ClientRecord) => (
                    <span className="whitespace-nowrap text-gray-700 text-theme-sm dark:text-obsidian-on-surface-variant">
                      {record.creator?.name ?? "—"}
                    </span>
                  )}
                />
              )}
              <Column
                header="Actions"
                headerClassName={STICKY_LAST_COL_CLASS}
                bodyClassName={STICKY_LAST_COL_CLASS}
                body={(record: ClientRecord) => (
                  <div className="flex items-center gap-3">
                    {isOwner(record) ? (
                      <>
                        <IconActionButton
                          onClick={() => openEditModal(record)}
                          icon={<PencilIcon className="size-4" />}
                          label={`Edit ${record.client_name}`}
                        />
                        <IconActionButton
                          onClick={() => setPendingDelete(record)}
                          icon={<TrashBinIcon className="size-4" />}
                          label={`Delete ${record.client_name}`}
                          tone="danger"
                        />
                      </>
                    ) : (
                      <IconActionButton
                        onClick={() => openViewModal(record)}
                        icon={<EyeIcon className="size-4" />}
                        label={`View ${record.client_name} (read-only — owned by ${record.creator?.name ?? "another user"})`}
                      />
                    )}
                  </div>
                )}
              />
            </DataTable>
          )}
        </DataTableContainer>
      </div>

      {/* Card view below lg:1024px (ADR-067), default pattern, see MASTER.md §11. */}
      <div className={`space-y-3 lg:hidden ${isRefetching ? "opacity-60" : ""}`}>
        {isLoading &&
          Array.from({ length: 3 }).map((_, i) => (
            <div key={i} className="h-24 animate-pulse rounded-lg border border-gray-200 dark:border-obsidian-outline-variant" />
          ))}
        {!isLoading && !listError && records.length === 0 && (
          <p className="rounded-lg border border-gray-200 bg-white px-4 py-6 text-center text-theme-sm text-gray-500 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-on-surface-variant">
            {search || policyFilter || paymentFilter
              ? "No client records match your search and filters."
              : "No client records yet — add your first client to start tracking."}
          </p>
        )}
        {records.map((record) => (
          <div
            key={record.id}
            className="rounded-lg border border-gray-200 bg-white p-4 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container"
          >
            <div className="flex items-start justify-between gap-3">
              <div className="min-w-0">
                <p className="truncate font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">{record.client_name}</p>
                <p className="mt-0.5 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                  #{record.id} · {record.date}
                  {record.ic_number && ` · ${record.ic_number}`}
                </p>
              </div>
              {record.policy_status && (
                <Badge size="sm" color={POLICY_BADGE[record.policy_status]}>
                  {record.policy_status.charAt(0).toUpperCase() + record.policy_status.slice(1)}
                </Badge>
              )}
            </div>
            <div className="mt-2 flex flex-wrap items-center gap-2">
              {record.payment_status && (
                <Badge size="sm" color={PAYMENT_BADGE[record.payment_status]}>
                  {record.payment_status === "done" ? "Done" : "Pending"}
                </Badge>
              )}
              {record.monthly_sen != null && (
                <span className="text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                  {formatMonthly(record.monthly_sen)}/month
                </span>
              )}
              {isLeader && (
                <span className="text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                  Owner: {record.creator?.name ?? "—"}
                </span>
              )}
            </div>
            <div className="mt-3 flex items-center gap-4 border-t border-gray-100 pt-3 dark:border-obsidian-outline-variant">
              {isOwner(record) ? (
                <>
                  <IconActionButton
                    onClick={() => openEditModal(record)}
                    icon={<PencilIcon className="size-4" />}
                    label={`Edit ${record.client_name}`}
                    showLabel
                  />
                  <IconActionButton
                    onClick={() => setPendingDelete(record)}
                    icon={<TrashBinIcon className="size-4" />}
                    label={`Delete ${record.client_name}`}
                    showLabel
                    tone="danger"
                  />
                </>
              ) : (
                <IconActionButton
                  onClick={() => openViewModal(record)}
                  icon={<EyeIcon className="size-4" />}
                  label={`View ${record.client_name} (read-only)`}
                  showLabel
                />
              )}
            </div>
          </div>
        ))}
      </div>

      {/* Add / Edit / View modal. */}
      <ClientDirectoryPager page={query.page} perPage={query.perPage} result={result?.directory}
        pending={pending} onPage={changePage} onPageSize={(perPage) => changeCriteria({ perPage })} />

      <Modal isOpen={isOpen} onClose={closeModal} size="lg" className="p-6">
        <h4 className="mb-5 text-lg font-medium text-gray-800 dark:text-white/90">
          {isViewOnly ? "View Client" : editing ? "Edit Client" : "Add Client"}
        </h4>
        <div className="space-y-5">
          {isViewOnly && editing && (
            <div className="rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-600 dark:border-white/[0.05] dark:bg-white/[0.03] dark:text-gray-400">
              Read-only — owned by {editing.creator?.name ?? "another user"}. You can view but not change it.
            </div>
          )}
          {formError && (
            <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
              {formError}
            </div>
          )}

          <div>
            <h5 className="mb-3 text-theme-sm font-semibold uppercase tracking-wide text-gray-500 dark:text-obsidian-on-surface-variant">
              Client Details
            </h5>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <Label htmlFor="client-name">
                  Client Name <span className="text-error-500">*</span>
                </Label>
                <Input
                  id="client-name"
                  value={form.client_name}
                  disabled={isViewOnly}
                  onChange={(e) => setForm({ ...form, client_name: e.target.value })}
                />
              </div>
              <div>
                <Label htmlFor="client-date">
                  Date <span className="text-error-500">*</span>
                </Label>
                <Input
                  id="client-date"
                  type="date"
                  value={form.date}
                  disabled={isViewOnly}
                  onChange={(e) => setForm({ ...form, date: e.target.value })}
                />
              </div>
              <div>
                <Label htmlFor="client-ic">IC Number</Label>
                <Input
                  id="client-ic"
                  value={form.ic_number}
                  disabled={isViewOnly}
                  onChange={(e) => setForm({ ...form, ic_number: e.target.value })}
                />
              </div>
              <div>
                <Label htmlFor="client-certificate">Certificate Number</Label>
                <Input
                  id="client-certificate"
                  value={form.certificate_number}
                  disabled={isViewOnly}
                  onChange={(e) => setForm({ ...form, certificate_number: e.target.value })}
                />
              </div>
              <div>
                <Label htmlFor="client-phone">Phone Number</Label>
                <Input
                  id="client-phone"
                  value={form.phone_number}
                  disabled={isViewOnly}
                  onChange={(e) => setForm({ ...form, phone_number: e.target.value })}
                />
              </div>
              <div>
                <Label htmlFor="client-birthday">Birthday</Label>
                <Input
                  id="client-birthday"
                  type="date"
                  value={form.birthday}
                  disabled={isViewOnly}
                  onChange={(e) => setForm({ ...form, birthday: e.target.value })}
                />
              </div>
              <div>
                <Label htmlFor="client-area">Area</Label>
                <Input
                  id="client-area"
                  value={form.area}
                  disabled={isViewOnly}
                  onChange={(e) => setForm({ ...form, area: e.target.value })}
                />
              </div>
              <div>
                <Label htmlFor="client-school">School Name</Label>
                <Input
                  id="client-school"
                  value={form.school_name}
                  disabled={isViewOnly}
                  onChange={(e) => setForm({ ...form, school_name: e.target.value })}
                />
              </div>
            </div>
          </div>

          <div className="border-t border-gray-100 pt-5 dark:border-obsidian-outline-variant">
            <h5 className="mb-3 text-theme-sm font-semibold uppercase tracking-wide text-gray-500 dark:text-obsidian-on-surface-variant">
              Policy & Payment
            </h5>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <Label htmlFor="client-policy-status">Policy Status</Label>
                <Select
                  key={`policy-${editing?.id ?? "new"}`}
                  options={[{ value: "", label: "—" }, ...POLICY_FILTER_OPTIONS]}
                  placeholder="Select policy status (optional)"
                  defaultValue={form.policy_status}
                  disabled={isViewOnly}
                  onChange={(value) => setForm({ ...form, policy_status: (value || "") as ClientForm["policy_status"] })}
                />
              </div>
              <div>
                <Label htmlFor="client-payment-status">Status Payment</Label>
                <Select
                  key={`payment-status-${editing?.id ?? "new"}`}
                  options={[{ value: "", label: "—" }, ...PAYMENT_FILTER_OPTIONS]}
                  placeholder="Select payment status (optional)"
                  defaultValue={form.payment_status}
                  disabled={isViewOnly}
                  onChange={(value) => setForm({ ...form, payment_status: (value || "") as ClientForm["payment_status"] })}
                />
              </div>
              <div>
                <Label htmlFor="client-monthly">Monthly (RM)</Label>
                <Input
                  id="client-monthly"
                  type="number"
                  step={0.01}
                  min="0"
                  placeholder="0.00"
                  value={form.monthly}
                  disabled={isViewOnly}
                  onChange={(e) => setForm({ ...form, monthly: e.target.value })}
                />
              </div>
              <div>
                <Label htmlFor="client-payment-collected">Payment Collected</Label>
                <Select
                  key={`collected-${editing?.id ?? "new"}`}
                  options={[{ value: "", label: "—" }, ...PAYMENT_COLLECTED_OPTIONS]}
                  placeholder="Select months (optional)"
                  defaultValue={form.payment_collected}
                  disabled={isViewOnly}
                  onChange={(value) => setForm({ ...form, payment_collected: (value || "") as ClientForm["payment_collected"] })}
                />
              </div>
              <div>
                <Label htmlFor="client-payment-method">Payment Method</Label>
                <Select
                  key={`method-${editing?.id ?? "new"}`}
                  options={[{ value: "", label: "—" }, ...PAYMENT_METHOD_OPTIONS]}
                  placeholder="Select method (optional)"
                  defaultValue={form.payment_method}
                  disabled={isViewOnly}
                  onChange={(value) => setForm({ ...form, payment_method: (value || "") as ClientForm["payment_method"] })}
                />
              </div>
              <div>
                <Label htmlFor="client-due-date">Due Date</Label>
                <Input
                  id="client-due-date"
                  type="date"
                  value={form.due_date}
                  disabled={isViewOnly}
                  onChange={(e) => setForm({ ...form, due_date: e.target.value })}
                />
              </div>
              <div>
                <Label htmlFor="client-issue-date">Issue Date</Label>
                <Input
                  id="client-issue-date"
                  type="date"
                  value={form.issue_date}
                  disabled={isViewOnly}
                  onChange={(e) => setForm({ ...form, issue_date: e.target.value })}
                />
              </div>
            </div>
          </div>

          <div className="border-t border-gray-100 pt-5 dark:border-obsidian-outline-variant">
            <h5 className="mb-3 text-theme-sm font-semibold uppercase tracking-wide text-gray-500 dark:text-obsidian-on-surface-variant">
              Other
            </h5>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <Label htmlFor="client-wasiat">Wasiat</Label>
                <div className="flex items-center gap-6 pt-1">
                  <Radio
                    id="client-wasiat-yes"
                    name="client-wasiat"
                    value="yes"
                    checked={form.wasiat === "yes"}
                    label="Yes"
                    disabled={isViewOnly}
                    onChange={() => setForm({ ...form, wasiat: "yes" })}
                  />
                  <Radio
                    id="client-wasiat-no"
                    name="client-wasiat"
                    value="no"
                    checked={form.wasiat === "no"}
                    label="No"
                    disabled={isViewOnly}
                    onChange={() => setForm({ ...form, wasiat: "no" })}
                  />
                </div>
              </div>
              <div>
                <Label htmlFor="client-retired">Retired</Label>
                <div className="flex items-center gap-6 pt-1">
                  <Radio
                    id="client-retired-yes"
                    name="client-retired"
                    value="yes"
                    checked={form.retired === "yes"}
                    label="Yes"
                    disabled={isViewOnly}
                    onChange={() => setForm({ ...form, retired: "yes" })}
                  />
                  <Radio
                    id="client-retired-no"
                    name="client-retired"
                    value="no"
                    checked={form.retired === "no"}
                    label="No"
                    disabled={isViewOnly}
                    onChange={() => setForm({ ...form, retired: "no" })}
                  />
                </div>
              </div>
            </div>
          </div>

          <div className="flex items-center justify-end gap-3">
            <Button size="sm" variant="outline" onClick={closeModal}>
              {isViewOnly ? "Close" : "Cancel"}
            </Button>
            {!isViewOnly && (
              <Button size="sm" onClick={handleSubmit} disabled={isSaving || !form.client_name.trim() || !form.date}>
                {isSaving ? "Saving..." : "Save"}
              </Button>
            )}
          </div>
        </div>
      </Modal>

      {/* Delete confirmation. */}
      <ConfirmDialog
        isOpen={pendingDelete !== null}
        title="Delete client record?"
        message={`This will permanently delete ${pendingDelete?.client_name ?? "this client"}'s record. This action cannot be undone.`}
        confirmLabel="Delete"
        isConfirming={isDeleting}
        onConfirm={handleDelete}
        onCancel={() => setPendingDelete(null)}
      />

      {/* Bulk CSV import (docs/adr.md ADR-083). */}
      <ClientImportModal
        isOpen={showImport}
        onClose={() => setShowImport(false)}
        onImported={refresh}
      />
    </div>
  );
}
