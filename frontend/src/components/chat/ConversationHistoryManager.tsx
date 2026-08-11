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
    <div className="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03]">
      <div className="mb-4 flex items-center justify-between">
        <h2 className="text-lg font-semibold text-gray-800 dark:text-white/90">Conversation History</h2>
        <div className="w-64">
          <Input placeholder="Search by title…" value={search} onChange={(e) => setSearch(e.target.value)} />
        </div>
      </div>

      {listError && <p className="mb-3 text-sm text-error-500">{listError}</p>}

      <div className="overflow-hidden rounded-xl border border-gray-100 dark:border-white/[0.05]">
        <Table>
          <TableHeader className="border-b border-gray-100 dark:border-white/[0.05]">
            <TableRow>
              <TableCell isHeader className="px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                Title
              </TableCell>
              <TableCell isHeader className="px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                Messages
              </TableCell>
              <TableCell isHeader className="px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                Review
              </TableCell>
              <TableCell isHeader className="px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                Question
              </TableCell>
              <TableCell isHeader className="px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                Updated
              </TableCell>
              <TableCell isHeader className="px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                Actions
              </TableCell>
            </TableRow>
          </TableHeader>
          <TableBody className="divide-y divide-gray-100 dark:divide-white/[0.05]">
            {isLoading ? (
              <TableRow>
                <TableCell className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-gray-400">Loading…</TableCell>
              </TableRow>
            ) : conversations.length === 0 ? (
              <TableRow>
                <TableCell className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-gray-400">No conversations yet.</TableCell>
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
                        className="h-9 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 focus:border-brand-300 focus:outline-hidden focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:text-white/90"
                      />
                    ) : (
                      <Link href={`/chat?conversation=${conversation.id}`} className="text-brand-800 dark:text-brand-500 hover:underline">
                        {conversation.title ?? "Untitled conversation"}
                      </Link>
                    )}
                  </TableCell>
                  <TableCell className="px-5 py-4 text-gray-500 text-start text-theme-sm dark:text-gray-400">
                    {conversation.messages_count ?? 0}
                  </TableCell>
                  <TableCell className="px-5 py-4 text-start">
                    {conversation.review_state === "pending" && <Badge color="warning">Pending review</Badge>}
                    {conversation.review_state === "reviewed" && <Badge color="success">Reviewed</Badge>}
                    {!conversation.review_state && <span className="text-gray-400 text-theme-sm">—</span>}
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
                      <span className="text-gray-400 text-theme-sm">—</span>
                    )}
                  </TableCell>
                  <TableCell className="px-5 py-4 text-gray-500 text-start text-theme-sm dark:text-gray-400">
                    {new Date(conversation.updated_at).toLocaleString()}
                  </TableCell>
                  <TableCell className="px-5 py-4 text-start">
                    <div className="flex items-center gap-3">
                      <button onClick={() => startRename(conversation)} className="text-gray-500 hover:text-brand-800 dark:hover:text-brand-500" title="Rename">
                        <PencilIcon />
                      </button>
                      <button onClick={() => handleDelete(conversation)} className="text-gray-500 hover:text-error-500" title="Delete">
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
    </div>
  );
}
