"use client";

import React, { useEffect, useState } from "react";
import Link from "next/link";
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

const STATUS_OPTIONS = [
  { value: "draft", label: "Draft" },
  { value: "published", label: "Published" },
  { value: "archived", label: "Archived" },
];

const STATUS_BADGE: Record<KnowledgeItemStatus, "light" | "success" | "warning"> = {
  draft: "light",
  published: "success",
  archived: "warning",
};

export default function KnowledgeItemsListManager() {
  const { user } = useAuth();
  const [items, setItems] = useState<KnowledgeItem[]>([]);
  const [isLoading, setIsLoading] = useState(true);
  const [listError, setListError] = useState<string | null>(null);
  const [search, setSearch] = useState("");
  const [status, setStatus] = useState<string>("");
  const [pendingDeleteId, setPendingDeleteId] = useState<number | null>(null);

  async function refresh() {
    setIsLoading(true);
    setListError(null);
    try {
      const result = await listKnowledgeItems({
        search: search || undefined,
        status: (status as KnowledgeItemStatus) || undefined,
      });
      setItems(result.data);
    } catch (err) {
      setListError(err instanceof ApiError ? err.message : "Unable to load knowledge items.");
    } finally {
      setIsLoading(false);
    }
  }

  useEffect(() => {
    const timeout = setTimeout(refresh, 250);
    return () => clearTimeout(timeout);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [search, status]);

  async function handleDelete(item: KnowledgeItem) {
    if (!window.confirm(`Delete "${item.title}"? This cannot be undone.`)) return;
    setPendingDeleteId(item.id);
    try {
      await deleteKnowledgeItem(item.id);
      setItems((prev) => prev.filter((i) => i.id !== item.id));
    } catch (err) {
      setListError(
        err instanceof ApiError
          ? err.message
          : "Unable to delete this item."
      );
    } finally {
      setPendingDeleteId(null);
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
        </div>
        <Link href="/leader/knowledge-items/new">
          <Button size="sm" startIcon={<PlusIcon />}>
            Add Knowledge Item
          </Button>
        </Link>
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
                <TableCell isHeader className="px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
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
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Actions
                </TableCell>
              </TableRow>
            </TableHeader>
            <TableBody className="divide-y divide-gray-100 dark:divide-obsidian-outline-variant">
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
                  <TableCell className="px-5 py-4 text-start">
                    <span className="block font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">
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
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start">
                    {isShared ? (
                      <Link
                        href={`/leader/knowledge-items/${item.id}/edit`}
                        className="inline-flex items-center gap-1 text-gray-500 hover:text-brand-800 dark:hover:text-brand-500 text-theme-xs dark:text-obsidian-on-surface-variant"
                        title="View (read-only — owned by another organization in your sharing group)"
                      >
                        <EyeIcon className="size-4" /> View
                      </Link>
                    ) : (
                      <div className="flex items-center gap-3">
                        <Link
                          href={`/leader/knowledge-items/${item.id}/edit`}
                          className="text-gray-500 hover:text-brand-800 dark:hover:text-brand-500 dark:text-obsidian-on-surface-variant"
                          title="Edit"
                        >
                          <PencilIcon />
                        </Link>
                        {item.current_version_id === null && (
                          <button
                            onClick={() => handleDelete(item)}
                            disabled={pendingDeleteId === item.id}
                            className="text-gray-500 hover:text-error-500 disabled:opacity-50 dark:text-obsidian-on-surface-variant"
                            title="Delete (only available for items never published)"
                          >
                            <TrashBinIcon />
                          </button>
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

      {/* Mobile: stacked cards, same pattern as ProductsManager (MASTER.md §11). */}
      <div className="space-y-3 md:hidden">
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
              <div className="mt-3 flex items-center gap-4 border-t border-gray-100 pt-3 dark:border-obsidian-outline-variant">
                {isShared ? (
                  <Link
                    href={`/leader/knowledge-items/${item.id}/edit`}
                    className="inline-flex items-center gap-1 text-gray-500 hover:text-brand-800 dark:hover:text-brand-500 text-theme-xs dark:text-obsidian-on-surface-variant"
                    title="View (read-only — owned by another organization in your sharing group)"
                  >
                    <EyeIcon className="size-4" /> View
                  </Link>
                ) : (
                  <>
                    <Link
                      href={`/leader/knowledge-items/${item.id}/edit`}
                      className="inline-flex items-center gap-1 text-gray-500 hover:text-brand-800 dark:hover:text-brand-500 text-theme-xs dark:text-obsidian-on-surface-variant"
                    >
                      <PencilIcon className="size-4" /> Edit
                    </Link>
                    {item.current_version_id === null && (
                      <button
                        onClick={() => handleDelete(item)}
                        disabled={pendingDeleteId === item.id}
                        className="inline-flex items-center gap-1 text-gray-500 hover:text-error-500 disabled:opacity-50 text-theme-xs dark:text-obsidian-on-surface-variant"
                      >
                        <TrashBinIcon className="size-4" /> Delete
                      </button>
                    )}
                  </>
                )}
              </div>
            </div>
          );
        })}
      </div>
    </div>
  );
}
