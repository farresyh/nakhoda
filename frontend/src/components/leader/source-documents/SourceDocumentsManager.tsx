"use client";

import React, { useCallback, useEffect, useRef, useState } from "react";
import Link from "next/link";
import DataTableContainer, { STICKY_FIRST_COL_CLASS, STICKY_LAST_COL_CLASS } from "@/components/common/DataTableContainer";
import { Column, DataTable } from "@/components/ui/data-table/DataTable";
import Badge from "@/components/ui/badge/Badge";
import Button from "@/components/ui/button/Button";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import TextArea from "@/components/form/input/TextArea";
import FileInput from "@/components/form/input/FileInput";
import {
  ApiError,
  SourceDocument,
  SourceDocumentStatus,
  listSourceDocuments,
  pasteSourceDocument,
  retrySourceDocument,
  triggerIngestionSuggestion,
  uploadSourceDocument,
} from "@/lib/api";

const STATUS_BADGE: Record<SourceDocumentStatus, "light" | "success" | "warning" | "error"> = {
  pending: "light",
  processing: "warning",
  extracted: "warning",
  completed: "success",
  failed: "error",
};

const STATUS_LABEL: Record<SourceDocumentStatus, string> = {
  pending: "Queued",
  processing: "Extracting…",
  extracted: "Generating suggestions…",
  completed: "Ready to review",
  failed: "Failed",
};

