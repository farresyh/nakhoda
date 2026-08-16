"use client";

import React, { useState } from "react";
import { Modal } from "@/components/ui/modal";
import {
  ApiError,
  FaraidCompensationSource,
  FaraidHeirResult,
  FaraidSettlement,
  FaraidSettlementInput,
  FaraidSettlementMethod,
  createFaraidSettlement,
  updateFaraidSettlement,
} from "@/lib/api";
import { X } from "lucide-react";

// docs/adr.md ADR-061 #17/#18/#19/#24 — the Takharuj settlement wizard. The
// agent (a) picks a redistribution method from the sanctioned set, (b) picks
// the compensation source (external vs estate), (c) declares which eligible
// heirs withdraw (partial or full fraction), and (d) optionally records
// compensation/contributions/designated fractions. Each method/compensation
// source carries its official source_ids (SRC-*) for the UI's source links.
//
// On submit it calls createFaraidSettlement (or updateFaraidSettlement when
// editing a DRAFT). The backend computes the exact conserved math and stores
// it; this component only sends decisions.
export default function FaraidSettlementWizard({
  isOpen,
  onClose,
  caseId,
  eligibleHeirs,
  netEstateSen,
  existing,
  onSaved,
}: {
  isOpen: boolean;
  onClose: () => void;
  caseId: number;
  // Named ELIGIBLE heirs from the case's latest snapshot result (name +
  // share display) — the participant set the settlement can reference.
  eligibleHeirs: Array<FaraidHeirResult & { name: string }>;
  netEstateSen: number | null;
  existing?: FaraidSettlement | null;
  onSaved: (s: FaraidSettlement) => void;
}) {
  const editing = existing?.status === "DRAFT";

  const [method, setMethod] = useState<FaraidSettlementMethod>(existing?.method.value ?? "PROPORTIONAL_RENORMALIZE");
  const [compensationSource, setCompensationSource] = useState<FaraidCompensationSource>(existing?.compensation_source.value ?? "EXTERNAL");
  const [withdrawals, setWithdrawals] = useState<Record<string, string>>(existing?.withdrawals ?? {});
  const [compensation, setCompensation] = useState<Record<string, string>>(
    Object.fromEntries(Object.entries(existing?.compensation ?? {}).map(([k, v]) => [k, String(v / 100)]))
  );
  const [contributions, setContributions] = useState<Record<string, string>>(
    Object.fromEntries(Object.entries(existing?.contributions ?? {}).map(([k, v]) => [k, String(v / 100)]))
  );
  const [designated, updateDesignatedState] = useState<Record<string, string>>(existing?.designated_fractions ?? {});
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const participantNames = eligibleHeirs.map((h) => h.name);

  const METHODS: Array<{ value: FaraidSettlementMethod; label: string; explanation: string; sources: string[] }> = [
    { value: "PROPORTIONAL_RENORMALIZE", label: "Seolah-olah tidak wujud (renormalize)", explanation: "Bahagian yang dilepaskan diagihkan seolah-olah waris yang menarik diri tidak wujud.", sources: ["SRC-MAIS-TAKHARUJ", "SRC-MUFTSEL-TAKHARUJ"] },
    { value: "EQUAL_SPLIT", label: "Sama rata", explanation: "Bahagian yang dilepaskan dibahagi sama rata kepada semua waris yang tinggal.", sources: ["SRC-MAIS-TAKHARUJ", "SRC-MUFTSEL-TAKHARUJ"] },
    { value: "PER_FARAID_RATIO", label: "Ikut nisbah faraid", explanation: "Bahagian yang dilepaskan dibahagi mengikut nisbah bahagian faraid setiap waris.", sources: ["SRC-MAIS-TAKHARUJ"] },
    { value: "PER_CONTRIBUTION", label: "Ikut kadar sumbangan", explanation: "Bahagian yang dilepaskan dibahagi mengikut kadar sumbangan setiap waris.", sources: ["SRC-MAIS-TAKHARUJ"] },
    { value: "DESIGNATED_RECIPIENT", label: "Penerima designate", explanation: "Bahagian yang dilepaskan diberikan kepada waris penerima yang ditetapkan.", sources: ["SRC-MAIS-TAKHARUJ", "SRC-MUFTSEL-TAKHARUJ"] },
  ];

  const COMPENSATION_SOURCES: Array<{ value: FaraidCompensationSource; label: string; explanation: string; sources: string[] }> = [
    { value: "EXTERNAL", label: "Daripada harta waris lain (luar pusaka)", explanation: "Pampasan dibayar daripada harta peribadi waris; jumlah harta pusaka tidak berkurang.", sources: ["SRC-MAIS-TAKHARUJ", "SRC-MUFTSEL-TAUDIH19"] },
    { value: "ESTATE", label: "Daripada harta pusaka", explanation: "Pampasan diambil daripada harta pusaka; jumlah berkurang dan SEMUA waris wajib bersetuju (MAIS point 6).", sources: ["SRC-MAIS-TAKHARUJ", "SRC-MUFTSEL-TAUDIH19"] },
  ];

  function formatSen(sen: number | null): string {
    if (sen === null) return "—";
    return `RM ${(sen / 100).toLocaleString("ms-MY", { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
  }

  function setWithdrawal(name: string, fraction: string) {
    setWithdrawals((prev) => {
      const next = { ...prev };
      if (!fraction) delete next[name];
      else next[name] = fraction;
      return next;
    });
  }

  function setComp(name: string, value: string) {
    setCompensation((prev) => {
      const next = { ...prev };
      if (!value) delete next[name];
      else next[name] = value;
      return next;
    });
  }

  function setContrib(name: string, value: string) {
    setContributions((prev) => {
      const next = { ...prev };
      if (!value) delete next[name];
      else next[name] = value;
      return next;
    });
  }

  function setDesignated(name: string, value: string) {
    updateDesignatedState((prev) => {
      const next = { ...prev };
      if (!value) delete next[name];
      else next[name] = value;
      return next;
    });
  }

  // Build the API payload — compensation/contributions are entered in RM and
  // converted to sen; withdrawals/designated are Rational strings.
  function buildInput(): FaraidSettlementInput {
    const toSen = (rec: Record<string, string>): Record<string, number> =>
      Object.fromEntries(Object.entries(rec).map(([k, v]) => [k, Math.round(parseFloat(v) * 100)]));

    return {
      method,
      compensation_source: compensationSource,
      withdrawals,
      compensation: Object.keys(compensation).length > 0 ? toSen(compensation) : undefined,
      contributions: Object.keys(contributions).length > 0 ? toSen(contributions) : undefined,
      designated_fractions: Object.keys(designated).length > 0 ? designated : undefined,
    };
  }

  async function handleSubmit() {
    setIsSubmitting(true);
    setError(null);
    try {
      const saved = editing
        ? await updateFaraidSettlement(existing!.id, buildInput())
        : await createFaraidSettlement(caseId, buildInput());
      onSaved(saved);
      onClose();
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Tidak dapat menyimpan settlement.");
    } finally {
      setIsSubmitting(false);
    }
  }

  return (
    <Modal isOpen={isOpen} onClose={onClose} size="lg" showCloseButton={false}>
      <div className="p-6">
        <div className="mb-4 flex items-center justify-between">
          <h4 className="text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">
            {editing ? `Kemaskini ${existing!.settlement_number}` : "Settlement Takharuj Baharu"}
          </h4>
          <button
            onClick={onClose}
            className="rounded-full p-1 text-gray-400 hover:bg-gray-100 dark:text-obsidian-on-surface-variant dark:hover:bg-obsidian-surface-container-high"
          >
            <X size={18} />
          </button>
        </div>

        <p className="mb-4 rounded-lg border border-warning-200 bg-warning-50 px-3 py-2 text-theme-xs text-warning-700 dark:border-warning-500/20 dark:bg-warning-500/10 dark:text-warning-400">
          Harta pusaka bersih: <strong>{formatSen(netEstateSen)}</strong>. Takharuj hanya sah selepas setiap waris mengetahui bahagian faraid asalnya
          (Taudih al-Hukmi #19) — semak keputusan asal sebelum meneruskan.
        </p>

        <div className="space-y-4">
          {/* Kaedah agihan */}
          <div>
            <label className="text-theme-sm font-medium text-gray-700 dark:text-obsidian-on-surface-variant">Kaedah agihan bahagian yang dilepaskan</label>
            <div className="mt-1.5 space-y-1.5">
              {METHODS.map((m) => (
                <label
                  key={m.value}
                  className={`flex cursor-pointer items-start gap-2 rounded-lg border p-2.5 transition-colors ${
                    method === m.value
                      ? "border-brand-500 bg-brand-50/50 dark:border-brand-500/40 dark:bg-brand-500/10"
                      : "border-gray-200 hover:bg-gray-50 dark:border-obsidian-outline-variant dark:hover:bg-obsidian-surface-container"
                  }`}
                >
                  <input
                    type="radio"
                    name="method"
                    checked={method === m.value}
                    onChange={() => setMethod(m.value)}
                    className="mt-0.5"
                  />
                  <span>
                    <span className="block text-theme-sm font-medium text-gray-800 dark:text-obsidian-on-surface">{m.label}</span>
                    <span className="block text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">{m.explanation}</span>
                    <span className="block text-theme-xs text-gray-400 dark:text-obsidian-on-surface-variant">{m.sources.join(", ")}</span>
                  </span>
                </label>
              ))}
            </div>
          </div>

          {/* Sumber pampasan */}
          <div>
            <label className="text-theme-sm font-medium text-gray-700 dark:text-obsidian-on-surface-variant">Sumber pampasan</label>
            <div className="mt-1.5 space-y-1.5">
              {COMPENSATION_SOURCES.map((s) => (
                <label
                  key={s.value}
                  className={`flex cursor-pointer items-start gap-2 rounded-lg border p-2.5 transition-colors ${
                    compensationSource === s.value
                      ? "border-brand-500 bg-brand-50/50 dark:border-brand-500/40 dark:bg-brand-500/10"
                      : "border-gray-200 hover:bg-gray-50 dark:border-obsidian-outline-variant dark:hover:bg-obsidian-surface-container"
                  }`}
                >
                  <input
                    type="radio"
                    name="compensation_source"
                    checked={compensationSource === s.value}
                    onChange={() => setCompensationSource(s.value)}
                    className="mt-0.5"
                  />
                  <span>
                    <span className="block text-theme-sm font-medium text-gray-800 dark:text-obsidian-on-surface">{s.label}</span>
                    <span className="block text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">{s.explanation}</span>
                    <span className="block text-theme-xs text-gray-400 dark:text-obsidian-on-surface-variant">{s.sources.join(", ")}</span>
                  </span>
                </label>
              ))}
            </div>
          </div>

          {/* Pengundur */}
          <div>
            <label className="text-theme-sm font-medium text-gray-700 dark:text-obsidian-on-surface-variant">
              Waris yang menarik diri (pecahan dilepaskan, cth. 1/1 atau 1/2)
            </label>
            <div className="mt-1.5 space-y-1.5">
              {participantNames.map((name) => (
                <div key={name} className="flex items-center gap-2">
                  <span className="w-40 shrink-0 text-theme-sm text-gray-700 dark:text-obsidian-on-surface-variant">{name}</span>
                  <input
                    value={withdrawals[name] ?? ""}
                    onChange={(e) => setWithdrawal(name, e.target.value)}
                    placeholder="—"
                    className="w-24 rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-theme-sm text-gray-800 outline-none focus:border-brand-500 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-on-surface"
                  />
                  {withdrawals[name] && compensationSource !== "EXTERNAL" && (
                    <div className="flex items-center gap-1.5">
                      <span className="text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">pampasan RM</span>
                      <input
                        value={compensation[name] ?? ""}
                        onChange={(e) => setComp(name, e.target.value)}
                        type="number"
                        min="0"
                        step="0.01"
                        placeholder="0.00"
                        className="w-28 rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-theme-sm text-gray-800 outline-none focus:border-brand-500 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-on-surface"
                      />
                    </div>
                  )}
                </div>
              ))}
            </div>
          </div>

          {/* Contributions (PER_CONTRIBUTION) */}
          {method === "PER_CONTRIBUTION" && (
            <div>
              <label className="text-theme-sm font-medium text-gray-700 dark:text-obsidian-on-surface-variant">
                Kadar sumbangan setiap waris yang tinggal (RM)
              </label>
              <div className="mt-1.5 space-y-1.5">
                {participantNames.map((name) => (
                  <div key={name} className="flex items-center gap-2">
                    <span className="w-40 shrink-0 text-theme-sm text-gray-700 dark:text-obsidian-on-surface-variant">{name}</span>
                    <input
                      value={contributions[name] ?? ""}
                      onChange={(e) => setContrib(name, e.target.value)}
                      type="number"
                      min="0"
                      step="0.01"
                      placeholder="0.00"
                      className="w-28 rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-theme-sm text-gray-800 outline-none focus:border-brand-500 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-on-surface"
                    />
                  </div>
                ))}
              </div>
            </div>
          )}

          {/* Designated fractions (DESIGNATED_RECIPIENT) */}
          {method === "DESIGNATED_RECIPIENT" && (
            <div>
              <label className="text-theme-sm font-medium text-gray-700 dark:text-obsidian-on-surface-variant">
                Pecahan bahagian yang dilepaskan kepada penerima (cth. 1/1 atau 1/2; jumlah ≤ 1)
              </label>
              <div className="mt-1.5 space-y-1.5">
                {participantNames.map((name) => (
                  <div key={name} className="flex items-center gap-2">
                    <span className="w-40 shrink-0 text-theme-sm text-gray-700 dark:text-obsidian-on-surface-variant">{name}</span>
                    <input
                      value={designated[name] ?? ""}
                      onChange={(e) => setDesignated(name, e.target.value)}
                      placeholder="—"
                      className="w-24 rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-theme-sm text-gray-800 outline-none focus:border-brand-500 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-on-surface"
                    />
                  </div>
                ))}
              </div>
            </div>
          )}

          {/* Compensation (EXTERNAL — always shown so the buy-out can be recorded) */}
          {compensationSource === "EXTERNAL" && (
            <div>
              <label className="text-theme-sm font-medium text-gray-700 dark:text-obsidian-on-surface-variant">
                Pampasan dibayar oleh waris lain (RM, luar pusaka — tidak mengurangkan harta pusaka)
              </label>
              <div className="mt-1.5 space-y-1.5">
                {participantNames.map((name) => (
                  <div key={name} className="flex items-center gap-2">
                    <span className="w-40 shrink-0 text-theme-sm text-gray-700 dark:text-obsidian-on-surface-variant">{name}</span>
                    <input
                      value={compensation[name] ?? ""}
                      onChange={(e) => setComp(name, e.target.value)}
                      type="number"
                      min="0"
                      step="0.01"
                      placeholder="0.00"
                      className="w-28 rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-theme-sm text-gray-800 outline-none focus:border-brand-500 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-on-surface"
                    />
                  </div>
                ))}
              </div>
            </div>
          )}

          {error && (
            <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-theme-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
              {error}
            </div>
          )}

          <div className="flex justify-end gap-3 pt-1">
            <button
              type="button"
              onClick={onClose}
              className="rounded-lg border border-gray-200 px-4 py-2 text-theme-sm font-medium text-gray-600 transition-colors hover:bg-gray-50 dark:border-obsidian-outline-variant dark:text-obsidian-on-surface-variant dark:hover:bg-obsidian-surface-container"
            >
              Batal
            </button>
            <button
              type="button"
              onClick={handleSubmit}
              disabled={isSubmitting || Object.keys(withdrawals).length === 0}
              className="rounded-lg bg-brand-500 px-4 py-2 text-theme-sm font-medium text-white transition-colors hover:bg-brand-600 disabled:opacity-50"
            >
              {isSubmitting ? "Menyimpan…" : editing ? "Simpan Perubahan" : "Cipta Draf Settlement"}
            </button>
          </div>
        </div>
      </div>
    </Modal>
  );
}
