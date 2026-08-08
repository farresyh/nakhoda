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
import { PencilIcon, PlusIcon } from "@/icons";
import {
  ApiError,
  RoleplayTrainingType,
  RoleplayTrainingTypeInput,
  createRoleplayTrainingType,
  listRoleplayTrainingTypes,
  setRoleplayTrainingTypeStatus,
  updateRoleplayTrainingType,
} from "@/lib/api";

const emptyForm: RoleplayTrainingTypeInput = { name: "" };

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
    setForm({ name: trainingType.name });
    setFormError(null);
    openModal();
  }

  async function handleSubmit() {
    setFormError(null);
    setIsSaving(true);
    try {
      const payload = { name: form.name };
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
