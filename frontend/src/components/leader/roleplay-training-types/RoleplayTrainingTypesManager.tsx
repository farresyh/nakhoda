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
import Badge from "@/components/ui/badge/Badge";
import Button from "@/components/ui/button/Button";
import { Modal } from "@/components/ui/modal";
import { useModal } from "@/hooks/useModal";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import TextArea from "@/components/form/input/TextArea";
import { CopyIcon, PencilIcon, PlusIcon } from "@/icons";
import {
  ApiError,
  RoleplayTrainingType,
  RoleplayTrainingTypeInput,
  createRoleplayTrainingType,
  listRoleplayTrainingTypes,
  setRoleplayTrainingTypeStatus,
  updateRoleplayTrainingType,
} from "@/lib/api";

const emptyForm: RoleplayTrainingTypeInput = { name: "", evaluation_method: "" };

// ADR-034 #6 — authoring aid, not a coded feature. Founder feedback
// 2026-08-08: describing the two-step process in prose still put the work
// of writing a good prompt on the leader — this is a ready-to-paste prompt
// instead, so the leader only has to fill in the bracketed situation and
// paste ChatGPT's reply straight back into the field below. Deliberately
// excludes role-play/scoring/round-count/language instructions (ADR-034
// #1) — Nakhoda's own system already governs all of those.
const EVALUATION_METHOD_PROMPT_TEMPLATE = `Describe a real situation a sales agent commonly faces — e.g. how they usually try to close a specific plan with a customer, or a specific concern/objection a customer often raises about a product:

[Describe your situation here]

Based on the situation above, write out the sales methodology/framework the agent should follow step by step — the sequence of questions to ask, what to explore before recommending anything, how to handle objections or silence. Do NOT include instructions about role-playing, scoring format, number of rounds, or what language to respond in — I only need the methodology itself, nothing about how it will be tested.`;

