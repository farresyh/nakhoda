"use client";

import React, { useCallback, useEffect, useState } from "react";
import { useRouter } from "next/navigation";
import Link from "next/link";
import { Sparkles } from "lucide-react";
import KnowledgeItemForm from "./KnowledgeItemForm";
import VersionHistoryModal from "./VersionHistoryModal";
import AgentPreview from "./AgentPreview";
import Badge from "@/components/ui/badge/Badge";
import Button from "@/components/ui/button/Button";
import { useModal } from "@/hooks/useModal";
import { useAuth } from "@/context/AuthContext";
import {
  ApiError,
  KnowledgeItem,
  KnowledgeItemStatus,
  KnowledgeVersion,
  SimilarKnowledgeItem,
  archiveKnowledgeItem,
  discardPendingVersion,
  getKnowledgeItem,
  getSimilarKnowledgeItems,
  mergeKnowledgeItemInto,
  publishKnowledgeItem,
  restoreKnowledgeItem,
  unpublishKnowledgeItem,
} from "@/lib/api";

const STATUS_BADGE: Record<KnowledgeItemStatus, "light" | "success" | "warning"> = {
  draft: "light",
  published: "success",
  archived: "warning",
};

export default function EditKnowledgeItemClient({ itemId }: { itemId: number }) {
  const router = useRouter();
  const { user } = useAuth();
  const [item, setItem] = useState<KnowledgeItem | null>(null);
  const [pendingVersion, setPendingVersion] = useState<KnowledgeVersion | null>(null);
  const [displayVersion, setDisplayVersion] = useState<KnowledgeVersion | null>(null);
  const [previewRevision, setPreviewRevision] = useState<string | null>(null);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [actionError, setActionError] = useState<string | null>(null);
  const [isActing, setIsActing] = useState(false);
  const [similarItems, setSimilarItems] = useState<SimilarKnowledgeItem[]>([]);
  const [mergingIntoId, setMergingIntoId] = useState<number | null>(null);
  const { isOpen: isHistoryOpen, openModal: openHistory, closeModal: closeHistory } = useModal();

  const load = useCallback(() => {
    return getKnowledgeItem(itemId)
      .then(({ knowledge_item, pending_version, latest_version, preview_revision }) => {
        setPreviewRevision(preview_revision ?? null);
        setItem(knowledge_item);
        setPendingVersion(pending_version);
        // Priority: an in-flight pending edit, else the live version, else —
        // for a never-published draft — its one and only version.
        setDisplayVersion(pending_version ?? knowledge_item.current_version ?? latest_version ?? null);
        setLoadError(null);
      })
      .catch((err) => setLoadError(err instanceof ApiError ? err.message : "Unable to load this knowledge item."));
  }, [itemId]);

  useEffect(() => {
    load();
  }, [load]);

  // DOC-9/Merge (docs/adr.md ADR-022 #4) — only relevant for an ingestion
  // draft still under review: never published (current_version_id null) and
  // came from a source document. Once it's been edited/published normally,
  // treating it as still "under ingestion review" no longer makes sense.
  const isIngestionDraftUnderReview = !!item && item.current_version_id === null && !!item.source_document_id;

  useEffect(() => {
    if (!isIngestionDraftUnderReview || !item) {
      setSimilarItems([]);
      return;
    }
    getSimilarKnowledgeItems(item.id)
      .then(setSimilarItems)
      .catch(() => setSimilarItems([]));
  }, [isIngestionDraftUnderReview, item]);

  async function handleMerge(targetId: number) {
    if (!item) return;
    setMergingIntoId(targetId);
    setActionError(null);
    try {
      await mergeKnowledgeItemInto(item.id, targetId);
      router.push(`/leader/knowledge-items/${targetId}/edit`);
    } catch (err) {
      setActionError(err instanceof ApiError ? err.message : "Unable to merge into this item.");
      setMergingIntoId(null);
    }
  }

  async function runAction(action: () => Promise<KnowledgeItem>) {
    setActionError(null);
    setIsActing(true);
    try {
      await action();
      await load();
    } catch (err) {
      setActionError(err instanceof ApiError ? err.message : "Unable to complete this action.");
    } finally {
      setIsActing(false);
    }
  }

  if (loadError) {
    return (
      <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
        {loadError}
      </div>
    );
  }

  if (!item) {
    return <div className="text-gray-500 text-theme-sm dark:text-gray-400">Loading...</div>;
  }

  // docs/adr.md ADR-030 #5 — read-only for a shared item owned by another
  // organization in the sharing group: no edit form, no lifecycle actions,
  // no version history (all of those stay restricted to the owning org).
  const isShared = item.organization_id !== user?.organization_id;

  if (isShared) {
    return (
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 dark:border-gray-800 dark:bg-white/[0.02]">
          <div className="flex items-center gap-3">
            <Badge size="sm" color={STATUS_BADGE[item.status]}>
              {item.status.charAt(0).toUpperCase() + item.status.slice(1)}
            </Badge>
            <Badge size="sm" color="info">
              {`Shared — ${item.organization?.display_name ?? "another org"}'s library`}
            </Badge>
          </div>
        </div>
        <div className="rounded-lg border border-gray-200 bg-white px-5 py-5 dark:border-white/[0.05] dark:bg-white/[0.03]">
          <h4 className="mb-4 text-lg font-medium text-gray-800 dark:text-white/90">{item.title}</h4>
          <AgentPreview
            approvedContent={displayVersion?.approved_content ?? ""}
            questionVariations={displayVersion?.question_variations}
            customerResponseExample={displayVersion?.customer_response_example}
          />
        </div>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 dark:border-gray-800 dark:bg-white/[0.02]">
        <div className="flex items-center gap-3">
          <Badge size="sm" color={STATUS_BADGE[item.status]}>
            {item.status.charAt(0).toUpperCase() + item.status.slice(1)}
          </Badge>
          {pendingVersion && (
            <span className="text-theme-xs text-gray-500 dark:text-gray-400">
              Unpublished changes are pending — the live version is unaffected until you publish or discard them.
            </span>
          )}
          {displayVersion?.source_conversation_id && (
            <Link
              href={`/leader/knowledge-builder?conversation=${displayVersion.source_conversation_id}`}
              className="inline-flex items-center gap-1 text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline"
            >
              <Sparkles className="h-3 w-3" />
              View originating AI Knowledge Builder chat
            </Link>
          )}
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <Button size="sm" variant="outline" onClick={openHistory}>
            Version History
          </Button>
          {item.status === "draft" && (
            <Button size="sm" onClick={() => runAction(() => publishKnowledgeItem(item.id))} disabled={isActing}>
              Publish
            </Button>
          )}
          {item.status === "published" && pendingVersion && (
            <Button size="sm" onClick={() => runAction(() => publishKnowledgeItem(item.id))} disabled={isActing}>
              Publish Changes
            </Button>
          )}
          {item.status === "published" && pendingVersion && (
            <Button
              size="sm"
              variant="outline"
              onClick={() => runAction(() => discardPendingVersion(item.id))}
              disabled={isActing}
            >
              Discard Draft Changes
            </Button>
          )}
          {item.status === "published" && (
            <Button
              size="sm"
              variant="outline"
              onClick={() => runAction(() => unpublishKnowledgeItem(item.id))}
              disabled={isActing}
            >
              Unpublish
            </Button>
          )}
          {item.status !== "archived" && (
            <Button
              size="sm"
              variant="outline"
              onClick={() => runAction(() => archiveKnowledgeItem(item.id))}
              disabled={isActing}
            >
              Archive
            </Button>
          )}
          {item.status === "archived" && (
            <Button size="sm" onClick={() => runAction(() => restoreKnowledgeItem(item.id))} disabled={isActing}>
              Restore
            </Button>
          )}
        </div>
      </div>

      {actionError && (
        <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
          {actionError}
        </div>
      )}

      {isIngestionDraftUnderReview && similarItems.length > 0 && (
        <div className="space-y-3 rounded-lg border border-warning-500/30 bg-warning-50 px-4 py-3 dark:border-warning-500/30 dark:bg-warning-500/15">
          <p className="text-sm font-medium text-warning-700 dark:text-warning-400">
            This looks similar to knowledge you already have. Merge into an existing item instead of keeping this as
            a separate one?
          </p>
          <div className="space-y-2">
            {similarItems.map((match) => (
              <div
                key={match.id}
                className="flex flex-wrap items-center justify-between gap-2 rounded-md bg-white px-3 py-2 dark:bg-white/[0.03]"
              >
                <span className="text-theme-sm text-gray-700 dark:text-gray-300">{match.title}</span>
                <Button
                  size="sm"
                  variant="outline"
                  onClick={() => handleMerge(match.id)}
                  disabled={mergingIntoId !== null}
                >
                  {mergingIntoId === match.id ? "Merging…" : "Merge into this"}
                </Button>
              </div>
            ))}
          </div>
        </div>
      )}

      {item.status === "archived" ? (
        <div className="rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-500 dark:border-gray-800 dark:bg-white/[0.02] dark:text-gray-400">
          This item is archived and read-only. Restore it above before editing its content.
        </div>
      ) : (
        <KnowledgeItemForm
          key={`${item.id}-${displayVersion?.id}-${item.status}`}
          item={item}
          version={displayVersion}
          previewRevision={previewRevision}
        />
      )}

      <VersionHistoryModal itemId={item.id} isOpen={isHistoryOpen} onClose={closeHistory} />
    </div>
  );
}
