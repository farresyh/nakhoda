"use client";

import React, { useCallback, useEffect, useRef, useState } from "react";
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
        <div className="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/[0.05] dark:bg-white/[0.03]">
          <h4 className="mb-3 font-medium text-gray-800 text-theme-sm dark:text-white/90">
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
          <p className="mt-2 text-theme-xs text-gray-500 dark:text-gray-400">
            PDF, DOCX, or TXT — text-based only (max 20 MB). Scanned/image-only PDFs can&apos;t be read; paste the
            text instead.
          </p>
        </div>

        <div className="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/[0.05] dark:bg-white/[0.03]">
          <h4 className="mb-3 font-medium text-gray-800 text-theme-sm dark:text-white/90">Paste text</h4>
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

      <div className="overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-white/[0.05] dark:bg-white/[0.03]">
        <div className="max-w-full overflow-x-auto">
          <Table>
            <TableHeader className="border-b border-gray-100 dark:border-white/[0.05]">
              <TableRow>
                <TableCell isHeader className="px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Document
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Status
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Added
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Actions
                </TableCell>
              </TableRow>
            </TableHeader>
            <TableBody className="divide-y divide-gray-100 dark:divide-white/[0.05]">
              {isLoading && <TableSkeletonRows columns={4} />}
              {!isLoading && documents.length === 0 && (
                <TableRow>
                  <TableCell className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-gray-400">
                    No documents yet — upload a file or paste text above.
                  </TableCell>
                </TableRow>
              )}
              {documents.map((doc) => (
                <TableRow key={doc.id}>
                  <TableCell className="px-5 py-4 text-start">
                    <span className="block font-medium text-gray-800 text-theme-sm dark:text-white/90">
                      {doc.original_filename ?? "Pasted text"}
                    </span>
                  </TableCell>
                  <TableCell className="px-5 py-4 text-start">
                    <div className="flex flex-col gap-1">
                      <Badge size="sm" color={statusBadgeColor(doc)}>
                        {statusLabel(doc)}
                      </Badge>
                      {doc.status === "failed" && doc.error_message && (
                        <span className="text-theme-xs text-error-500">{doc.error_message}</span>
                      )}
                    </div>
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-gray-500 text-start text-theme-sm dark:text-gray-400">
                    {new Date(doc.created_at).toLocaleDateString()}
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start">
                    <div className="flex items-center gap-3">
                      {doc.knowledge_item && (
                        <Link
                          href={`/leader/knowledge-items/${doc.knowledge_item.id}/edit`}
                          className="text-theme-xs font-medium text-brand-500 hover:underline"
                        >
                          Review draft
                        </Link>
                      )}
                      {doc.status === "failed" && doc.source_type === "upload" && (
                        <button
                          onClick={() => handleRetry(doc.id)}
                          disabled={pendingRetryId === doc.id}
                          className="text-theme-xs font-medium text-gray-500 hover:text-brand-500 disabled:opacity-50 dark:text-gray-400"
                        >
                          Retry
                        </button>
                      )}
                    </div>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>
      </div>
    </div>
  );
}
