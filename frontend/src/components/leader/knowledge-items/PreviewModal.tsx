"use client";

import React from "react";
import { Modal } from "@/components/ui/modal";
import AgentPreview from "./AgentPreview";

export default function PreviewModal({
  isOpen,
  onClose,
  title,
  approvedContent,
  questionVariations,
  customerResponseExample,
}: {
  isOpen: boolean;
  onClose: () => void;
  title: string;
  approvedContent: string;
  questionVariations?: string | null;
  customerResponseExample?: string | null;
}) {
  return (
    <Modal isOpen={isOpen} onClose={onClose} size="lg" className="p-6">
      <h4 className="mb-1 text-lg font-medium text-gray-800 dark:text-white/90">Preview</h4>
      <p className="mb-5 text-theme-sm text-gray-500 dark:text-gray-400">{title || "Untitled"}</p>
      <p className="mb-4 text-sm text-gray-600 dark:text-obsidian-on-surface-variant">
        Review the draft fields below. This preview does not run Knowledge Assistant or predict its answer.
      </p>
      <AgentPreview
        approvedContent={approvedContent}
        questionVariations={questionVariations}
        customerResponseExample={customerResponseExample}
      />
    </Modal>
  );
}