export default function SourceDocumentsManager() {
  const [documents, setDocuments] = useState<SourceDocument[]>([]);
  const [isLoading, setIsLoading] = useState(true);
  const [listError, setListError] = useState<string | null>(null);
  const [pasteText, setPasteText] = useState("");
  const [pasteLabel, setPasteLabel] = useState("");
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [formError, setFormError] = useState<string | null>(null);
  const [pendingRetryId, setPendingRetryId] = useState<number | null>(null);
  // Ids the AI-suggestion route has already been fired for. A document stays
  // in this set forever once attempted — on success the server flips its
  // status to "completed" (picked up by the refresh() below), but on
  // failure (e.g. no DEEPSEEK_API_KEY) status stays "extracted" forever
  // server-side since the enrichment PUT never lands. Without this, the
  // draft — which is already fully reviewable, ADR-022 #3 — would show a
  // misleading "Generating…" label indefinitely instead of surfacing that
  // it's ready to review as-is.
  const attemptedIds = useRef<Set<number>>(new Set());

  const refresh = useCallback(async () => {
    try {
      const result = await listSourceDocuments();
      setDocuments(result.data);
      setListError(null);
    } catch (err) {
      setListError(err instanceof ApiError ? err.message : "Unable to load documents.");
    } finally {
      setIsLoading(false);
    }
  }, []);

  useEffect(() => {
    refresh();
  }, [refresh]);

  // ADR-022 #5 — auto-trigger, no leader click: the moment a document shows
  // status "extracted", fire the Next.js AI-suggestion route once per
  // document (attemptedIds guards against re-firing on every poll tick).
  useEffect(() => {
    documents
      .filter((doc) => doc.status === "extracted" && !attemptedIds.current.has(doc.id))
      .forEach((doc) => {
        attemptedIds.current.add(doc.id);
        triggerIngestionSuggestion(doc.id).finally(refresh);
      });
  }, [documents, refresh]);

  function statusLabel(doc: SourceDocument): string {
    if (doc.status === "extracted" && attemptedIds.current.has(doc.id)) {
      return "Ready to review — AI suggestions unavailable, edit manually";
    }
    return STATUS_LABEL[doc.status];
  }

  function statusBadgeColor(doc: SourceDocument): "light" | "success" | "warning" | "error" {
    if (doc.status === "extracted" && attemptedIds.current.has(doc.id)) {
      return "success";
    }
    return STATUS_BADGE[doc.status];
  }

  useEffect(() => {
    // Once "extracted" has been attempted, its outcome is settled (success
    // flips status server-side, failure is handled client-side above) — no
    // point polling for it further.
    const stillInFlight = documents.some(
      (doc) => doc.status === "pending" || doc.status === "processing" || (doc.status === "extracted" && !attemptedIds.current.has(doc.id))
    );
    if (!stillInFlight) return;
    const interval = setInterval(refresh, 3000);
    return () => clearInterval(interval);
  }, [documents, refresh]);

  async function handleUpload(file: File) {
    setFormError(null);
    setIsSubmitting(true);
    try {
      await uploadSourceDocument(file);
      await refresh();
    } catch (err) {
      setFormError(err instanceof ApiError ? err.message : "Unable to upload this file.");
    } finally {
      setIsSubmitting(false);
    }
  }

  async function handlePaste() {
    if (!pasteText.trim()) return;
    setFormError(null);
    setIsSubmitting(true);
    try {
      await pasteSourceDocument(pasteText, pasteLabel);
      setPasteText("");
      setPasteLabel("");
      await refresh();
    } catch (err) {
      setFormError(err instanceof ApiError ? err.message : "Unable to save this text.");
    } finally {
      setIsSubmitting(false);
    }
  }

  async function handleRetry(id: number) {
    setPendingRetryId(id);
    try {
      await retrySourceDocument(id);
      await refresh();
    } catch (err) {
      setListError(err instanceof ApiError ? err.message : "Unable to retry this document.");
    } finally {
      setPendingRetryId(null);
    }
  }

  return (
    <div className="space-y-6">
      <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
        <div className="rounded-xl border border-gray-200 bg-white p-4 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
          <h4 className="mb-3 font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">
            Upload a document
          </h4>
          <FileInput
            className={isSubmitting ? "pointer-events-none opacity-50" : ""}
            onChange={(e) => {
              const file = e.target.files?.[0];
              if (file) handleUpload(file);
              e.target.value = "";
            }}
          />
          <p className="mt-2 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
            PDF, DOCX, or TXT (max 20 MB). Text-based and scanned/image PDFs are automatically processed.
          </p>
        </div>

        <div className="rounded-xl border border-gray-200 bg-white p-4 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
          <h4 className="mb-3 font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">Paste text</h4>
          <div className="space-y-3">
            <div>
              <Label>Label (optional)</Label>
              <Input
                placeholder="e.g. Claims SOP notes"
                value={pasteLabel}
                onChange={(e) => setPasteLabel(e.target.value)}
              />
            </div>
            <TextArea
              placeholder="Paste the document text here…"
              rows={4}
              value={pasteText}
              onChange={setPasteText}
            />
            <Button size="sm" onClick={handlePaste} disabled={isSubmitting || !pasteText.trim()}>
              Add
            </Button>
          </div>
        </div>
      </div>

      {(formError || listError) && (
        <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
          {formError ?? listError}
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
            <DataTable
              value={documents}
              paginator
              rows={10}
              rowsPerPageOptions={[10, 25, 50]}
              emptyMessage={
                <div className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                  No documents yet — upload a file or paste text above.
                </div>
              }
            >
              <Column
                field="original_filename"
                header="Document"
                sortable
                headerClassName={STICKY_FIRST_COL_CLASS}
                bodyClassName={STICKY_FIRST_COL_CLASS}
                body={(doc: SourceDocument) => (
                  <span className="block font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">
                    {doc.original_filename ?? "Pasted text"}
                  </span>
                )}
              />
              <Column
                field="status"
                header="Status"
                sortable
                body={(doc: SourceDocument) => (
                  <div className="flex flex-col gap-1">
                    <Badge size="sm" color={statusBadgeColor(doc)}>
                      {statusLabel(doc)}
                    </Badge>
                    {(doc.status === "failed" || doc.status === "extracted") && doc.error_message && (
                      <span
                        className={`text-theme-xs ${doc.status === "failed" ? "text-error-500" : "text-warning-500"}`}
                      >
                        {doc.error_message}
                      </span>
                    )}
                  </div>
                )}
              />
              <Column
                field="created_at"
                header="Added"
                sortable
                body={(doc: SourceDocument) => (
                  <span className="whitespace-nowrap text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                    {new Date(doc.created_at).toLocaleDateString()}
                  </span>
                )}
              />
              <Column
                header="Actions"
                headerClassName={STICKY_LAST_COL_CLASS}
                bodyClassName={STICKY_LAST_COL_CLASS}
                body={(doc: SourceDocument) => (
                  <div className="flex items-center gap-3">
                    {doc.knowledge_items_count && doc.knowledge_items_count > 1 ? (
                      <Link
                        href={`/leader/knowledge-items?source_document_id=${doc.id}`}
                        className="text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline"
                      >
                        Review {doc.knowledge_items_count} drafts ➔
                      </Link>
                    ) : doc.knowledge_item ? (
                      <Link
                        href={`/leader/knowledge-items/${doc.knowledge_item.id}/edit`}
                        className="text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline"
                      >
                        Review draft
                      </Link>
                    ) : null}
                    {doc.status === "failed" && doc.source_type === "upload" && (
                      <button
                        onClick={() => handleRetry(doc.id)}
                        disabled={pendingRetryId === doc.id}
                        className="text-theme-xs font-medium text-gray-500 hover:text-brand-800 dark:text-obsidian-on-surface-variant dark:hover:text-brand-500 disabled:opacity-50"
                      >
                        Retry
                      </button>
                    )}
                  </div>
                )}
              />
            </DataTable>
          )}
        </DataTableContainer>
      </div>

      {/* Card view below lg:1024px (ADR-067), default pattern, see MASTER.md §11. */}
      <div className="space-y-3 lg:hidden">
        {isLoading &&
          Array.from({ length: 3 }).map((_, i) => (
            <div key={i} className="h-20 animate-pulse rounded-lg border border-gray-200 bg-white dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container" />
          ))}
        {!isLoading && documents.length === 0 && (
          <p className="rounded-lg border border-gray-200 bg-white px-4 py-6 text-center text-theme-sm text-gray-500 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-on-surface-variant">
            No documents yet — upload a file or paste text above.
          </p>
        )}
        {documents.map((doc) => (
          <div
            key={doc.id}
            className="rounded-lg border border-gray-200 bg-white p-4 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container"
          >
            <div className="flex items-start justify-between gap-3">
              <span className="min-w-0 truncate font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">
                {doc.original_filename ?? "Pasted text"}
              </span>
              <span className="shrink-0 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                {new Date(doc.created_at).toLocaleDateString()}
              </span>
            </div>
            <div className="mt-2 flex flex-col gap-1">
              <Badge size="sm" color={statusBadgeColor(doc)}>
                {statusLabel(doc)}
              </Badge>
              {(doc.status === "failed" || doc.status === "extracted") && doc.error_message && (
                <span
                        className={`text-theme-xs ${doc.status === "failed" ? "text-error-500" : "text-warning-500"}`}
                      >
                        {doc.error_message}
                      </span>
              )}
            </div>
            {((doc.knowledge_items_count && doc.knowledge_items_count > 1) || doc.knowledge_item || (doc.status === "failed" && doc.source_type === "upload")) && (
              <div className="mt-3 flex items-center gap-3">
                {doc.knowledge_items_count && doc.knowledge_items_count > 1 ? (
                  <Link
                    href={`/leader/knowledge-items?source_document_id=${doc.id}`}
                    className="text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline"
                  >
                    Review {doc.knowledge_items_count} drafts ➔
                  </Link>
                ) : doc.knowledge_item ? (
                  <Link
                    href={`/leader/knowledge-items/${doc.knowledge_item.id}/edit`}
                    className="text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline"
                  >
                    Review draft
                  </Link>
                ) : null}
                {doc.status === "failed" && doc.source_type === "upload" && (
                  <button
                    onClick={() => handleRetry(doc.id)}
                    disabled={pendingRetryId === doc.id}
                    className="text-theme-xs font-medium text-gray-500 hover:text-brand-800 dark:text-obsidian-on-surface-variant dark:hover:text-brand-500 disabled:opacity-50"
                  >
                    Retry
                  </button>
                )}
              </div>
            )}
          </div>
        ))}
      </div>
    </div>
  );
}
