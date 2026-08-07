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
          <div className="w-full max-w-[180px]">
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

      <div className="overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-white/[0.05] dark:bg-white/[0.03]">
        <div className="max-w-full overflow-x-auto">
          <Table>
            <TableHeader className="border-b border-gray-100 dark:border-white/[0.05]">
              <TableRow>
                <TableCell isHeader className="px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Title
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Category
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Product
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Status
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Updated
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Actions
                </TableCell>
              </TableRow>
            </TableHeader>
            <TableBody className="divide-y divide-gray-100 dark:divide-white/[0.05]">
              {isLoading && <TableSkeletonRows columns={6} />}
              {!isLoading && items.length === 0 && (
                <TableRow>
                  <TableCell className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-gray-400">
                    No knowledge items yet — add the first one.
                  </TableCell>
                </TableRow>
              )}
              {items.map((item) => {
                const isShared = item.organization_id !== user?.organization_id;
                return (
                <TableRow key={item.id}>
                  <TableCell className="px-5 py-4 text-start">
                    <span className="block font-medium text-gray-800 text-theme-sm dark:text-white/90">
                      {item.title}
                    </span>
                    {isShared && (
                      <Badge size="sm" color="info">
                        {`Shared — ${item.organization?.display_name ?? "another org"}'s library`}
                      </Badge>
                    )}
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-gray-700 text-start text-theme-sm dark:text-gray-400">
                    {item.category?.name ?? "—"}
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-gray-700 text-start text-theme-sm dark:text-gray-400">
                    {item.product?.name ?? "General"}
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start">
                    <Badge size="sm" color={STATUS_BADGE[item.status]}>
                      {item.status.charAt(0).toUpperCase() + item.status.slice(1)}
                    </Badge>
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-gray-700 text-start text-theme-sm dark:text-gray-400">
                    {new Date(item.updated_at).toLocaleDateString()}
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start">
                    {isShared ? (
                      <Link
                        href={`/leader/knowledge-items/${item.id}/edit`}
                        className="inline-flex items-center gap-1 text-gray-500 hover:text-brand-500 text-theme-xs dark:text-gray-400"
                        title="View (read-only — owned by another organization in your sharing group)"
                      >
                        <EyeIcon className="size-4" /> View
                      </Link>
                    ) : (
                      <div className="flex items-center gap-3">
                        <Link
                          href={`/leader/knowledge-items/${item.id}/edit`}
                          className="text-gray-500 hover:text-brand-500 dark:text-gray-400"
                          title="Edit"
                        >
                          <PencilIcon />
                        </Link>
                        {item.current_version_id === null && (
                          <button
                            onClick={() => handleDelete(item)}
                            disabled={pendingDeleteId === item.id}
                            className="text-gray-500 hover:text-error-500 disabled:opacity-50 dark:text-gray-400"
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
        </div>
      </div>
    </div>
  );
}
