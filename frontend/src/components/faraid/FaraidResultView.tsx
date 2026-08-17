"use client";

import React, { useState } from "react";
import Badge from "@/components/ui/badge/Badge";
import FaraidFamilyTree from "./FaraidFamilyTree";
import FaraidRuleExplanationModal from "./FaraidRuleExplanationModal";
import { FARAID_HEIR_TYPE_LABELS, FaraidCalculationResult, FaraidCaseHeirRow, FaraidDeceasedGender, FaraidHeirResult } from "@/lib/api";
import { formatSen } from "@/lib/faraid/format";
import { splitHeirsForDisplay } from "@/lib/faraid/splitHeirsForDisplay";

// PRD §28.5's disclaimer text (ADR-049 #3 — internal/beta, real Syariah
// sign-off deferred). Always rendered, regardless of result status — the
// one thing that is NEVER conditional on this page.
const DISCLAIMER_TEXT =
  "Kalkulator ini adalah alat bantu ANGGARAN sahaja dan BUKAN pengesahan hukum faraid rasmi. Ia belum disahkan oleh badan Syariah bertauliah. Sila rujuk Mahkamah Syariah, pegawai agama, atau peguam faraid bertauliah sebelum membuat sebarang keputusan pembahagian harta pusaka sebenar.";

// docs/adr.md ADR-053 — founder-approved internal-use posture: no external
// Syariah sign-off is expected before this tool is used internally, but
// every result requires the agent to double-verify manually before it
// reaches a client/family. Rendered as its own (more emphatic) banner,
// distinct from the PRD's own general disclaimer above.
const AGENT_VERIFICATION_NOTICE =
  "PENGGUNAAN DALAMAN SAHAJA: Ejen WAJIB semak dan sahkan pengiraan ini secara manual sebelum digunakan bersama klien. Sistem ini belum melalui semakan badan Syariah bertauliah — tanggungjawab pengesahan akhir terletak pada ejen.";

const STATUS_LABEL: Record<FaraidCalculationResult["status"], string> = {
  INPUT_ERROR: "Input Tidak Sah",
  CALCULATED: "Dikira",
  REVIEW_REQUIRED: "Perlu Semakan Manual",
  UNSUPPORTED_CASE: "Kes Belum Disokong",
};

const STATUS_COLOR: Record<FaraidCalculationResult["status"], "success" | "warning" | "error"> = {
  INPUT_ERROR: "error",
  CALCULATED: "success",
  REVIEW_REQUIRED: "warning",
  UNSUPPORTED_CASE: "warning",
};

function HeirRow({ heir, netEstateSen, indexLabel }: { heir: FaraidHeirResult; netEstateSen: number | null; indexLabel: string | null }) {
  const disqualified = heir.status === "DISQUALIFIED";
  const blocked = heir.status === "BLOCKED" || disqualified;
  const amount = heir.amount_sen !== null ? formatSen(heir.amount_sen) : null;

  return (
    <div className="rounded-lg border border-gray-200 p-3 dark:border-obsidian-outline-variant">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <span className="font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">
            {/* docs/adr.md ADR-060 #11 — per-individual results show the
                person's name first; quick mode stays grouped by type, split
                per individual (#1/#2/...) when there's more than one. */}
            {heir.name ? `${heir.name} (` : ""}
            {FARAID_HEIR_TYPE_LABELS[heir.heir_type]}
            {indexLabel ? ` ${indexLabel}` : ""}
            {heir.name ? ")" : ""}
          </span>
          {blocked && heir.blocked_by && (
            <span className="ml-2 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
              — terdinding oleh {FARAID_HEIR_TYPE_LABELS[heir.blocked_by]}
            </span>
          )}
        </div>
        <div className="flex items-center gap-2">
          {!blocked && heir.final_share && (
            <>
              <span className="font-semibold text-gray-800 text-theme-sm dark:text-obsidian-on-surface">
                {heir.final_share.display}
              </span>
              <span className="text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                ({heir.final_share.percentage}%)
              </span>
              {netEstateSen !== null && amount && (
                <Badge size="sm" color="light">{amount}</Badge>
              )}
            </>
          )}
          <Badge size="sm" color={blocked ? "error" : "success"}>
            {disqualified ? "Halangan Pusaka" : blocked ? "Terdinding" : "Layak"}
          </Badge>
        </div>
      </div>
      {heir.rule_ids.length > 0 && (
        <div className="mt-2">
          {/* docs/adr.md ADR-057 #5 — popup replacing the raw rule-ID trail
              (ADR-049 #10's expander). One button, all of this heir's rules
              listed inside. */}
          <FaraidRuleExplanationModal ruleIds={heir.rule_ids} />
        </div>
      )}
    </div>
  );
}

/**
 * docs/adr.md ADR-049 #10 + ADR-057 — the "why" behind each heir's share is
 * the rule-explanation popup (FaraidRuleExplanationModal, ADR-057),
 * superseding the raw rule-ID trail for explanations (ADR-057 #9). No
 * Knowledge Centre content this release. blockedHeirs are always rendered,
 * never hidden (PRD's explicit rule) — this is the one screen in the whole
 * app where a "blocked/zero" row is exactly as important to show as an
 * eligible one.
 */
