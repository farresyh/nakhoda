"use client";

import React from "react";
import { Modal } from "@/components/ui/modal";
import Button from "@/components/ui/button/Button";

interface ConfirmDialogProps {
  isOpen: boolean;
  title: string;
  message: string;
  confirmLabel?: string;
  cancelLabel?: string;
  isConfirming?: boolean;
  onConfirm: () => void;
  onCancel: () => void;
}

/**
 * ADR-066 P3 — app Modal instead of native `window.confirm` for
 * irreversible actions, matching the app's own visual language.
 */
export default function ConfirmDialog({
  isOpen,
  title,
  message,
  confirmLabel = "Confirm",
  cancelLabel = "Cancel",
  isConfirming = false,
  onConfirm,
  onCancel,
}: ConfirmDialogProps) {
  return (
    <Modal isOpen={isOpen} onClose={onCancel} size="sm" className="p-6">
      <h4 className="mb-3 text-lg font-medium text-gray-800 dark:text-white/90">{title}</h4>
      <p className="mb-5 text-sm text-gray-500 dark:text-gray-400">{message}</p>
      <div className="flex items-center justify-end gap-3">
        <Button size="sm" variant="outline" onClick={onCancel} disabled={isConfirming}>
          {cancelLabel}
        </Button>
        <Button size="sm" onClick={onConfirm} disabled={isConfirming}>
          {isConfirming ? "Working…" : confirmLabel}
        </Button>
      </div>
    </Modal>
  );
}
