"use client";

import React, { useState } from "react";
import Link from "next/link";
import {
  Table,
  TableBody,
  TableCell,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import TableSkeletonRows from "@/components/ui/table/TableSkeletonRows";
import DataTableContainer, { STICKY_FIRST_COL_CLASS, STICKY_LAST_COL_CLASS } from "@/components/common/DataTableContainer";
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
      });
      return result.data;
    },
    [search, status, language, sourceType],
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
          <Table>
            <TableHeader className="border-b border-gray-100 dark:border-obsidian-outline-variant">
              <TableRow>
                <TableCell isHeader className={`px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant ${STICKY_FIRST_COL_CLASS}`}>
                  Title
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Category
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Product
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Status
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Updated
                </TableCell>
                <TableCell isHeader className={`whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant ${STICKY_LAST_COL_CLASS}`}>
                  Actions
                </TableCell>
              </TableRow>
            </TableHeader>
            <TableBody className={`divide-y divide-gray-100 dark:divide-obsidian-outline-variant ${isRefetching ? "opacity-60" : ""}`}>
              {isLoading && <TableSkeletonRows columns={6} />}
              {!isLoading && items.length === 0 && (
                <TableRow>
                  <TableCell className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                    No knowledge items yet — add the first one.
                  </TableCell>
                </TableRow>
              )}
              {items.map((item) => {
                const isShared = item.organization_id !== user?.organization_id;
                return (
                <TableRow key={item.id}>
                  <TableCell className={`px-5 py-4 text-start ${STICKY_FIRST_COL_CLASS}`}>
                    <span className="block max-w-xs truncate font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface" title={item.title}>
                      {item.title}
                    </span>
                    {isShared && (
                      <Badge size="sm" color="info">
                        {`Shared — ${item.organization?.display_name ?? "another org"}'s library`}
                      </Badge>
                    )}
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-gray-700 text-start text-theme-sm dark:text-obsidian-on-surface-variant">
                    {item.category?.name ?? "—"}
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-gray-700 text-start text-theme-sm dark:text-obsidian-on-surface-variant">
                    {item.product?.name ?? "General"}
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start">
                    <Badge size="sm" color={STATUS_BADGE[item.status]}>
                      {item.status.charAt(0).toUpperCase() + item.status.slice(1)}
                    </Badge>
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-gray-700 text-start text-theme-sm dark:text-obsidian-on-surface-variant">
                    {new Date(item.updated_at).toLocaleDateString()}
                  </TableCell>
                  <TableCell className={`whitespace-nowrap px-5 py-4 text-start ${STICKY_LAST_COL_CLASS}`}>
                    {isShared ? (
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
                    )}
                  </TableCell>
                </TableRow>
                );
              })}
            </TableBody>
          </Table>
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
            No knowledge items yet — add the first one.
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
