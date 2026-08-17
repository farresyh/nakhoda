"use client";

import React, { useEffect, useState } from "react";
import Link from "next/link";
import { X } from "lucide-react";
import { Modal } from "@/components/ui/modal";
import { ApiError, FaraidRuleExplanation, getFaraidRuleExplanations } from "@/lib/api";

// docs/adr.md ADR-057 #5 — the "Mengapa bahagian ini?" popup. One button per
// heir (replacing the raw rule-ID expander, ADR-049 #10's old trail) that
// opens a Modal listing ALL of that heir's rules — one entry per rule, each
// showing rule ID + name + short BM explanation + a link into the existing
// /faraid/rule-source register page (ADR-054 #5). The register is fetched
// once per client session (module-level cache in api.ts) and looked up by
// rule_id, so opening the popup costs zero network.
//
// A rule_id with no entry (a very old snapshot produced by a future engine
// that emits rules this register hasn't been extended for yet) degrades to
// showing just the raw ID rather than crashing — same fail-safe as the old
// expander, but now the normal case is an actual explanation.
export default function FaraidRuleExplanationModal({
  ruleIds,
  amountLine,
  renderTrigger,
}: {
  ruleIds: string[];
  // Family-tree call site (founder request) — the node itself is the
  // trigger and shows the RM amount + share inside this same popup rather
  // than cluttering the tree node with an always-visible amount badge. List
  // view keeps its own inline amount (unaffected), so this stays optional.
  amountLine?: string;
  renderTrigger?: (onClick: () => void) => React.ReactNode;
}) {
  const [isOpen, setIsOpen] = useState(false);
  const [explanations, setExplanations] = useState<Record<string, FaraidRuleExplanation> | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (!isOpen) return;
    let cancelled = false;
    (async () => {
      try {
        const rules = await getFaraidRuleExplanations();
        if (!cancelled) {
          setExplanations(Object.fromEntries(rules.map((r) => [r.rule_id, r])));
          setError(null);
        }
      } catch (err) {
        if (!cancelled) setError(err instanceof ApiError ? err.message : "Tidak dapat memuatkan penerangan peraturan.");
      }
    })();
    return () => {
      cancelled = true;
    };
  }, [isOpen]);

  return (
    <>
      {renderTrigger ? (
        renderTrigger(() => setIsOpen(true))
      ) : (
        <button
          type="button"
          onClick={() => setIsOpen(true)}
          className="text-theme-xs font-medium text-brand-800 hover:underline dark:text-brand-500"
        >
          Mengapa bahagian ini?
        </button>
      )}
      <Modal isOpen={isOpen} onClose={() => setIsOpen(false)} size="lg" showCloseButton={false}>
        <div className="p-6">
          <div className="mb-4 flex items-center justify-between">
            <h4 className="text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">
              Mengapa bahagian ini?
            </h4>
            <button
              onClick={() => setIsOpen(false)}
              className="rounded-full p-1 text-gray-400 hover:bg-gray-100 dark:text-obsidian-on-surface-variant dark:hover:bg-obsidian-surface-container-high"
            >
              <X size={18} />
            </button>
          </div>

          {amountLine && (
            <div className="mb-4 rounded-lg border border-brand-500/30 bg-brand-50 px-3 py-2 text-theme-sm font-semibold text-brand-900 dark:border-brand-500/20 dark:bg-brand-500/10 dark:text-brand-400">
              {amountLine}
            </div>
          )}

          {error ? (
            <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
              {error}
            </div>
          ) : explanations === null ? (
            <div className="space-y-2">
              {ruleIds.map((id) => (
                <div key={id} className="h-16 animate-pulse rounded-lg border border-gray-200 dark:border-obsidian-outline-variant" />
              ))}
            </div>
          ) : (
            <div className="space-y-3">
              {ruleIds.map((ruleId) => {
                const entry = explanations[ruleId];
                return (
                  <div key={ruleId} className="rounded-lg border border-gray-200 p-3 dark:border-obsidian-outline-variant">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                      <span className="font-semibold text-gray-800 text-theme-sm dark:text-obsidian-on-surface">
                        {entry ? entry.name : ruleId}
                      </span>
                      <span className="text-theme-xs font-mono text-gray-400 dark:text-obsidian-on-surface-variant">
                        {ruleId}
                      </span>
                    </div>
                    <p className="mt-1.5 text-theme-sm text-gray-600 dark:text-obsidian-on-surface-variant">
                      {entry ? entry.explanation : "Penerangan belum tersedia untuk peraturan ini."}
                    </p>
                    {entry && entry.source_ids.length > 0 && (
                      <Link
                        href="/faraid/rule-source"
                        className="mt-2 inline-block text-theme-xs font-medium text-brand-800 hover:underline dark:text-brand-500"
                      >
                        Sumber rujukan ({entry.source_ids.length}) →
                      </Link>
                    )}
                  </div>
                );
              })}
            </div>
          )}
        </div>
      </Modal>
    </>
  );
}
