"use client";

import React, { useState } from "react";
import Link from "next/link";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import DataTableContainer, { STICKY_FIRST_COL_CLASS, STICKY_LAST_COL_CLASS } from "@/components/common/DataTableContainer";
import { Column, DataTable } from "@/components/ui/data-table/DataTable";
import IconActionButton from "@/components/common/IconActionButton";
import ConfirmDialog from "@/components/common/ConfirmDialog";
import Badge from "@/components/ui/badge/Badge";
import Button from "@/components/ui/button/Button";
import Input from "@/components/form/input/InputField";
import Select from "@/components/form/Select";
import { EyeIcon, PencilIcon, PlusIcon, TrashBinIcon } from "@/icons";
import {
  ApiError,
  KnowledgeItem,
  KnowledgeItemStatus,
  deleteKnowledgeItem,
  listKnowledgeItems,
} from "@/lib/api";
import { useAuth } from "@/context/AuthContext";
import useStaleWhileRefetch from "@/hooks/useStaleWhileRefetch";

function errorMessage(err: unknown, fallback: string): string {
  return err instanceof ApiError ? err.message : fallback;
}

const STATUS_OPTIONS = [
  { value: "draft", label: "Draft" },
  { value: "published", label: "Published" },
  { value: "archived", label: "Archived" },
];

// Same value set as KnowledgeItemForm.tsx's LANGUAGE_OPTIONS (not shared —
// this one's a filter dropdown, that one's a form field; small enough to
// duplicate rather than force a shared import for two 2-line arrays).
const LANGUAGE_OPTIONS = [
  { value: "ms", label: "Bahasa Melayu" },
  { value: "en", label: "English" },
];

// PRD KNOW-2 "source type" = knowledge_versions.creation_method (ADR-015).
const SOURCE_TYPE_OPTIONS = [
  { value: "manual", label: "Manual" },
  { value: "document_upload", label: "Document Upload" },
  { value: "ai_knowledge_builder", label: "AI Knowledge Builder" },
  { value: "unanswered_question_resolution", label: "Unanswered Question" },
];

const STATUS_BADGE: Record<KnowledgeItemStatus, "light" | "success" | "warning"> = {
  draft: "light",
  published: "success",
  archived: "warning",
};

