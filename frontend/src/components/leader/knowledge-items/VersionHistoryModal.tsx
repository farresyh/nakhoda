"use client";

import React, { useEffect, useState } from "react";
import { Modal } from "@/components/ui/modal";
import Badge from "@/components/ui/badge/Badge";
import Button from "@/components/ui/button/Button";
import AgentPreview from "./AgentPreview";
import {
  ApiError,
  KnowledgeVersionState,
  KnowledgeVersionWithState,
  listKnowledgeItemVersions,
} from "@/lib/api";

const STATE_BADGE: Record<KnowledgeVersionState, { label: string; color: "success" | "warning" | "light" | "info" }> = {
  current: { label: "Current (live)", color: "success" },
  pending: { label: "Pending (unpublished)", color: "warning" },
  superseded: { label: "Superseded", color: "light" },
  draft: { label: "Draft", color: "info" },
};

export default function VersionHistoryModal({
  itemId,
  isOpen,
  onClose,
}: {
  itemId: number;
  isOpen: boolean;
  onClose: () => void;
}) {
  const [versions, setVersions] = useState<KnowledgeVersionWithState[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [expandedId, setExpandedId] = useState<number | null>(null);

  useEffect(() => {
    if (!isOpen) return;
    listKnowledgeItemVersions(itemId)
      .then((data) => {
        setVersions(data);
        setError(null);
      })
      .catch((err) => setError(err instanceof ApiError ? err.message : "Unable to load version history."));
  }, [isOpen, itemId]);

  return (
    <Modal isOpen={isOpen} onClose={onClose} className="max-w-[640px] p-6">
      <h4 className="mb-5 text-lg font-medium text-gray-800 dark:text-white/90">Version History</h4>

      {error && (
        <div className="mb-4 rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
          {error}
        </div>
      )}

      <div className="max-h-[60vh] space-y-3 overflow-y-auto">
        {versions.map((version) => (
          <div key={version.id} className="rounded-lg border border-gray-200 dark:border-gray-800">
            <div className="flex items-center justify-between gap-3 px-4 py-3">
              <div className="flex items-center gap-3">
                <span className="text-theme-sm font-medium text-gray-800 dark:text-white/90">
                  Version {version.version_number}
                </span>
                <Badge size="sm" color={STATE_BADGE[version.state].color}>
                  {STATE_BADGE[version.state].label}
                </Badge>
              </div>
              <Button
                size="sm"
                variant="outline"
                onClick={() => setExpandedId(expandedId === version.id ? null : version.id)}
              >
                {expandedId === version.id ? "Hide" : "Preview"}
              </Button>
            </div>
            {expandedId === version.id && (
              <div className="border-t border-gray-100 px-4 py-4 dark:border-gray-800">
                <AgentPreview
                  approvedContent={version.approved_content}
                  questionVariations={version.question_variations}
                  customerResponseExample={version.customer_response_example}
                />
              </div>
            )}
          </div>
        ))}
      </div>
    </Modal>
  );
}
