"use client";

import React from "react";
import { Modal } from "@/components/ui/modal";
import AgentPreview from "./AgentPreview";
import DraftQuestionTest, { type DraftTarget } from "./DraftQuestionTest";

export default function PreviewModal({
  isOpen,
  draftTarget,
  onClose,
  title,
  approvedContent,
  questionVariations,
  customerResponseExample,
}: {
  isOpen: boolean;
  draftTarget: DraftTarget | null;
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
      {isOpen && (draftTarget
        ? <DraftQuestionTest key={draftTarget.revision} target={draftTarget} />
        : <p className="mb-4 text-sm text-gray-600 dark:text-obsidian-on-surface-variant">You can review the fields below. To test an AI answer, save an unpublished draft and reopen it. Do not publish it.</p>)}
      <h5 className="mb-2 font-medium">Review fields</h5>
      <AgentPreview
        approvedContent={approvedContent}
        questionVariations={questionVariations}
        customerResponseExample={customerResponseExample}
      />
    </Modal>
  );
}