export default function RoleplayTrainingTypesManager() {
  const [trainingTypes, setTrainingTypes] = useState<RoleplayTrainingType[]>([]);
  const [isLoading, setIsLoading] = useState(true);
  const [listError, setListError] = useState<string | null>(null);

  const { isOpen, openModal, closeModal } = useModal();
  const [editing, setEditing] = useState<RoleplayTrainingType | null>(null);
  const [form, setForm] = useState<RoleplayTrainingTypeInput>(emptyForm);
  const [formError, setFormError] = useState<string | null>(null);
  const [isSaving, setIsSaving] = useState(false);
  const [pendingStatusId, setPendingStatusId] = useState<number | null>(null);
  const [promptCopied, setPromptCopied] = useState(false);

  function copyPromptTemplate() {
    navigator.clipboard.writeText(EVALUATION_METHOD_PROMPT_TEMPLATE).then(() => {
      setPromptCopied(true);
      setTimeout(() => setPromptCopied(false), 2000);
    });
  }

  async function refresh() {
    setIsLoading(true);
    setListError(null);
    try {
      setTrainingTypes(await listRoleplayTrainingTypes());
    } catch (err) {
      setListError(err instanceof ApiError ? err.message : "Unable to load training types.");
    } finally {
      setIsLoading(false);
    }
  }

  useEffect(() => {
    refresh();
  }, []);

  function openCreateModal() {
    setEditing(null);
    setForm(emptyForm);
    setFormError(null);
    openModal();
  }

  function openEditModal(trainingType: RoleplayTrainingType) {
    setEditing(trainingType);
    setForm({ name: trainingType.name, evaluation_method: trainingType.evaluation_method ?? "" });
    setFormError(null);
    openModal();
  }

  async function handleSubmit() {
    setFormError(null);
    setIsSaving(true);
    try {
      const payload = { ...form, evaluation_method: form.evaluation_method?.trim() || null };
      if (editing) {
        await updateRoleplayTrainingType(editing.id, payload);
      } else {
        await createRoleplayTrainingType(payload);
      }
      closeModal();
      await refresh();
    } catch (err) {
      setFormError(err instanceof ApiError ? err.message : "Unable to save training type.");
    } finally {
      setIsSaving(false);
    }
  }

  async function toggleStatus(trainingType: RoleplayTrainingType) {
    setPendingStatusId(trainingType.id);
    try {
      const nextStatus = trainingType.status === "active" ? "inactive" : "active";
      const updated = await setRoleplayTrainingTypeStatus(trainingType.id, nextStatus);
      setTrainingTypes((prev) => prev.map((t) => (t.id === updated.id ? updated : t)));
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
          Add Training Type
        </Button>
      </div>

      {listError && (
        <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
          {listError}
        </div>
      )}

      <div className="overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-white/[0.05] dark:bg-white/[0.03]">
        <div className="max-w-full overflow-x-auto">
          <Table>
            <TableHeader className="border-b border-gray-100 dark:border-white/[0.05]">
              <TableRow>
                <TableCell isHeader className="px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Name
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Status
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Actions
                </TableCell>
              </TableRow>
            </TableHeader>
            <TableBody className="divide-y divide-gray-100 dark:divide-white/[0.05]">
              {isLoading && <TableSkeletonRows columns={3} />}
              {!isLoading && trainingTypes.length === 0 && (
                <TableRow>
                  <TableCell className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-gray-400">
                    No training types yet.
                  </TableCell>
                </TableRow>
              )}
              {trainingTypes.map((trainingType) => (
                <TableRow key={trainingType.id}>
                  <TableCell className="px-5 py-4 text-start">
                    <span className="block font-medium text-gray-800 text-theme-sm dark:text-white/90">
                      {trainingType.name}
                    </span>
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start">
                    <Badge size="sm" color={trainingType.status === "active" ? "success" : "light"}>
                      {trainingType.status === "active" ? "Active" : "Inactive"}
                    </Badge>
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start">
                    <div className="flex items-center gap-3">
                      <button
                        onClick={() => openEditModal(trainingType)}
                        className="text-gray-500 hover:text-brand-500 dark:text-gray-400"
                        title="Edit"
                        aria-label={`Edit ${trainingType.name}`}
                      >
                        <PencilIcon />
                      </button>
                      <button
                        onClick={() => toggleStatus(trainingType)}
                        disabled={pendingStatusId === trainingType.id}
                        className="text-theme-xs font-medium text-brand-500 hover:underline disabled:opacity-50"
                      >
                        {trainingType.status === "active" ? "Deactivate" : "Activate"}
                      </button>
                    </div>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>
      </div>

      <Modal isOpen={isOpen} onClose={closeModal} className="max-w-[480px] p-6">
        <h4 className="mb-5 text-lg font-medium text-gray-800 dark:text-white/90">
          {editing ? "Edit Training Type" : "Add Training Type"}
        </h4>
        <div className="space-y-5">
          {formError && (
            <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
              {formError}
            </div>
          )}
          <div>
            <Label htmlFor="training-type-name">
              Name <span className="text-error-500">*</span>
            </Label>
            <Input
              id="training-type-name"
              value={form.name}
              onChange={(e) => setForm({ ...form, name: e.target.value })}
            />
          </div>
          <div>
            <Label htmlFor="training-type-evaluation-method">Evaluation Method</Label>
            <TextArea
              rows={5}
              placeholder="e.g. I first ask permission to understand the customer's household, income pattern and responsibilities..."
              value={form.evaluation_method ?? ""}
              onChange={(value) => setForm({ ...form, evaluation_method: value })}
            />
            <p className="mt-1.5 text-theme-xs text-gray-500 dark:text-gray-400">
              Optional. The exact sales methodology/framework agents should be graded against for this training type. Leave blank for generic coaching.
            </p>
            <div className="mt-3 rounded-lg border border-gray-200 bg-gray-50 p-3 dark:border-white/[0.05] dark:bg-white/[0.03]">
              <div className="mb-1.5 flex items-center justify-between">
                <span className="text-theme-xs font-medium text-gray-600 dark:text-gray-300">
                  No methodology written down yet? Copy this prompt into ChatGPT (or any AI), fill in the situation, paste the reply above.
                </span>
                <button
                  type="button"
                  onClick={copyPromptTemplate}
                  className="inline-flex shrink-0 items-center gap-1 text-theme-xs font-medium text-brand-500 hover:underline"
                >
                  <CopyIcon className="h-3.5 w-3.5" />
                  {promptCopied ? "Copied!" : "Copy prompt"}
                </button>
              </div>
              <pre className="max-h-32 overflow-y-auto rounded-md bg-white p-2.5 text-theme-xs whitespace-pre-wrap text-gray-500 dark:bg-gray-900 dark:text-gray-400">
                {EVALUATION_METHOD_PROMPT_TEMPLATE}
              </pre>
            </div>
          </div>
          <div className="flex items-center justify-end gap-3">
            <Button size="sm" variant="outline" onClick={closeModal}>
              Cancel
            </Button>
            <Button size="sm" onClick={handleSubmit} disabled={isSaving || !form.name.trim()}>
              {isSaving ? "Saving..." : "Save"}
            </Button>
          </div>
        </div>
      </Modal>
    </div>
  );
}
