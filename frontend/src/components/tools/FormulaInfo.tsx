"use client";

import React, { useState } from "react";
import { Info, X } from "lucide-react";
import { Modal } from "@/components/ui/modal";

// docs/adr.md ADR-046 follow-up — lets an agent check exactly what formula
// a calculator uses before quoting a number to a client, without leaving
// the page.
export default function FormulaInfo({ title, children }: { title: string; children: React.ReactNode }) {
  const [isOpen, setIsOpen] = useState(false);

  return (
    <>
      <button
        type="button"
        onClick={() => setIsOpen(true)}
        aria-label={`Lihat formula ${title}`}
        className="inline-flex items-center gap-1 rounded-full p-1.5 text-gray-400 hover:bg-gray-100 hover:text-brand-800 dark:text-obsidian-on-surface-variant dark:hover:text-brand-500 dark:hover:bg-obsidian-surface-container-high"
      >
        <Info size={18} />
      </button>
      <Modal isOpen={isOpen} onClose={() => setIsOpen(false)} size="md" showCloseButton={false}>
        <div className="p-6">
          <div className="mb-4 flex items-center justify-between">
            <h4 className="text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">Formula — {title}</h4>
            <button onClick={() => setIsOpen(false)} className="rounded-full p-1 text-gray-400 hover:bg-gray-100 dark:text-obsidian-on-surface-variant dark:hover:bg-obsidian-surface-container-high">
              <X size={18} />
            </button>
          </div>
          <div className="space-y-2 text-theme-sm text-gray-600 dark:text-obsidian-on-surface-variant">{children}</div>
        </div>
      </Modal>
    </>
  );
}
