"use client";

import React, { useState } from "react";
import { X } from "lucide-react";
import { Modal } from "@/components/ui/modal";
import { ApiError, FaraidCase, verifyFaraidCase } from "@/lib/api";

// docs/adr.md ADR-058 — the "Sahkan" (VERIFIED_INTERNAL) action. One shared
// component used by both the leader review queue and the case detail page: a
// trigger button that opens a small modal with an optional review_note
// textarea, then calls verifyFaraidCase(). onVerified receives the updated
// case so the caller can refresh its own state (list row, detail view).
//
// Only ever rendered by the parent when the viewer is a leader AND the case
// is eligible (calculated/review_required) — the backend enforces the same
// two conditions with 403/422, so this stays just a UX affordance.
export default function FaraidVerifyModal({
  faraidCase,
  onVerified,
}: {
  faraidCase: FaraidCase;
  onVerified: (updated: FaraidCase) => void;
}) {
  const [isOpen, setIsOpen] = useState(false);
  const [note, setNote] = useState("");
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function handleVerify() {
    setIsSubmitting(true);
    setError(null);
    try {
      const updated = await verifyFaraidCase(faraidCase.id, note.trim() || null);
      onVerified(updated);
      setIsOpen(false);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Tidak dapat mengesahkan kes ini.");
    } finally {
      setIsSubmitting(false);
    }
  }

  return (
    <>
      <button
        type="button"
        onClick={() => setIsOpen(true)}
        className="rounded-lg bg-brand-500 px-3 py-1.5 text-theme-xs font-medium text-white transition-colors hover:bg-brand-600 disabled:opacity-50"
      >
        Sahkan
      </button>
      <Modal isOpen={isOpen} onClose={() => setIsOpen(false)} size="sm" showCloseButton={false}>
        <div className="p-6">
          <div className="mb-4 flex items-center justify-between">
            <h4 className="text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">Sahkan kes {faraidCase.case_number}</h4>
            <button
              onClick={() => setIsOpen(false)}
              className="rounded-full p-1 text-gray-400 hover:bg-gray-100 dark:text-obsidian-on-surface-variant dark:hover:bg-obsidian-surface-container-high"
            >
              <X size={18} />
            </button>
          </div>

          <p className="text-theme-sm text-gray-600 dark:text-obsidian-on-surface-variant">
            Pengesahan menandakan kes ini sebagai &quot;Disahkan&quot; (VERIFIED_INTERNAL) — anda bertanggungjawab atas semakan ini.
          </p>

          <label className="mt-4 block text-theme-sm font-medium text-gray-700 dark:text-obsidian-on-surface-variant">
            Nota semakan <span className="font-normal">(opsyenal)</span>
            <textarea
              value={note}
              onChange={(e) => setNote(e.target.value)}
              rows={3}
              maxLength={2000}
              placeholder="Contoh: Pecahan disemak lawan sumber SRC-MAIS-WARIS-FARDU."
              className="mt-1.5 w-full rounded-lg border border-gray-200 bg-white px-3 py-2.5 text-theme-sm text-gray-800 outline-none transition-colors focus:border-brand-500 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-on-surface"
            />
          </label>

          {error && (
            <div className="mt-3 rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
              {error}
            </div>
          )}

          <div className="mt-5 flex justify-end gap-3">
            <button
              type="button"
              onClick={() => setIsOpen(false)}
              className="rounded-lg border border-gray-200 px-4 py-2 text-theme-sm font-medium text-gray-600 transition-colors hover:bg-gray-50 dark:border-obsidian-outline-variant dark:text-obsidian-on-surface-variant dark:hover:bg-obsidian-surface-container"
            >
              Batal
            </button>
            <button
              type="button"
              onClick={handleVerify}
              disabled={isSubmitting}
              className="rounded-lg bg-brand-500 px-4 py-2 text-theme-sm font-medium text-white transition-colors hover:bg-brand-600 disabled:opacity-50"
            >
              {isSubmitting ? "Mengesahkan..." : "Sahkan kes"}
            </button>
          </div>
        </div>
      </Modal>
    </>
  );
}
