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
import { useModal } from "@/hooks/useModal";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import IconActionButton from "@/components/common/IconActionButton";
import { PencilIcon, PlusIcon, ChevronDownIcon, ChevronUpIcon } from "@/icons";
import {
  Agent,
  AgentInput,
  ApiError,
  createAgent,
  listAgents,
  resetAgentPassword,
  setAgentStatus,
  updateAgent,
} from "@/lib/api";

const emptyForm: AgentInput = { name: "", email: "" };

export default function TeamManager() {
  const [agents, setAgents] = useState<Agent[]>([]);
  const [isLoading, setIsLoading] = useState(true);
  const [listError, setListError] = useState<string | null>(null);
  const [expandedId, setExpandedId] = useState<number | null>(null);

  const { isOpen, openModal, closeModal } = useModal();
  const [editingAgent, setEditingAgent] = useState<Agent | null>(null);
  const [form, setForm] = useState<AgentInput>(emptyForm);
  const [formError, setFormError] = useState<string | null>(null);
  const [isSaving, setIsSaving] = useState(false);
  const [pendingStatusId, setPendingStatusId] = useState<number | null>(null);

  // USER-1/ADR-065 #7 — the temporary password is only ever returned once,
  // in the create/reset response. Shown in its own confirmation modal so it
  // isn't lost the moment the action modal closes.
  const [credential, setCredential] = useState<{ title: string; email: string; password: string } | null>(null);

  async function refresh() {
    setIsLoading(true);
    setListError(null);
    try {
      setAgents(await listAgents());
    } catch (err) {
      setListError(err instanceof ApiError ? err.message : "Unable to load agents.");
    } finally {
      setIsLoading(false);
    }
  }

  useEffect(() => {
    refresh();
  }, []);

  function openCreateModal() {
    setEditingAgent(null);
    setForm(emptyForm);
    setFormError(null);
    openModal();
  }

  function openEditModal(agent: Agent) {
    setEditingAgent(agent);
    setForm({
      name: agent.name,
      email: agent.email,
    });
    setFormError(null);
    openModal();
  }

  async function handleSubmit() {
    setFormError(null);
    setIsSaving(true);
    try {
      if (editingAgent) {
        await updateAgent(editingAgent.id, form);
        closeModal();
      } else {
        const result = await createAgent(form);
        closeModal();
        setCredential({ title: "Agent Added", email: result.agent.email, password: result.temporary_password });
      }
      await refresh();
    } catch (err) {
      setFormError(err instanceof ApiError ? err.message : "Unable to save agent.");
    } finally {
      setIsSaving(false);
    }
  }

  // docs/adr.md ADR-065 #5 — leader resets an own-org agent's password; the
  // new temporary password is returned once and shown the same way as a
  // freshly-created account's.
  async function handleResetPassword(agent: Agent) {
    setPendingStatusId(agent.id);
    try {
      const { temporary_password } = await resetAgentPassword(agent.id);
      setCredential({ title: "Password Reset", email: agent.email, password: temporary_password });
    } catch {
      // best-effort — retry is one click away.
    } finally {
      setPendingStatusId(null);
    }
  }

  async function toggleStatus(agent: Agent) {
    setPendingStatusId(agent.id);
    try {
      const nextStatus = agent.status === "active" ? "inactive" : "active";
      const updated = await setAgentStatus(agent.id, nextStatus);
      setAgents((prev) => prev.map((a) => (a.id === updated.id ? updated : a)));
    } catch {
      // Surfaced via the list still showing the old status; a retry is one click away.
    } finally {
      setPendingStatusId(null);
    }
  }

  return (
    <div className="space-y-4">
      <div className="flex items-center justify-end">
        <Button size="sm" startIcon={<PlusIcon />} onClick={openCreateModal}>
          Add Agent
        </Button>
      </div>

      {listError && (
        <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
          {listError}
        </div>
      )}

      {/* ADR-067: lg:1024px split-point, not md:768px. */}
      <div className="hidden lg:block">
        <DataTableContainer>
          <Table>
            <TableHeader className="border-b border-gray-100 dark:border-obsidian-outline-variant">
              <TableRow>
                <TableCell isHeader className={`px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant ${STICKY_FIRST_COL_CLASS}`}>
                  Name
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Email
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Status
                </TableCell>
                <TableCell isHeader className={`whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant ${STICKY_LAST_COL_CLASS}`}>
                  Actions
                </TableCell>
              </TableRow>
            </TableHeader>
            <TableBody className="divide-y divide-gray-100 dark:divide-obsidian-outline-variant">
              {isLoading && <TableSkeletonRows columns={4} />}
              {!isLoading && agents.length === 0 && (
                <TableRow>
                  <TableCell className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                    No agents yet — add the first one to give them access.
                  </TableCell>
                </TableRow>
              )}
              {agents.map((agent) => (
                <React.Fragment key={agent.id}>
                  <TableRow>
                    <TableCell className={`px-5 py-4 text-start ${STICKY_FIRST_COL_CLASS}`}>
                      <span className="block font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">
                        {agent.name}
                      </span>
                    </TableCell>
                    <TableCell className="whitespace-nowrap px-5 py-4 text-gray-500 text-start text-theme-sm dark:text-obsidian-on-surface-variant">
                      {agent.email}
                    </TableCell>
                    <TableCell className="whitespace-nowrap px-5 py-4 text-start">
                      <Badge size="sm" color={agent.status === "active" ? "success" : "light"}>
                        {agent.status === "active" ? "Active" : "Inactive"}
                      </Badge>
                    </TableCell>
                    <TableCell className={`whitespace-nowrap px-5 py-4 text-start ${STICKY_LAST_COL_CLASS}`}>
                      <div className="flex items-center gap-3">
                        <button
                          onClick={() => setExpandedId(expandedId === agent.id ? null : agent.id)}
                          className="flex items-center gap-1 text-theme-xs font-medium text-gray-500 hover:text-brand-800 dark:hover:text-brand-500 dark:text-obsidian-on-surface-variant"
                        >
                          Details
                          {expandedId === agent.id ? (
                            <ChevronUpIcon className="size-4" />
                          ) : (
                            <ChevronDownIcon className="size-4" />
                          )}
                        </button>
                        <IconActionButton
                          onClick={() => openEditModal(agent)}
                          icon={<PencilIcon className="size-4" />}
                          label="Edit"
                        />
                        <button
                          onClick={() => toggleStatus(agent)}
                          disabled={pendingStatusId === agent.id}
                          className="text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline disabled:opacity-50"
                        >
                          {agent.status === "active" ? "Deactivate" : "Activate"}
                        </button>
                        <button
                          onClick={() => handleResetPassword(agent)}
                          disabled={pendingStatusId === agent.id}
                          title="Reset password"
                          className="text-theme-xs font-medium text-gray-500 hover:text-brand-800 dark:text-obsidian-on-surface-variant dark:hover:text-brand-500 disabled:opacity-50"
                        >
                          Reset password
                        </button>
                      </div>
                    </TableCell>
                  </TableRow>
                  {expandedId === agent.id && (
                    <TableRow>
                      <TableCell className="bg-gray-50 px-5 py-4 dark:bg-obsidian-surface-container-high" colSpan={4}>
                        <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
                          <SummaryStat label="Conversations" value={agent.conversations_count} />
                          <SummaryStat label="Role-plays completed" value={agent.ended_roleplay_sessions_count} />
                          <SummaryStat
                            label="Avg. role-play score"
                            value={
                              agent.roleplay_avg_score !== null
                                ? Math.round(Number(agent.roleplay_avg_score)).toString()
                                : "—"
                            }
                          />
                          <SummaryStat label="Questions submitted" value={agent.unanswered_questions_submitted_count} />
                        </div>
                      </TableCell>
                    </TableRow>
                  )}
                </React.Fragment>
              ))}
            </TableBody>
          </Table>
        </DataTableContainer>
      </div>

      {/* Card view below lg:1024px (ADR-067), default pattern, see MASTER.md §11. */}
      <div className="space-y-3 lg:hidden">
        {isLoading &&
          Array.from({ length: 3 }).map((_, i) => (
            <div key={i} className="h-20 animate-pulse rounded-lg border border-gray-200 bg-white dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container" />
          ))}
        {!isLoading && agents.length === 0 && (
          <p className="rounded-lg border border-gray-200 bg-white px-4 py-6 text-center text-theme-sm text-gray-500 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-on-surface-variant">
            No agents yet — add the first one to give them access.
          </p>
        )}
        {agents.map((agent) => (
          <div
            key={agent.id}
            className="rounded-lg border border-gray-200 bg-white p-4 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container"
          >
            <div className="flex items-start justify-between gap-3">
              <div className="min-w-0">
                <p className="truncate font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">{agent.name}</p>
                <p className="truncate text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">{agent.email}</p>
              </div>
              <Badge size="sm" color={agent.status === "active" ? "success" : "light"}>
                {agent.status === "active" ? "Active" : "Inactive"}
              </Badge>
            </div>
            <div className="mt-3 flex items-center gap-4 border-t border-gray-100 pt-3 dark:border-obsidian-outline-variant">
              <button
                onClick={() => setExpandedId(expandedId === agent.id ? null : agent.id)}
                className="flex items-center gap-1 text-theme-xs font-medium text-gray-500 hover:text-brand-800 dark:hover:text-brand-500 dark:text-obsidian-on-surface-variant"
              >
                Details
                {expandedId === agent.id ? <ChevronUpIcon className="size-4" /> : <ChevronDownIcon className="size-4" />}
              </button>
              <IconActionButton
                onClick={() => openEditModal(agent)}
                icon={<PencilIcon className="size-4" />}
                label="Edit"
                showLabel
              />
              <button
                onClick={() => toggleStatus(agent)}
                disabled={pendingStatusId === agent.id}
                className="text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline disabled:opacity-50"
              >
                {agent.status === "active" ? "Deactivate" : "Activate"}
              </button>
              <button
                onClick={() => handleResetPassword(agent)}
                disabled={pendingStatusId === agent.id}
                className="text-theme-xs font-medium text-gray-500 hover:text-brand-800 dark:text-obsidian-on-surface-variant dark:hover:text-brand-500 disabled:opacity-50"
              >
                Reset password
              </button>
            </div>
            {expandedId === agent.id && (
              <div className="mt-3 grid grid-cols-2 gap-3 border-t border-gray-100 pt-3 dark:border-obsidian-outline-variant">
                <SummaryStat label="Conversations" value={agent.conversations_count} />
                <SummaryStat label="Role-plays completed" value={agent.ended_roleplay_sessions_count} />
                <SummaryStat
                  label="Avg. role-play score"
                  value={agent.roleplay_avg_score !== null ? Math.round(Number(agent.roleplay_avg_score)).toString() : "—"}
                />
                <SummaryStat label="Questions submitted" value={agent.unanswered_questions_submitted_count} />
              </div>
            )}
          </div>
        ))}
      </div>

      <Modal isOpen={isOpen} onClose={closeModal} size="md" className="p-6">
        <h4 className="mb-5 text-lg font-medium text-gray-800 dark:text-white/90">
          {editingAgent ? "Edit Agent" : "Add Agent"}
        </h4>
        <div className="space-y-5">
          {formError && (
            <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
              {formError}
            </div>
          )}
          <div>
            <Label htmlFor="agent-name">
              Name <span className="text-error-500">*</span>
            </Label>
            <Input
              id="agent-name"
              value={form.name}
              onChange={(e) => setForm({ ...form, name: e.target.value })}
            />
          </div>
          <div>
            <Label htmlFor="agent-email">
              Email <span className="text-error-500">*</span>
            </Label>
            <Input
              id="agent-email"
              type="email"
              value={form.email}
              onChange={(e) => setForm({ ...form, email: e.target.value })}
            />
          </div>
          <div className="flex items-center justify-end gap-3">
            <Button size="sm" variant="outline" onClick={closeModal}>
              Cancel
            </Button>
            <Button
              size="sm"
              onClick={handleSubmit}
              disabled={isSaving || !form.name.trim() || !form.email.trim()}
            >
              {isSaving ? "Saving..." : "Save"}
            </Button>
          </div>
        </div>
      </Modal>

      <Modal
        isOpen={credential !== null}
        onClose={() => setCredential(null)}
        size="md"
        className="p-6"
      >
        <h4 className="mb-3 text-lg font-medium text-gray-800 dark:text-white/90">{credential?.title}</h4>
        <p className="mb-4 text-sm text-gray-500 dark:text-gray-400">
          Share this temporary password with {credential?.email} — it will not be shown again.
        </p>
        <div className="mb-5 rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 font-mono text-sm text-gray-800 dark:border-white/[0.05] dark:bg-white/[0.03] dark:text-white/90">
          {credential?.password}
        </div>
        <div className="flex justify-end">
          <Button size="sm" onClick={() => setCredential(null)}>
            Done
          </Button>
        </div>
      </Modal>
    </div>
  );
}

function SummaryStat({ label, value }: { label: string; value: number | string }) {
  return (
    <div>
      <div className="text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">{label}</div>
      <div className="text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">{value}</div>
    </div>
  );
}
