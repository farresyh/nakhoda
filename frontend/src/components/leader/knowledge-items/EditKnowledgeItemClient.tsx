"use client";

import React, { useCallback, useEffect, useState } from "react";
import KnowledgeItemForm from "./KnowledgeItemForm";
import VersionHistoryModal from "./VersionHistoryModal";
import Badge from "@/components/ui/badge/Badge";
import Button from "@/components/ui/button/Button";
import { useModal } from "@/hooks/useModal";
import {
  ApiError,
  KnowledgeItem,
  KnowledgeItemStatus,
  KnowledgeVersion,
  archiveKnowledgeItem,
  discardPendingVersion,
  getKnowledgeItem,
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
  const [item, setItem] = useState<KnowledgeItem | null>(null);
  const [pendingVersion, setPendingVersion] = useState<KnowledgeVersion | null>(null);
  const [displayVersion, setDisplayVersion] = useState<KnowledgeVersion | null>(null);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [actionError, setActionError] = useState<string | null>(null);
  const [isActing, setIsActing] = useState(false);
  const { isOpen: isHistoryOpen, openModal: openHistory, closeModal: closeHistory } = useModal();

  const load = useCallback(() => {
    return getKnowledgeItem(itemId)
      .then(({ knowledge_item, pending_version, latest_version }) => {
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

      {item.status === "archived" ? (
        <div className="rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-500 dark:border-gray-800 dark:bg-white/[0.02] dark:text-gray-400">
          This item is archived and read-only. Restore it above before editing its content.
        </div>
      ) : (
        <KnowledgeItemForm
          key={`${item.id}-${displayVersion?.id}-${item.status}`}
          item={item}
          version={displayVersion}
        />
      )}

      <VersionHistoryModal itemId={item.id} isOpen={isHistoryOpen} onClose={closeHistory} />
    </div>
  );
}
