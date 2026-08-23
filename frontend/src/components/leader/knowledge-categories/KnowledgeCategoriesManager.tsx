"use client";

import React, { useEffect, useState } from "react";
import DataTableContainer, { STICKY_FIRST_COL_CLASS, STICKY_LAST_COL_CLASS } from "@/components/common/DataTableContainer";
import { Column, DataTable } from "@/components/ui/data-table/DataTable";
import Badge from "@/components/ui/badge/Badge";
import Button from "@/components/ui/button/Button";
import { Modal } from "@/components/ui/modal";
import { useModal } from "@/hooks/useModal";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import TextArea from "@/components/form/input/TextArea";
import IconActionButton from "@/components/common/IconActionButton";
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

// Derived row shape (see the `rows` map below): the Order column needs the
// full-array position for its move buttons, which pagination's rowIndex can't
// provide.
type CategoryRow = KnowledgeCategory & { _index: number; _isFirst: boolean; _isLast: boolean };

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

  // The Order column's move buttons operate on the FULL-array position, so the
  // array index (plus first/last flags) is merged into the row data — under
  // pagination the DataTable body's rowIndex is page-local and would reorder the
  // wrong rows. Derived rows also keep the body fresh (progress.md #48).
  const rows = categories.map((category, index) => ({
    ...category,
    _index: index,
    _isFirst: index === 0,
    _isLast: index === categories.length - 1,
  }));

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

      {/* ADR-067: lg:1024px split-point, not md:768px. */}
      <div className="hidden lg:block">
        <DataTableContainer>
          {isLoading ? (
            <div className="divide-y divide-gray-100 dark:divide-obsidian-outline-variant">
              {Array.from({ length: 4 }).map((_, i) => (
                <div key={i} className="flex gap-5 px-5 py-4">
                  {Array.from({ length: 4 }).map((__, j) => (
                    <div
                      key={j}
                      className="h-4 animate-pulse flex-1 rounded bg-gray-200 dark:bg-white/[0.06]"
                      style={{ flexBasis: j === 0 ? "40%" : "15%" }}
                    />
                  ))}
                </div>
              ))}
            </div>
          ) : (
            // No `sortable` columns here on purpose: the Order column's move
            // buttons reorder the full array by position, and client-side sort
            // would silently desync that position from what the row shows.
            <DataTable
              value={rows}
              paginator
              rows={10}
              rowsPerPageOptions={[10, 25, 50]}
              emptyMessage={
                <div className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                  No categories yet — add the first one to start organizing knowledge.
                </div>
              }
            >
              <Column
                header="Order"
                headerClassName={STICKY_FIRST_COL_CLASS}
                bodyClassName={STICKY_FIRST_COL_CLASS}
                body={(category: CategoryRow) => {
                  const isShared = category.organization_id !== user?.organization_id;
                  return isShared ? null : (
                    <div className="flex items-center gap-1">
                      <IconActionButton
                        onClick={() => move(category._index, -1)}
                        disabled={category._isFirst || pendingId === category.id}
                        icon={<ArrowUpIcon />}
                        label="Move up"
                      />
                      <IconActionButton
                        onClick={() => move(category._index, 1)}
                        disabled={category._isLast || pendingId === category.id}
                        icon={<ArrowDownIcon />}
                        label="Move down"
                      />
                    </div>
                  );
                }}
              />
              <Column
                field="name"
                header="Name"
                body={(category: CategoryRow) => {
                  const isShared = category.organization_id !== user?.organization_id;
                  return (
                    <div>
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
                    </div>
                  );
                }}
              />
              <Column
                field="status"
                header="Status"
                body={(category: CategoryRow) => (
                  <Badge size="sm" color={category.status === "active" ? "success" : "light"}>
                    {category.status === "active" ? "Active" : "Inactive"}
                  </Badge>
                )}
              />
              <Column
                header="Actions"
                headerClassName={STICKY_LAST_COL_CLASS}
                bodyClassName={STICKY_LAST_COL_CLASS}
                body={(category: CategoryRow) => {
                  const isShared = category.organization_id !== user?.organization_id;
                  return isShared ? (
                    <IconActionButton
                      onClick={() => openEditModal(category, true)}
                      icon={<EyeIcon className="size-4" />}
                      label="View (read-only — owned by another organization in your sharing group)"
                      showLabel
                    />
                  ) : (
                    <div className="flex items-center gap-3">
                      <IconActionButton
                        onClick={() => openEditModal(category)}
                        icon={<PencilIcon className="size-4" />}
                        label="Edit"
                      />
                      <button
                        onClick={() => toggleStatus(category)}
                        disabled={pendingId === category.id}
                        className="text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline disabled:opacity-50"
                      >
                        {category.status === "active" ? "Deactivate" : "Activate"}
                      </button>
                    </div>
                  );
                }}
              />
            </DataTable>
          )}
        </DataTableContainer>
      </div>

      {/* Card view below lg:1024px (ADR-067), default pattern, see MASTER.md §11. */}
      <div className="space-y-3 lg:hidden">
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
                  <IconActionButton
                    onClick={() => openEditModal(category, true)}
                    icon={<EyeIcon className="size-4" />}
                    label="View (read-only — owned by another organization in your sharing group)"
                    showLabel
                  />
                ) : (
                  <>
                    <div className="flex items-center gap-1">
                      <IconActionButton
                        onClick={() => move(index, -1)}
                        disabled={index === 0 || pendingId === category.id}
                        icon={<ArrowUpIcon />}
                        label="Move up"
                      />
                      <IconActionButton
                        onClick={() => move(index, 1)}
                        disabled={index === categories.length - 1 || pendingId === category.id}
                        icon={<ArrowDownIcon />}
                        label="Move down"
                      />
                    </div>
                    <div className="flex items-center gap-4">
                      <IconActionButton
                        onClick={() => openEditModal(category)}
                        icon={<PencilIcon className="size-4" />}
                        label="Edit"
                        showLabel
                      />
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