export default function FaraidResultView({
  result,
  netEstateStatus,
  deceasedGender,
  caseHeirs,
  mode,
}: {
  result: FaraidCalculationResult;
  // docs/adr.md ADR-050 #6 — case-level field, not part of the engine's own
  // CalculationResult, so it's passed separately by callers that have it
  // (the estate wizard, case detail). Undefined for 1A (no estate module).
  netEstateStatus?: "unresolved" | "final";
  // docs/adr.md ADR-056 #2 — the family-tree toggle renders a "Si Mati" node
  // whose gender label comes from the case, not from the engine result (which
  // doesn't carry it). Optional so callers without it fall back to a neutral
  // label.
  deceasedGender?: FaraidDeceasedGender;
  // Raw input rows (with `count`) + case mode — lets quick-mode grouped
  // entries (e.g. 3 daughters sharing one result row) split per individual
  // for display. Optional so callers without case context (e.g. a bare
  // preview) degrade to the old grouped rendering.
  caseHeirs?: FaraidCaseHeirRow[];
  mode?: "quick" | "named";
}) {
  const allHeirs = splitHeirsForDisplay([...result.heirs, ...result.blocked_heirs], caseHeirs, mode);
  // docs/adr.md ADR-056 #2 — the tree is a toggle *alongside* the flat list,
  // never a replacement; flat list stays the default view.
  const [view, setView] = useState<"list" | "tree">("list");

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center gap-3">
        <Badge color={STATUS_COLOR[result.status]}>{STATUS_LABEL[result.status]}</Badge>
        {result.case_flags.map((flag) => (
          <Badge key={flag} size="sm" color="info">{flag}</Badge>
        ))}
        {result.profile && (
          <span className="text-theme-xs text-gray-400 dark:text-obsidian-on-surface-variant">
            {result.profile} · v{result.profile_version}
          </span>
        )}
      </div>

      <div className="rounded-lg border border-warning-200 bg-warning-50 px-4 py-3 text-theme-xs font-medium text-warning-700 dark:border-warning-500/20 dark:bg-warning-500/10 dark:text-warning-400">
        {DISCLAIMER_TEXT}
      </div>

      <div className="rounded-lg border border-error-200 bg-error-50 px-4 py-3 text-theme-xs font-semibold text-error-700 dark:border-error-500/20 dark:bg-error-500/10 dark:text-error-400">
        {AGENT_VERIFICATION_NOTICE}
      </div>

      {netEstateStatus === "unresolved" && (
        <div className="rounded-lg border border-warning-200 bg-warning-50 px-4 py-3 text-theme-sm text-warning-700 dark:border-warning-500/20 dark:bg-warning-500/10 dark:text-warning-400">
          Jumlah RM ditahan — ada fakta kewangan (aset/hutang/wasiat) belum disahkan. Pecahan waris di bawah tetap sah;
          kunci semula kes ini selepas semua fakta disahkan untuk dapatkan jumlah RM.
        </div>
      )}

      {result.warnings.length > 0 && (
        <div className="rounded-lg border border-error-200 bg-error-50 px-4 py-3 text-theme-sm text-error-700 dark:border-error-500/20 dark:bg-error-500/10 dark:text-error-400">
          <ul className="list-inside list-disc space-y-1">
            {result.warnings.map((w, i) => (
              <li key={i}>{w}</li>
            ))}
          </ul>
        </div>
      )}

      {allHeirs.length > 0 && (
        <div className="space-y-2">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <h4 className="font-semibold text-gray-800 text-theme-sm dark:text-obsidian-on-surface">Waris</h4>
            <div className="inline-flex rounded-lg bg-gray-100 p-0.5 dark:bg-obsidian-surface-container">
              <button
                type="button"
                onClick={() => setView("list")}
                className={`rounded-md px-3 py-1.5 text-theme-xs font-bold transition-colors ${
                  view === "list"
                    ? "bg-white text-brand-800 shadow-sm dark:bg-obsidian-surface-container-high dark:text-brand-400"
                    : "text-gray-500 hover:text-gray-700 dark:text-obsidian-on-surface-variant dark:hover:text-obsidian-on-surface"
                }`}
              >
                Senarai
              </button>
              <button
                type="button"
                onClick={() => setView("tree")}
                className={`rounded-md px-3 py-1.5 text-theme-xs font-bold transition-colors ${
                  view === "tree"
                    ? "bg-white text-brand-800 shadow-sm dark:bg-obsidian-surface-container-high dark:text-brand-400"
                    : "text-gray-500 hover:text-gray-700 dark:text-obsidian-on-surface-variant dark:hover:text-obsidian-on-surface"
                }`}
              >
                Pokok Keluarga
              </button>
            </div>
          </div>
          {view === "list" ? (
            <div className="space-y-2">
              {allHeirs.map(({ heir, indexLabel }, i) => (
                <HeirRow key={`${heir.heir_type}-${i}`} heir={heir} indexLabel={indexLabel} netEstateSen={result.net_estate_sen} />
              ))}
            </div>
          ) : (
            <div className="rounded-lg border border-gray-200 bg-white dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
              <FaraidFamilyTree deceasedGender={deceasedGender} result={result} caseHeirs={caseHeirs} mode={mode} />
            </div>
          )}
        </div>
      )}

      {result.residue_recipient && result.residue_share && (
        <div className="rounded-lg border border-gray-200 p-3 dark:border-obsidian-outline-variant">
          <span className="font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">
            Baki (Residue) → {result.residue_recipient === "BAITULMAL" ? "Baitulmal" : result.residue_recipient}
          </span>
          <span className="ml-2 text-theme-sm text-gray-600 dark:text-obsidian-on-surface-variant">
            {result.residue_share.display} ({result.residue_share.percentage}%)
          </span>
        </div>
      )}
    </div>
  );
}
