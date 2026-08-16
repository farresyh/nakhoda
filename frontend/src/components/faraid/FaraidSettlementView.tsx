"use client";

import React, { useState } from "react";
import Badge from "@/components/ui/badge/Badge";
import {
  ApiError,
  FaraidConsentRecordInput,
  FaraidSettlement,
  deleteFaraidSettlement,
  transitionFaraidSettlement,
} from "@/lib/api";

// docs/adr.md ADR-061 #16/#20/#21.4 — a single Takharuj settlement, rendered
// with PRD §21.4's three separate views (Original Faraid Entitlement /
// Settlement Adjustment / Final Agreed Distribution) plus the consent
// lifecycle: DRAFT → CONSENT_PENDING → AGREED | CANCELLED. The all-consent
// gate (MAIS point 6) is enforced by the backend; this component surfaces the
// missing names from the error and drives the transitions.
export default function FaraidSettlementView({
  settlement,
  onChanged,
}: {
  settlement: FaraidSettlement;
  onChanged: (s: FaraidSettlement) => void;
}) {
  const [consents, setConsents] = useState<FaraidConsentRecordInput[]>(
    settlement.consent_records.map((r) => ({ name: r.name, role: r.role, consented: r.consented, note: r.note }))
  );
  const [isBusy, setIsBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const result = settlement.result;
  const names = Object.keys(result.final_amount_sen);

  function formatSen(sen: number | null): string {
    if (sen === null) return "—";
    return `RM ${(sen / 100).toLocaleString("ms-MY", { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
  }

  function setConsent(name: string, consented: boolean) {
    setConsents((prev) => {
      const existing = prev.find((r) => r.name === name);
      if (existing) {
        return prev.map((r) => (r.name === name ? { ...r, consented } : r));
      }
      return [...prev, { name, role: name, consented }];
    });
  }

  async function runTransition(status: "CONSENT_PENDING" | "AGREED" | "CANCELLED") {
    setIsBusy(true);
    setError(null);
    try {
      const updated = await transitionFaraidSettlement(
        settlement.id,
        status,
        status === "CANCELLED" ? undefined : consents
      );
      setConsents(updated.consent_records.map((r) => ({ name: r.name, role: r.role, consented: r.consented, note: r.note })));
      onChanged(updated);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Tidak dapat mengemaskini status settlement.");
    } finally {
      setIsBusy(false);
    }
  }

  async function handleDelete() {
    setIsBusy(true);
    setError(null);
    try {
      await deleteFaraidSettlement(settlement.id);
      onChanged({ ...settlement, status: "CANCELLED" });
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Tidak dapat memadam settlement.");
    } finally {
      setIsBusy(false);
    }
  }

  const STATUS_LABEL: Record<FaraidSettlement["status"], string> = {
    DRAFT: "Draf",
    CONSENT_PENDING: "Menunggu Persetujuan",
    AGREED: "Dipersetujui",
    CANCELLED: "Dibatalkan",
  };

  const STATUS_COLOR: Record<FaraidSettlement["status"], "light" | "warning" | "success" | "error"> = {
    DRAFT: "light",
    CONSENT_PENDING: "warning",
    AGREED: "success",
    CANCELLED: "error",
  };

  return (
    <div className="space-y-3 rounded-lg border border-gray-200 p-3 dark:border-obsidian-outline-variant">
      <div className="flex flex-wrap items-center gap-2">
        <span className="font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">
          {settlement.settlement_number}
        </span>
        <Badge size="sm" color={STATUS_COLOR[settlement.status]}>
          {STATUS_LABEL[settlement.status]}
        </Badge>
        <span className="text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
          {settlement.method.label} · {settlement.compensation_source.label}
        </span>
        <span className="text-theme-xs text-gray-400 dark:text-obsidian-on-surface-variant">
          {settlement.method.source_ids.join(", ")} · {settlement.compensation_source.source_ids.join(", ")}
        </span>
        {settlement.status === "DRAFT" && (
          <button
            type="button"
            onClick={handleDelete}
            disabled={isBusy}
            className="ml-auto rounded-md px-2 py-1 text-theme-xs font-medium text-error-600 transition-colors hover:bg-error-50 dark:text-error-400 dark:hover:bg-error-500/10"
          >
            Padam
          </button>
        )}
      </div>

      {!result.is_conserved && (
        <div className="rounded-lg border border-error-200 bg-error-50 px-3 py-2 text-theme-xs text-error-700 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
          Amaran: konservasi wang TIDAK dipenuhi — semak semula keputusan ini.
        </div>
      )}

      {/* PRD §21.4 — three views, always separate. */}
      <div className="grid gap-3 md:grid-cols-3">
        <div className="rounded-lg border border-gray-200 p-2.5 dark:border-obsidian-outline-variant">
          <p className="mb-1.5 text-theme-xs font-semibold text-gray-500 dark:text-obsidian-on-surface-variant">
            Original Faraid Entitlement
          </p>
          <div className="space-y-1">
            {names.map((name) => (
              <div key={name} className="flex justify-between text-theme-xs">
                <span className="text-gray-700 dark:text-obsidian-on-surface-variant">{name}</span>
                <span className="font-medium text-gray-800 dark:text-obsidian-on-surface">{formatSen(result.original_amount_sen[name])}</span>
              </div>
            ))}
          </div>
        </div>
        <div className="rounded-lg border border-gray-200 p-2.5 dark:border-obsidian-outline-variant">
          <p className="mb-1.5 text-theme-xs font-semibold text-gray-500 dark:text-obsidian-on-surface-variant">
            Settlement Adjustment
          </p>
          <div className="space-y-1">
            {names.map((name) => {
              const adj = result.adjustment_sen[name];
              return (
                <div key={name} className="flex justify-between text-theme-xs">
                  <span className="text-gray-700 dark:text-obsidian-on-surface-variant">{name}</span>
                  <span className={`font-medium ${adj >= 0 ? "text-emerald-600 dark:text-emerald-400" : "text-error-600 dark:text-error-400"}`}>
                    {adj >= 0 ? "+" : "−"}{formatSen(Math.abs(adj))}
                  </span>
                </div>
              );
            })}
          </div>
        </div>
        <div className="rounded-lg border border-gray-200 p-2.5 dark:border-obsidian-outline-variant">
          <p className="mb-1.5 text-theme-xs font-semibold text-gray-500 dark:text-obsidian-on-surface-variant">
            Final Agreed Distribution
          </p>
          <div className="space-y-1">
            {names.map((name) => (
              <div key={name} className="flex justify-between text-theme-xs">
                <span className="text-gray-700 dark:text-obsidian-on-surface-variant">{name}</span>
                <span className="font-semibold text-gray-800 dark:text-obsidian-on-surface">{formatSen(result.final_amount_sen[name])}</span>
              </div>
            ))}
          </div>
        </div>
      </div>

      <p className="text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
        Konservasi: <code>{result.invariant_message}</code> · jumlah akhir ={" "}
        <strong>{formatSen(Object.values(result.final_amount_sen).reduce((a, b) => a + b, 0))}</strong>
        {settlement.compensation_source.value === "ESTATE" && (
          <> · pampasan {formatSen(result.total_compensation_sen)} diambil daripada harta pusaka</>
        )}
      </p>

      {/* Consent editor + transitions */}
      {settlement.status !== "AGREED" && settlement.status !== "CANCELLED" && (
        <div className="rounded-lg border border-gray-200 p-2.5 dark:border-obsidian-outline-variant">
          <p className="mb-1.5 text-theme-xs font-semibold text-gray-500 dark:text-obsidian-on-surface-variant">
            Rekod persetujuan (deklarasi) — ejen mengesahkan setiap pihak setuju
          </p>
          <div className="space-y-1">
            {names.map((name) => (
              <label key={name} className="flex items-center gap-2 text-theme-sm text-gray-700 dark:text-obsidian-on-surface-variant">
                <input
                  type="checkbox"
                  checked={consents.find((c) => c.name === name)?.consented ?? false}
                  onChange={(e) => setConsent(name, e.target.checked)}
                />
                {name}
              </label>
            ))}
          </div>

          {error && (
            <div className="mt-2 rounded-lg border border-error-500 bg-error-50 px-3 py-2 text-theme-xs text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
              {error}
            </div>
          )}

          <div className="mt-3 flex flex-wrap gap-2">
            {settlement.status === "DRAFT" && (
              <button
                type="button"
                onClick={() => runTransition("CONSENT_PENDING")}
                disabled={isBusy}
                className="rounded-lg bg-brand-500 px-3 py-1.5 text-theme-xs font-medium text-white transition-colors hover:bg-brand-600 disabled:opacity-50"
              >
                Hantar untuk Persetujuan
              </button>
            )}
            {settlement.status === "CONSENT_PENDING" && (
              <button
                type="button"
                onClick={() => runTransition("AGREED")}
                disabled={isBusy}
                className="rounded-lg bg-emerald-600 px-3 py-1.5 text-theme-xs font-medium text-white transition-colors hover:bg-emerald-700 disabled:opacity-50"
              >
                Muktamadkan (AGREED)
              </button>
            )}
            {(settlement.status === "DRAFT" || settlement.status === "CONSENT_PENDING") && (
              <button
                type="button"
                onClick={() => runTransition("CANCELLED")}
                disabled={isBusy}
                className="rounded-lg border border-gray-200 px-3 py-1.5 text-theme-xs font-medium text-gray-600 transition-colors hover:bg-gray-50 dark:border-obsidian-outline-variant dark:text-obsidian-on-surface-variant dark:hover:bg-obsidian-surface-container"
              >
                Batal
              </button>
            )}
          </div>
        </div>
      )}

      {settlement.status === "AGREED" && (
        <p className="text-theme-xs text-emerald-600 dark:text-emerald-400">
          ✓ Settlement dimuktamadkan — rekod kekal dan tidak boleh diubah.
        </p>
      )}
      {settlement.status === "CANCELLED" && (
        <p className="text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
          Settlement dibatalkan — rekod kekal sebagai sejarah.
        </p>
      )}
    </div>
  );
}
