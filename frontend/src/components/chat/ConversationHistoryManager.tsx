"use client";

import React, { useCallback, useEffect, useState } from "react";
import Link from "next/link";
import { Table, TableBody, TableCell, TableHeader, TableRow } from "@/components/ui/table";
import Badge from "@/components/ui/badge/Badge";
import Input from "@/components/form/input/InputField";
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

  async function handleDelete(conversation: Conversation) {
    if (!window.confirm(`Delete "${conversation.title ?? "this conversation"}"? This cannot be undone.`)) return;
    await deleteConversation(conversation.id);
    refresh(search);
  }

  return (
    <div className="rounded-xl border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
      <div className="mb-4 flex items-center justify-between">
        <h2 className="text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">Conversation History</h2>
        <div className="w-64">
          <Input placeholder="Search by title…" value={search} onChange={(e) => setSearch(e.target.value)} />
        </div>
      </div>

      {listError && <p className="mb-3 text-sm text-error-500">{listError}</p>}

      <div className="hidden overflow-hidden rounded-xl border border-gray-100 md:block dark:border-obsidian-outline-variant">
        <Table>
          <TableHeader className="border-b border-gray-100 dark:border-obsidian-outline-variant">
            <TableRow>
              <TableCell isHeader className="px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                Title
              </TableCell>
              <TableCell isHeader className="px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                Messages
              </TableCell>
              <TableCell isHeader className="px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                Review
              </TableCell>
              <TableCell isHeader className="px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                Question
              </TableCell>
              <TableCell isHeader className="px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                Updated
              </TableCell>
              <TableCell isHeader className="px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                Actions
              </TableCell>
            </TableRow>
          </TableHeader>
          <TableBody className="divide-y divide-gray-100 dark:divide-obsidian-outline-variant">
            {isLoading ? (
              <TableRow>
                <TableCell className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">Loading…</TableCell>
              </TableRow>
            ) : conversations.length === 0 ? (
              <TableRow>
                <TableCell className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">No conversations yet.</TableCell>
              </TableRow>
            ) : (
              conversations.map((conversation) => (
                <TableRow key={conversation.id}>
                  <TableCell className="px-5 py-4 text-start">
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
                      <Link href={`/chat?conversation=${conversation.id}`} className="text-brand-800 dark:text-brand-500 hover:underline">
                        {conversation.title ?? "Untitled conversation"}
                      </Link>
                    )}
                  </TableCell>
                  <TableCell className="px-5 py-4 text-gray-500 text-start text-theme-sm dark:text-obsidian-on-surface-variant">
                    {conversation.messages_count ?? 0}
                  </TableCell>
                  <TableCell className="px-5 py-4 text-start">
                    {conversation.review_state === "pending" && <Badge color="warning">Pending review</Badge>}
                    {conversation.review_state === "reviewed" && <Badge color="success">Reviewed</Badge>}
                    {!conversation.review_state && <span className="text-gray-400 text-theme-sm dark:text-obsidian-outline">—</span>}
                  </TableCell>
                  <TableCell className="px-5 py-4 text-start">
                    {conversation.resolved_question ? (
                      <Link href={`/chat/questions/${conversation.resolved_question.id}`}>
                        <Badge size="sm" color="success">
                          {conversation.resolved_question.status === "published_as_knowledge"
                            ? "Added to Knowledge"
                            : "Answered by leader"}
                        </Badge>
                      </Link>
                    ) : (
                      <span className="text-gray-400 text-theme-sm dark:text-obsidian-outline">—</span>
                    )}
                  </TableCell>
                  <TableCell className="px-5 py-4 text-gray-500 text-start text-theme-sm dark:text-obsidian-on-surface-variant">
                    {new Date(conversation.updated_at).toLocaleString()}
                  </TableCell>
                  <TableCell className="px-5 py-4 text-start">
                    <div className="flex items-center gap-3">
                      <button onClick={() => startRename(conversation)} className="text-gray-500 hover:text-brand-800 dark:text-obsidian-on-surface-variant dark:hover:text-brand-500" title="Rename">
                        <PencilIcon />
                      </button>
                      <button onClick={() => handleDelete(conversation)} className="text-gray-500 hover:text-error-500 dark:text-obsidian-on-surface-variant" title="Delete">
                        <TrashBinIcon />
                      </button>
                    </div>
                  </TableCell>
                </TableRow>
              ))
            )}
          </TableBody>
        </Table>
      </div>

      {/* Mobile: stacked cards (default pattern, see MASTER.md §11). */}
      <div className="space-y-3 md:hidden">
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
                <button onClick={() => startRename(conversation)} className="text-gray-500 hover:text-brand-800 dark:text-obsidian-on-surface-variant dark:hover:text-brand-500" title="Rename">
                  <PencilIcon className="size-4" />
                </button>
                <button onClick={() => handleDelete(conversation)} className="text-gray-500 hover:text-error-500 dark:text-obsidian-on-surface-variant" title="Delete">
                  <TrashBinIcon className="size-4" />
                </button>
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
    </div>
  );
}
