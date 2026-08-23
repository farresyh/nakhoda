"use client";

import React, { useCallback, useEffect, useState } from "react";
import Link from "next/link";
import Badge from "@/components/ui/badge/Badge";
import Input from "@/components/form/input/InputField";
import IconActionButton from "@/components/common/IconActionButton";
import ConfirmDialog from "@/components/common/ConfirmDialog";
import { Column, DataTable } from "@/components/ui/data-table/DataTable";
import { PencilIcon, TrashBinIcon } from "@/icons";
import { ApiError, Conversation, deleteConversation, listConversations, renameConversation } from "@/lib/api";

/**
 * CONV-2/CONV-7 (docs/prd.md §8.4, docs/adr.md ADR-023 #13 slice 5) — a
 * screen separate from the active chat (/chat), same split the ADR locked
 * during grilling. CONV-4/5/6 (the feedback that actually produces a
 * review_state) is slice 6, not built yet — every conversation here will
 * show a null review_state until that lands, that's expected.
 */
export default function ConversationHistoryManager() {
  const [conversations, setConversations] = useState<Conversation[]>([]);
  const [search, setSearch] = useState("");
  const [isLoading, setIsLoading] = useState(true);
  const [listError, setListError] = useState<string | null>(null);
  const [renamingId, setRenamingId] = useState<number | null>(null);
  const [renameValue, setRenameValue] = useState("");
  const [confirmDeleteConversation, setConfirmDeleteConversation] = useState<Conversation | null>(null);
  const [isDeleting, setIsDeleting] = useState(false);

  const refresh = useCallback(async (searchTerm: string) => {
    try {
      const result = await listConversations(searchTerm || undefined);
      setConversations(result.data);
      setListError(null);
    } catch (err) {
      setListError(err instanceof ApiError ? err.message : "Unable to load conversations.");
    } finally {
      setIsLoading(false);
    }
  }, []);

  useEffect(() => {
    const timeout = setTimeout(() => refresh(search), 300);
    return () => clearTimeout(timeout);
  }, [search, refresh]);

  function startRename(conversation: Conversation) {
    setRenamingId(conversation.id);
    setRenameValue(conversation.title ?? "");
  }

  async function submitRename(id: number) {
    if (!renameValue.trim()) {
      setRenamingId(null);
      return;
    }
    await renameConversation(id, renameValue.trim());
    setRenamingId(null);
    refresh(search);
  }

  async function handleDelete() {
    if (!confirmDeleteConversation) return;
    setIsDeleting(true);
    try {
      await deleteConversation(confirmDeleteConversation.id);
      refresh(search);
    } finally {
      setIsDeleting(false);
      setConfirmDeleteConversation(null);
    }
  }

  // PrimeReact DataTable only re-invokes Column `body` templates when the `value`
  // prop's reference changes — a parent-state change (renamingId/renameValue) alone
  // doesn't re-render cells, and any external state read inside a body template is
  // the stale closure from mount. So EVERYTHING a body cell displays (which row is
  // renaming, and the live rename value) is merged into the row data and a fresh
  // array reference is produced every render — the value change is what actually
  // re-invokes the templates, and reading from row data is what keeps them fresh.
  const rows = conversations.map((c) => ({
    ...c,
    _isRenaming: renamingId === c.id,
    _renameValue: renameValue,
  }));

  return (
    <div className="rounded-xl border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
      <div className="mb-4 flex items-center justify-between">
        <h2 className="text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">Conversation History</h2>
        <div className="w-64">
          <Input placeholder="Search by title…" value={search} onChange={(e) => setSearch(e.target.value)} />
        </div>
      </div>

      {listError && <p className="mb-3 text-sm text-error-500">{listError}</p>}

      {/* ADR-067: lg:1024px split-point, not md:768px. */}
      <div className="hidden overflow-hidden rounded-xl border border-gray-100 lg:block dark:border-obsidian-outline-variant">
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
            value={rows}
            paginator
            rows={10}
            rowsPerPageOptions={[10, 25, 50]}
            emptyMessage={
              <div className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                No conversations yet.
              </div>
            }
          >
            <Column
              field="title"
              header="Title"
              sortable
              body={(c) =>
                c._isRenaming ? (
                  <input
                    autoFocus
                    value={c._renameValue}
                    onChange={(e) => setRenameValue(e.target.value)}
                    onBlur={() => submitRename(c.id)}
                    onKeyDown={(e) => e.key === "Enter" && submitRename(c.id)}
                    className="h-9 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 focus:border-brand-300 focus:outline-hidden focus:ring-3 focus:ring-brand-500/10 dark:border-obsidian-outline-variant dark:text-obsidian-on-surface"
                  />
                ) : (
                  <Link href={`/chat?conversation=${c.id}`} className="text-brand-800 dark:text-brand-500 hover:underline">
                    {c.title ?? "Untitled conversation"}
                  </Link>
                )
              }
            />
            <Column
              field="messages_count"
              header="Messages"
              sortable
              body={(conversation) => (
                <span className="text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                  {conversation.messages_count ?? 0}
                </span>
              )}
            />
            <Column
              field="review_state"
              header="Review"
              sortable
              body={(conversation) => (
                <>
                  {conversation.review_state === "pending" && <Badge color="warning">Pending review</Badge>}
                  {conversation.review_state === "reviewed" && <Badge color="success">Reviewed</Badge>}
                  {!conversation.review_state && <span className="text-gray-400 text-theme-sm dark:text-obsidian-outline">—</span>}
                </>
              )}
            />
            <Column
              header="Question"
              body={(conversation) =>
                conversation.resolved_question ? (
                  <Link href={`/chat/questions/${conversation.resolved_question.id}`}>
                    <Badge size="sm" color="success">
                      {conversation.resolved_question.status === "published_as_knowledge"
                        ? "Added to Knowledge"
                        : "Answered by leader"}
                    </Badge>
                  </Link>
                ) : (
                  <span className="text-gray-400 text-theme-sm dark:text-obsidian-outline">—</span>
                )
              }
            />
            <Column
              field="updated_at"
              header="Updated"
              sortable
              body={(conversation) => (
                <span className="text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                  {new Date(conversation.updated_at).toLocaleString()}
                </span>
              )}
            />
            <Column
              header="Actions"
              body={(conversation) => (
                <div className="flex items-center gap-3">
                  <IconActionButton onClick={() => startRename(conversation)} icon={<PencilIcon className="size-4" />} label="Rename" />
                  <IconActionButton onClick={() => setConfirmDeleteConversation(conversation)} icon={<TrashBinIcon className="size-4" />} label="Delete" tone="danger" />
                </div>
              )}
            />
          </DataTable>
        )}
      </div>

      {/* Card view below lg:1024px (ADR-067), default pattern, see MASTER.md §11. */}
      <div className="space-y-3 lg:hidden">
        {isLoading && (
          <p className="rounded-lg border border-gray-200 bg-white px-4 py-6 text-center text-theme-sm text-gray-500 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container-high dark:text-obsidian-on-surface-variant">
            Loading…
          </p>
        )}
        {!isLoading && conversations.length === 0 && (
          <p className="rounded-lg border border-gray-200 bg-white px-4 py-6 text-center text-theme-sm text-gray-500 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container-high dark:text-obsidian-on-surface-variant">
            No conversations yet.
          </p>
        )}
        {conversations.map((conversation) => (
          <div
            key={conversation.id}
            className="rounded-lg border border-gray-200 bg-white p-4 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container-high"
          >
            <div className="flex items-start justify-between gap-3">
              {renamingId === conversation.id ? (
                <input
                  autoFocus
                  value={renameValue}
                  onChange={(e) => setRenameValue(e.target.value)}
                  onBlur={() => submitRename(conversation.id)}
                  onKeyDown={(e) => e.key === "Enter" && submitRename(conversation.id)}
                  className="h-9 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 focus:border-brand-300 focus:outline-hidden focus:ring-3 focus:ring-brand-500/10 dark:border-obsidian-outline-variant dark:text-obsidian-on-surface"
                />
              ) : (
                <Link href={`/chat?conversation=${conversation.id}`} className="truncate text-theme-sm text-brand-800 dark:text-brand-500 hover:underline">
                  {conversation.title ?? "Untitled conversation"}
                </Link>
              )}
              <div className="flex shrink-0 items-center gap-3">
                <IconActionButton onClick={() => startRename(conversation)} icon={<PencilIcon className="size-4" />} label="Rename" />
                <IconActionButton onClick={() => setConfirmDeleteConversation(conversation)} icon={<TrashBinIcon className="size-4" />} label="Delete" tone="danger" />
              </div>
            </div>
            <div className="mt-2 flex flex-wrap items-center gap-2 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
              <span>{conversation.messages_count ?? 0} messages</span>
              <span>· {new Date(conversation.updated_at).toLocaleDateString()}</span>
              {conversation.review_state === "pending" && <Badge color="warning">Pending review</Badge>}
              {conversation.review_state === "reviewed" && <Badge color="success">Reviewed</Badge>}
              {conversation.resolved_question && (
                <Link href={`/chat/questions/${conversation.resolved_question.id}`}>
                  <Badge size="sm" color="success">
                    {conversation.resolved_question.status === "published_as_knowledge" ? "Added to Knowledge" : "Answered by leader"}
                  </Badge>
                </Link>
              )}
            </div>
          </div>
        ))}
      </div>

      <ConfirmDialog
        isOpen={confirmDeleteConversation !== null}
        title="Delete conversation"
        message={`Delete "${confirmDeleteConversation?.title ?? "this conversation"}"? This cannot be undone.`}
        confirmLabel="Delete"
        isConfirming={isDeleting}
        onConfirm={handleDelete}
        onCancel={() => setConfirmDeleteConversation(null)}
      />
    </div>
  );
}
