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
import { Modal } from "@/components/ui/modal";
import { useModal } from "@/hooks/useModal";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import TextArea from "@/components/form/input/TextArea";
import { ArrowDownIcon, ArrowUpIcon, EyeIcon, PencilIcon, PlusIcon } from "@/icons";
import {
  ApiError,
  KnowledgeCategory,
  KnowledgeCategoryInput,
  createKnowledgeCategory,
  listKnowledgeCategories,
  reorderKnowledgeCategories,
  setKnowledgeCategoryStatus,
  updateKnowledgeCategory,
} from "@/lib/api";
import { useAuth } from "@/context/AuthContext";

const emptyForm: KnowledgeCategoryInput = { name: "", description: "" };

export default function KnowledgeCategoriesManager() {
  const { user } = useAuth();
  const [categories, setCategories] = useState<KnowledgeCategory[]>([]);
  const [isLoading, setIsLoading] = useState(true);
  const [listError, setListError] = useState<string | null>(null);

  const { isOpen, openModal, closeModal } = useModal();
  const [editingCategory, setEditingCategory] = useState<KnowledgeCategory | null>(null);
  const [isViewOnly, setIsViewOnly] = useState(false);
  const [form, setForm] = useState<KnowledgeCategoryInput>(emptyForm);
  const [formError, setFormError] = useState<string | null>(null);
  const [isSaving, setIsSaving] = useState(false);
  const [pendingId, setPendingId] = useState<number | null>(null);

  async function refresh() {
    setIsLoading(true);
    setListError(null);
    try {
      setCategories(await listKnowledgeCategories());
    } catch (err) {
      setListError(err instanceof ApiError ? err.message : "Unable to load categories.");
    } finally {
      setIsLoading(false);
    }
  }

  useEffect(() => {
    refresh();
  }, []);

  function openCreateModal() {
    setEditingCategory(null);
    setIsViewOnly(false);
    setForm(emptyForm);
    setFormError(null);
    openModal();
  }

  function openEditModal(category: KnowledgeCategory, viewOnly = false) {
    setEditingCategory(category);
    setIsViewOnly(viewOnly);
    setForm({ name: category.name, description: category.description ?? "" });
    setFormError(null);
    openModal();
  }

  async function handleSubmit() {
    setFormError(null);
    setIsSaving(true);
    try {
      if (editingCategory) {
        await updateKnowledgeCategory(editingCategory.id, form);
      } else {
        await createKnowledgeCategory(form);
      }
      closeModal();
      await refresh();
    } catch (err) {
      setFormError(err instanceof ApiError ? err.message : "Unable to save category.");
    } finally {
      setIsSaving(false);
    }
  }

  async function toggleStatus(category: KnowledgeCategory) {
    setPendingId(category.id);
    try {
      const nextStatus = category.status === "active" ? "inactive" : "active";
      const updated = await setKnowledgeCategoryStatus(category.id, nextStatus);
      setCategories((prev) => prev.map((c) => (c.id === updated.id ? updated : c)));
    } catch {
      // List keeps its previous status on failure; retry is one click away.
    } finally {
      setPendingId(null);
    }
  }

  async function move(index: number, direction: -1 | 1) {
    const targetIndex = index + direction;
    if (targetIndex < 0 || targetIndex >= categories.length) return;

    const reordered = [...categories];
    [reordered[index], reordered[targetIndex]] = [reordered[targetIndex], reordered[index]];
    setCategories(reordered);
    setPendingId(categories[index].id);
    try {
      const updated = await reorderKnowledgeCategories(reordered.map((c) => c.id));
      setCategories(updated);
    } catch {
      await refresh();
    } finally {
      setPendingId(null);
    }
  }

  return (
    <div className="space-y-4">
      <div className="flex items-center justify-end">
        <Button size="sm" startIcon={<PlusIcon />} onClick={openCreateModal}>
          Add Category
        </Button>
      </div>

      {listError && (
        <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
          {listError}
        </div>
      )}

      <div className="hidden md:block">
        <DataTableContainer>
          <Table>
            <TableHeader className="border-b border-gray-100 dark:border-obsidian-outline-variant">
              <TableRow>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Order
                </TableCell>
                <TableCell isHeader className="px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Name
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Status
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Actions
                </TableCell>
              </TableRow>
            </TableHeader>
            <TableBody className="divide-y divide-gray-100 dark:divide-obsidian-outline-variant">
              {isLoading && <TableSkeletonRows columns={4} />}
              {!isLoading && categories.length === 0 && (
                <TableRow>
                  <TableCell className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                    No categories yet — add the first one to start organizing knowledge.
                  </TableCell>
                </TableRow>
              )}
              {categories.map((category, index) => {
                const isShared = category.organization_id !== user?.organization_id;
                return (
                <TableRow key={category.id}>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start">
                    {!isShared && (
                      <div className="flex items-center gap-1">
                        <button
                          onClick={() => move(index, -1)}
                          disabled={index === 0 || pendingId === category.id}
                          className="text-gray-400 hover:text-brand-800 dark:hover:text-brand-500 disabled:opacity-30"
                          title="Move up"
                        >
                          <ArrowUpIcon />
                        </button>
                        <button
                          onClick={() => move(index, 1)}
                          disabled={index === categories.length - 1 || pendingId === category.id}
                          className="text-gray-400 hover:text-brand-800 dark:hover:text-brand-500 disabled:opacity-30"
                          title="Move down"
                        >
                          <ArrowDownIcon />
                        </button>
                      </div>
                    )}
                  </TableCell>
                  <TableCell className="px-5 py-4 text-start">
                    <span className="block font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">
                      {category.name}
                    </span>
                    {category.description && (
                      <span className="block max-w-md truncate text-gray-700 text-theme-xs dark:text-obsidian-on-surface-variant">
                        {category.description}
                      </span>
                    )}
                    {isShared && (
                      <Badge size="sm" color="info">
                        {`Shared — ${category.organization?.display_name ?? "another org"}'s library`}
                      </Badge>
                    )}
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start">
                    <Badge size="sm" color={category.status === "active" ? "success" : "light"}>
                      {category.status === "active" ? "Active" : "Inactive"}
                    </Badge>
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start">
                    {isShared ? (
                      <button
                        onClick={() => openEditModal(category, true)}
                        className="inline-flex items-center gap-1 text-gray-500 hover:text-brand-800 dark:hover:text-brand-500 text-theme-xs dark:text-obsidian-on-surface-variant"
                        title="View (read-only — owned by another organization in your sharing group)"
                      >
                        <EyeIcon className="size-4" /> View
                      </button>
                    ) : (
                      <div className="flex items-center gap-3">
                        <button
                          onClick={() => openEditModal(category)}
                          className="text-gray-500 hover:text-brand-800 dark:hover:text-brand-500 dark:text-obsidian-on-surface-variant"
                          title="Edit"
                        >
                          <PencilIcon />
                        </button>
                        <button
                          onClick={() => toggleStatus(category)}
                          disabled={pendingId === category.id}
                          className="text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline disabled:opacity-50"
                        >
                          {category.status === "active" ? "Deactivate" : "Activate"}
                        </button>
                      </div>
                    )}
                  </TableCell>
                </TableRow>
                );
              })}
            </TableBody>
          </Table>
        </DataTableContainer>
      </div>

      {/* Mobile: stacked cards (default pattern, see MASTER.md §11). */}
      <div className="space-y-3 md:hidden">
        {isLoading &&
          Array.from({ length: 3 }).map((_, i) => (
            <div key={i} className="h-24 animate-pulse rounded-lg border border-gray-200 bg-white dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container" />
          ))}
        {!isLoading && categories.length === 0 && (
          <p className="rounded-lg border border-gray-200 bg-white px-4 py-6 text-center text-theme-sm text-gray-500 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-on-surface-variant">
            No categories yet — add the first one to start organizing knowledge.
          </p>
        )}
        {categories.map((category, index) => {
          const isShared = category.organization_id !== user?.organization_id;
          return (
            <div
              key={category.id}
              className="rounded-lg border border-gray-200 bg-white p-4 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container"
            >
              <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                  <p className="truncate font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">{category.name}</p>
                  {category.description && (
                    <p className="mt-0.5 truncate text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">{category.description}</p>
                  )}
                </div>
                <Badge size="sm" color={category.status === "active" ? "success" : "light"}>
                  {category.status === "active" ? "Active" : "Inactive"}
                </Badge>
              </div>
              {isShared && (
                <div className="mt-2">
                  <Badge size="sm" color="info">
                    {`Shared — ${category.organization?.display_name ?? "another org"}'s library`}
                  </Badge>
                </div>
              )}
              <div className="mt-3 flex items-center justify-between gap-4 border-t border-gray-100 pt-3 dark:border-obsidian-outline-variant">
                {isShared ? (
                  <button
                    onClick={() => openEditModal(category, true)}
                    className="inline-flex items-center gap-1 text-gray-500 hover:text-brand-800 dark:hover:text-brand-500 text-theme-xs dark:text-obsidian-on-surface-variant"
                    title="View (read-only — owned by another organization in your sharing group)"
                  >
                    <EyeIcon className="size-4" /> View
                  </button>
                ) : (
                  <>
                    <div className="flex items-center gap-3">
                      <button
                        onClick={() => move(index, -1)}
                        disabled={index === 0 || pendingId === category.id}
                        className="text-gray-400 hover:text-brand-800 dark:hover:text-brand-500 disabled:opacity-30"
                        title="Move up"
                      >
                        <ArrowUpIcon />
                      </button>
                      <button
                        onClick={() => move(index, 1)}
                        disabled={index === categories.length - 1 || pendingId === category.id}
                        className="text-gray-400 hover:text-brand-800 dark:hover:text-brand-500 disabled:opacity-30"
                        title="Move down"
                      >
                        <ArrowDownIcon />
                      </button>
                    </div>
                    <div className="flex items-center gap-4">
                      <button
                        onClick={() => openEditModal(category)}
                        className="inline-flex items-center gap-1 text-gray-500 hover:text-brand-800 dark:hover:text-brand-500 text-theme-xs dark:text-obsidian-on-surface-variant"
                      >
                        <PencilIcon className="size-4" /> Edit
                      </button>
                      <button
                        onClick={() => toggleStatus(category)}
                        disabled={pendingId === category.id}
                        className="text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline disabled:opacity-50"
                      >
                        {category.status === "active" ? "Deactivate" : "Activate"}
                      </button>
                    </div>
                  </>
                )}
              </div>
            </div>
          );
        })}
      </div>

      <Modal isOpen={isOpen} onClose={closeModal} size="md" className="p-6">
        <h4 className="mb-5 text-lg font-medium text-gray-800 dark:text-white/90">
          {isViewOnly ? "View Category" : editingCategory ? "Edit Category" : "Add Category"}
        </h4>
        {isViewOnly && editingCategory && (
          <div className="mb-4">
            <Badge size="sm" color="info">
              {`Shared — ${editingCategory.organization?.display_name ?? "another org"}'s library`}
            </Badge>
          </div>
        )}
        <div className="space-y-5">
          {formError && (
            <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
              {formError}
            </div>
          )}
          <div>
            <Label htmlFor="category-name">
              Name <span className="text-error-500">*</span>
            </Label>
            <Input
              id="category-name"
              value={form.name}
              disabled={isViewOnly}
              onChange={(e) => setForm({ ...form, name: e.target.value })}
            />
          </div>
          <div>
            <Label htmlFor="category-description">Description</Label>
            <TextArea
              value={form.description ?? ""}
              disabled={isViewOnly}
              onChange={(value) => setForm({ ...form, description: value })}
            />
          </div>
          <div className="flex items-center justify-end gap-3">
            <Button size="sm" variant="outline" onClick={closeModal}>
              {isViewOnly ? "Close" : "Cancel"}
            </Button>
            {!isViewOnly && (
              <Button size="sm" onClick={handleSubmit} disabled={isSaving || !form.name.trim()}>
                {isSaving ? "Saving..." : "Save"}
              </Button>
            )}
          </div>
        </div>
      </Modal>
    </div>
  );
}