export default function KnowledgeItemsListManager() {
  const { user } = useAuth();
  const router = useRouter();
  const pathname = usePathname();
  const searchParams = useSearchParams();
  const sourceDocumentIdParam = searchParams.get("source_document_id");
  const sourceDocumentId = sourceDocumentIdParam ? parseInt(sourceDocumentIdParam, 10) : undefined;

  const [search, setSearch] = useState("");
  const [status, setStatus] = useState<string>("");
  const [language, setLanguage] = useState<string>("");
  const [sourceType, setSourceType] = useState<string>("");
  const [pendingDeleteId, setPendingDeleteId] = useState<number | null>(null);
  const [deleteError, setDeleteError] = useState<string | null>(null);
  const [confirmDeleteItem, setConfirmDeleteItem] = useState<KnowledgeItem | null>(null);

  const {
    data: items,
    isLoading,
    isRefetching,
    error: listError,
    refetch,
  } = useStaleWhileRefetch<KnowledgeItem[]>(
    async () => {
      const result = await listKnowledgeItems({
        search: search || undefined,
        status: (status as KnowledgeItemStatus) || undefined,
        language: language || undefined,
        source_type: sourceType || undefined,
        source_document_id: sourceDocumentId,
      });
      return result.data;
    },
    [search, status, language, sourceType, sourceDocumentId],
    [],
    (err) => errorMessage(err, "Unable to load knowledge items.")
  );

  async function handleDelete() {
    if (!confirmDeleteItem) return;
    const item = confirmDeleteItem;
    setPendingDeleteId(item.id);
    setDeleteError(null);
    try {
      await deleteKnowledgeItem(item.id);
      refetch();
    } catch (err) {
      setDeleteError(errorMessage(err, "Unable to delete this item."));
    } finally {
      setPendingDeleteId(null);
      setConfirmDeleteItem(null);
    }
  }

  return (
    <div className="space-y-4">
      {sourceDocumentId && (
        <div className="flex items-center justify-between gap-3 rounded-lg border border-brand-500/20 bg-brand-50/60 px-4 py-2.5 text-theme-sm text-brand-800 dark:border-brand-500/30 dark:bg-brand-500/10 dark:text-brand-300">
          <div className="flex items-center gap-2">
            <span className="font-medium">Filtered by Source Document #{sourceDocumentId}</span>
            <span className="text-theme-xs opacity-80">(Drafts generated from this document)</span>
          </div>
          <button
            type="button"
            onClick={() => {
              const params = new URLSearchParams(searchParams.toString());
              params.delete("source_document_id");
              const qs = params.toString();
              router.push(`${pathname}${qs ? `?${qs}` : ""}`);
            }}
            className="text-theme-xs font-semibold text-brand-700 underline hover:text-brand-900 dark:text-brand-400 dark:hover:text-brand-200"
          >
            Clear filter
          </button>
        </div>
      )}

      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex flex-1 flex-wrap items-center gap-3">
          <div className="w-full max-w-xs">
            <Input
              placeholder="Search by title..."
              value={search}
              onChange={(e) => setSearch(e.target.value)}
            />
          </div>
          <div className="w-full max-w-44">
            <Select
              options={STATUS_OPTIONS}
              placeholder="All statuses"
              defaultValue=""
              onChange={setStatus}
            />
          </div>
          <div className="w-full max-w-44">
            <Select
              options={LANGUAGE_OPTIONS}
              placeholder="All languages"
              defaultValue=""
              onChange={setLanguage}
            />
          </div>
          <div className="w-full max-w-56">
            <Select
              options={SOURCE_TYPE_OPTIONS}
              placeholder="All source types"
              defaultValue=""
              onChange={setSourceType}
            />
          </div>
        </div>
        <Link href="/leader/knowledge-items/new">
          <Button size="sm" startIcon={<PlusIcon />}>
            Add Knowledge Item
          </Button>
        </Link>
      </div>

      {(listError || deleteError) && (
        <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
          {listError || deleteError}
        </div>
      )}

      {/* Desktop/large-tablet table, ADR-067: lg:1024px split-point, not md:768px — iPad portrait (744-834px) gets the card view below instead. */}
      <div className="hidden lg:block">
        <DataTableContainer>
          {isLoading ? (
            <div className="divide-y divide-gray-100 dark:divide-obsidian-outline-variant">
              {Array.from({ length: 4 }).map((_, i) => (
                <div key={i} className="flex gap-5 px-5 py-4">
                  {Array.from({ length: 6 }).map((__, j) => (
                    <div
                      key={j}
                      className="h-4 animate-pulse flex-1 rounded bg-gray-200 dark:bg-white/[0.06]"
                      style={{ flexBasis: j === 0 ? "40%" : "10%" }}
                    />
                  ))}
                </div>
              ))}
            </div>
          ) : (
            <DataTable
              value={items}
              className={isRefetching ? "opacity-60" : ""}
              paginator
              rows={10}
              rowsPerPageOptions={[10, 25, 50]}
              emptyMessage={
                <div className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                  {sourceDocumentId ? "No knowledge items found for this source document." : "No knowledge items yet — add the first one."}
                </div>
              }
            >
              <Column
                field="title"
                header="Title"
                sortable
                headerClassName={STICKY_FIRST_COL_CLASS}
                bodyClassName={STICKY_FIRST_COL_CLASS}
                body={(item: KnowledgeItem) => {
                  const isShared = item.organization_id !== user?.organization_id;
                  return (
                    <div>
                      <span className="block max-w-xs truncate font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface" title={item.title}>
                        {item.title}
                      </span>
                      {isShared && (
                        <Badge size="sm" color="info">
                          {`Shared — ${item.organization?.display_name ?? "another org"}'s library`}
                        </Badge>
                      )}
                    </div>
                  );
                }}
              />
              <Column
                field="category.name"
                header="Category"
                sortable
                body={(item: KnowledgeItem) => (
                  <span className="whitespace-nowrap text-gray-700 text-theme-sm dark:text-obsidian-on-surface-variant">
                    {item.category?.name ?? "—"}
                  </span>
                )}
              />
              <Column
                field="product.name"
                header="Product"
                sortable
                body={(item: KnowledgeItem) => (
                  <span className="whitespace-nowrap text-gray-700 text-theme-sm dark:text-obsidian-on-surface-variant">
                    {item.product?.name ?? "General"}
                  </span>
                )}
              />
              <Column
                field="status"
                header="Status"
                sortable
                body={(item: KnowledgeItem) => (
                  <Badge size="sm" color={STATUS_BADGE[item.status]}>
                    {item.status.charAt(0).toUpperCase() + item.status.slice(1)}
                  </Badge>
                )}
              />
              <Column
                field="updated_at"
                header="Updated"
                sortable
                body={(item: KnowledgeItem) => (
                  <span className="whitespace-nowrap text-gray-700 text-theme-sm dark:text-obsidian-on-surface-variant">
                    {new Date(item.updated_at).toLocaleDateString()}
                  </span>
                )}
              />
              <Column
                header="Actions"
                headerClassName={STICKY_LAST_COL_CLASS}
                bodyClassName={STICKY_LAST_COL_CLASS}
                body={(item: KnowledgeItem) => {
                  const isShared = item.organization_id !== user?.organization_id;
                  return isShared ? (
                    <IconActionButton
                      href={`/leader/knowledge-items/${item.id}/edit`}
                      icon={<EyeIcon className="size-4" />}
                      label="View (read-only — owned by another organization in your sharing group)"
                      showLabel
                    />
                  ) : (
                    <div className="flex items-center gap-1">
                      <IconActionButton
                        href={`/leader/knowledge-items/${item.id}/edit`}
                        icon={<PencilIcon className="size-4" />}
                        label="Edit"
                      />
                      {item.current_version_id === null && (
                        <IconActionButton
                          onClick={() => setConfirmDeleteItem(item)}
                          disabled={pendingDeleteId === item.id}
                          icon={<TrashBinIcon className="size-4" />}
                          label="Delete (only available for items never published)"
                          tone="danger"
                        />
                      )}
                    </div>
                  );
                }}
              />
            </DataTable>
          )}
        </DataTableContainer>
      </div>

      {/* Card view below lg:1024px (ADR-067) — covers phone AND iPad portrait/landscape up to the Pro 12.9"/13" boundary, same pattern as ProductsManager (MASTER.md §11). */}
      <div className={`space-y-3 lg:hidden ${isRefetching ? "opacity-60" : ""}`}>
        {isLoading &&
          Array.from({ length: 3 }).map((_, i) => (
            <div key={i} className="h-24 animate-pulse rounded-lg border border-gray-200 bg-white dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container" />
          ))}
        {!isLoading && items.length === 0 && (
          <p className="rounded-lg border border-gray-200 bg-white px-4 py-6 text-center text-theme-sm text-gray-500 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-on-surface-variant">
            {sourceDocumentId ? "No knowledge items found for this source document." : "No knowledge items yet — add the first one."}
          </p>
        )}
        {items.map((item) => {
          const isShared = item.organization_id !== user?.organization_id;
          return (
            <div
              key={item.id}
              className="rounded-lg border border-gray-200 bg-white p-4 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container"
            >
              <div className="flex items-start justify-between gap-3">
                <p className="min-w-0 truncate font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">{item.title}</p>
                <Badge size="sm" color={STATUS_BADGE[item.status]}>
                  {item.status.charAt(0).toUpperCase() + item.status.slice(1)}
                </Badge>
              </div>
              <p className="mt-1 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                {item.category?.name ?? "—"} · {item.product?.name ?? "General"} · Updated {new Date(item.updated_at).toLocaleDateString()}
              </p>
              {isShared && (
                <div className="mt-2">
                  <Badge size="sm" color="info">
                    {`Shared — ${item.organization?.display_name ?? "another org"}'s library`}
                  </Badge>
                </div>
              )}
              <div className="mt-3 flex items-center gap-2 border-t border-gray-100 pt-1 dark:border-obsidian-outline-variant">
                {isShared ? (
                  <IconActionButton
                    href={`/leader/knowledge-items/${item.id}/edit`}
                    icon={<EyeIcon className="size-4" />}
                    label="View (read-only — owned by another organization in your sharing group)"
                    showLabel
                  />
                ) : (
                  <>
                    <IconActionButton
                      href={`/leader/knowledge-items/${item.id}/edit`}
                      icon={<PencilIcon className="size-4" />}
                      label="Edit"
                      showLabel
                    />
                    {item.current_version_id === null && (
                      <IconActionButton
                        onClick={() => setConfirmDeleteItem(item)}
                        disabled={pendingDeleteId === item.id}
                        icon={<TrashBinIcon className="size-4" />}
                        label="Delete"
                        showLabel
                        tone="danger"
                      />
                    )}
                  </>
                )}
              </div>
            </div>
          );
        })}
      </div>

      <ConfirmDialog
        isOpen={confirmDeleteItem !== null}
        title="Delete knowledge item"
        message={`Delete "${confirmDeleteItem?.title}"? This cannot be undone.`}
        confirmLabel="Delete"
        isConfirming={pendingDeleteId === confirmDeleteItem?.id}
        onConfirm={handleDelete}
        onCancel={() => setConfirmDeleteItem(null)}
      />
    </div>
  );
}
