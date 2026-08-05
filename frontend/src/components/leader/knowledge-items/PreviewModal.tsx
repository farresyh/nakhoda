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
    <Modal isOpen={isOpen} onClose={onClose} className="max-w-[600px] p-6">
      <h4 className="mb-1 text-lg font-medium text-gray-800 dark:text-white/90">Preview</h4>
      <p className="mb-5 text-theme-sm text-gray-500 dark:text-gray-400">{title || "Untitled"}</p>
      <AgentPreview
        approvedContent={approvedContent}
        questionVariations={questionVariations}
        customerResponseExample={customerResponseExample}
      />
    </Modal>
  );
}
