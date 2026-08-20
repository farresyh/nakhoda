"use client";

import { useState } from "react";
import Badge from "@/components/ui/badge/Badge";
import Button from "@/components/ui/button/Button";
import ConfirmDialog from "@/components/common/ConfirmDialog";
import IconActionButton from "@/components/common/IconActionButton";
import { TrashBinIcon } from "@/icons";
import { Conversation, deleteConversation } from "@/lib/api";

function timeAgo(isoDate: string): string {
  const seconds = Math.floor((Date.now() - new Date(isoDate).getTime()) / 1000);
  if (seconds < 60) return "just now";
  const minutes = Math.floor(seconds / 60);
  if (minutes < 60) return `${minutes} min ago`;
  const hours = Math.floor(minutes / 60);
  if (hours < 24) return `${hours} hr ago`;
  const days = Math.floor(hours / 24);
  return `${days} day${days === 1 ? "" : "s"} ago`;
}

/**
 * docs/adr.md ADR-074 #9 — simple cards, deliberately not the app-wide
 * `DataTableContainer` list-manager pattern (ADR-066/067): this is a
 * leader's own short list of their own sessions, not an admin CRUD table
 * over another org's data, so a full table is more machinery than the
 * scope warrants.
 */
export default function PendingBuilderSessions({
  sessions,
  onResume,
  onStartNew,
  onDeleted,
}: {
  sessions: Conversation[];
  onResume: (id: number) => void;
  onStartNew: () => void;
  onDeleted: (id: number) => void;
}) {
  const [confirmDelete, setConfirmDelete] = useState<Conversation | null>(null);
  const [isDeleting, setIsDeleting] = useState(false);

  async function handleDelete() {
    if (!confirmDelete) return;
    setIsDeleting(true);
    try {
      await deleteConversation(confirmDelete.id);
      onDeleted(confirmDelete.id);
    } finally {
      setIsDeleting(false);
      setConfirmDelete(null);
    }
  }

  return (
    <div className="space-y-4">
      <div className="flex items-center justify-between">
        <h4 className="text-lg font-medium text-gray-800 dark:text-white/90">Continue a Builder session</h4>
        <Button size="sm" onClick={onStartNew}>
          Start New
        </Button>
      </div>

      <div className="space-y-3">
        {sessions.map((session) => (
          <div
            key={session.id}
            className="flex items-start justify-between gap-3 rounded-lg border border-gray-200 p-4 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container-high"
          >
            <button
              type="button"
              onClick={() => onResume(session.id)}
              className="min-w-0 flex-1 text-left"
            >
              <p className="truncate text-sm font-medium text-gray-800 dark:text-obsidian-on-surface">
                {session.builder_label || "Untitled session"}
              </p>
              <div className="mt-2 flex flex-wrap items-center gap-2 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                <Badge size="sm" color={session.mode === "scenario_builder" ? "info" : "primary"}>
                  {session.mode === "scenario_builder" ? "Scenario Builder" : "Knowledge Builder"}
                </Badge>
                <span>{timeAgo(session.updated_at)}</span>
              </div>
            </button>
            <div className="flex shrink-0 items-center gap-2">
              <Button size="sm" variant="outline" onClick={() => onResume(session.id)}>
                Resume
              </Button>
              <IconActionButton
                onClick={() => setConfirmDelete(session)}
                icon={<TrashBinIcon className="size-4" />}
                label="Delete"
                tone="danger"
              />
            </div>
          </div>
        ))}
      </div>

      <ConfirmDialog
        isOpen={confirmDelete !== null}
        title="Delete session"
        message={`Delete "${confirmDelete?.builder_label || "this session"}"? This cannot be undone.`}
        confirmLabel="Delete"
        isConfirming={isDeleting}
        onConfirm={handleDelete}
        onCancel={() => setConfirmDelete(null)}
      />
    </div>
  );
}
