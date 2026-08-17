"use client";

import React from "react";
import { AlertTriangle, ArrowDownRight, Ban, Info, ShieldOff, Sparkles, Users } from "lucide-react";
import Badge from "@/components/ui/badge/Badge";
import {
  FARAID_HEIR_TYPE_LABELS,
  FaraidCalculationResult,
  FaraidCaseHeirRow,
  FaraidDeceasedGender,
  FaraidHeirImpedimentInput,
  FaraidHeirResult,
  FaraidHeirType,
} from "@/lib/api";
import FaraidRuleExplanationModal from "./FaraidRuleExplanationModal";
import { formatSen } from "@/lib/faraid/format";
import { splitHeirsForDisplay } from "@/lib/faraid/splitHeirsForDisplay";

// docs/adr.md ADR-056 #3 — the faraid tree's shape is fixed and known
// (grandparents → parents/spouse → deceased → children → grandchildren,
// siblings to the side), so it's rendered with hand-built CSS/flexbox rather
// than a genealogy layout library (both researched options — react-family-tree,
// relatives-tree — were built for per-individual graphs with parent/child/spouse
// edges, a mismatch for this system's aggregate-category data). No new
// dependency per ADR-056.
const GENERATION_ROWS: Array<{ label: string; types: FaraidHeirType[] }> = [
  { label: "Datuk & Nenek", types: ["PATERNAL_GRANDFATHER", "PATERNAL_GRANDMOTHER", "MATERNAL_GRANDMOTHER"] },
  { label: "Ibu Bapa & Pasangan", types: ["FATHER", "MOTHER", "HUSBAND", "WIFE"] },
  { label: "Anak", types: ["SON", "DAUGHTER"] },
  { label: "Cucu", types: ["SONS_SON", "SONS_DAUGHTER"] },
  // "adik-beradik sebelah" (ADR-056) — siblings sit in their own band rather
  // than a generation row above/below the deceased.
  { label: "Adik-beradik si mati", types: ["FULL_BROTHER", "PATERNAL_BROTHER", "MATERNAL_BROTHER", "FULL_SISTER", "PATERNAL_SISTER", "MATERNAL_SISTER"] },
];

const ALL_GENERATION_TYPES = new Set(GENERATION_ROWS.flatMap((row) => row.types));

type HeirStatus = FaraidHeirResult["status"];

// docs/adr.md ADR-056 #4 — the tree maps the 4 real HeirStatus values onto 3
// visual groups (founder's "dapat vs tak dapat" framing): green = eligible,
// red = blocked OR disqualified (distinct icon per reason — hijab vs
// impediment), amber = review required. "Reduced" and "asabah" are NOT status
// values in the data — they're derived (originalShare vs finalShare) and a
// separate method field — so they render as small icon overlays, not extra
// colors.
const STATUS_BADGE: Record<HeirStatus, { label: string; color: "success" | "error" | "warning"; icon: React.ElementType }> = {
  ELIGIBLE: { label: "Layak", color: "success", icon: Sparkles },
  BLOCKED: { label: "Terdinding", color: "error", icon: ShieldOff },
  DISQUALIFIED: { label: "Halangan Pusaka", color: "error", icon: Ban },
  REVIEW_REQUIRED: { label: "Perlu Semakan", color: "warning", icon: AlertTriangle },
};

type TreeNode = {
  heirType: FaraidHeirType;
  count: number;
  status: HeirStatus | null;
  shareText: string | null;
  reduced: boolean;
  isAsabah: boolean;
  blockedBy: FaraidHeirType | null;
  impedimentLabel: string | null;
  // docs/adr.md ADR-060 #11 — per-individual nodes carry the person's name.
  name: string | null;
  // Quick-mode grouped entries split per individual for display (founder
  // request) — "#1"/"#2"/... when there's more than one of this type, null
  // for named-mode nodes and singletons.
  indexLabel: string | null;
  // Founder request — the node itself is clickable, opening a popup with the
  // rule explanation ("asbab") + this individual's RM amount, instead of
  // cluttering the tree with an always-visible amount badge.
  ruleIds: string[];
  amountSen: number | null;
};

function isReduced(heir: FaraidHeirResult): boolean {
  const o = heir.original_share;
  const f = heir.final_share;
  if (!o || !f) return false;
  // cross-multiply compare, no floats
  return o.numerator * f.denominator !== f.numerator * o.denominator;
}

function isAsabahMethod(method: string | null): boolean {
  return method === "FARD_PLUS_ASABAH" || (method !== null && method.startsWith("ASABAH"));
}

function buildNodes(
  heirCounts: Record<FaraidHeirType, number> | undefined,
  impedimentRows: FaraidHeirImpedimentInput[] | undefined,
  result: FaraidCalculationResult | undefined,
  caseHeirs: FaraidCaseHeirRow[] | undefined,
  mode: "quick" | "named" | undefined
): TreeNode[] {
  if (result) {
    const split = splitHeirsForDisplay([...result.heirs, ...result.blocked_heirs], caseHeirs, mode);
    return split.map(({ heir, indexLabel }) => ({
      heirType: heir.heir_type,
      count: 1,
      status: heir.status,
      shareText: heir.status === "ELIGIBLE" && heir.final_share ? heir.final_share.display : null,
      reduced: isReduced(heir),
      isAsabah: isAsabahMethod(heir.method),
      blockedBy: heir.blocked_by,
      impedimentLabel: null,
      name: heir.name,
      indexLabel,
      ruleIds: heir.rule_ids,
      amountSen: heir.amount_sen,
    }));
  }

  const nodes: TreeNode[] = [];
  for (const [type, count] of Object.entries(heirCounts ?? {}) as [FaraidHeirType, number][]) {
    if (count > 0) {
      nodes.push({ heirType: type, count, status: null, shareText: null, reduced: false, isAsabah: false, blockedBy: null, impedimentLabel: null, name: null, indexLabel: null, ruleIds: [], amountSen: null });
    }
  }
  for (const row of impedimentRows ?? []) {
    if (row.count > 0) {
      // docs/adr.md ADR-052 #5 — an impediment-declared entry is a separate
      // HeirInput row from the clean grid entry of the same type; shown here as
      // its own (neutral) node so the structure preview reflects the real list.
      nodes.push({ heirType: row.type, count: row.count, status: null, shareText: null, reduced: false, isAsabah: false, blockedBy: null, impedimentLabel: row.impediment_type, name: null, indexLabel: null, ruleIds: [], amountSen: null });
    }
  }
  return nodes;
}

function nodeTone(status: HeirStatus | null): string {
  switch (status) {
    case "ELIGIBLE":
      return "border-success-500/40 bg-success-50 dark:border-success-500/30 dark:bg-success-500/10";
    case "BLOCKED":
    case "DISQUALIFIED":
      return "border-error-500/40 bg-error-50 dark:border-error-500/30 dark:bg-error-500/10";
    case "REVIEW_REQUIRED":
      return "border-warning-500/40 bg-warning-50 dark:border-warning-500/30 dark:bg-warning-500/10";
    default:
      return "border-gray-200 bg-white dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container";
  }
}

function TreeBand({ label, nodes }: { label: string; nodes: TreeNode[] }) {
  return (
    <div className="flex w-full flex-col items-center gap-1.5">
      <span className="text-theme-xs font-medium text-gray-400 dark:text-obsidian-on-surface-variant">{label}</span>
      <div className="flex flex-wrap items-center justify-center gap-2">
        {nodes.map((node, i) => (
          <TreeNodeBox key={`${node.heirType}-${i}`} node={node} />
        ))}
      </div>
    </div>
  );
}

function TreeNodeBody({ node }: { node: TreeNode }) {
  const status = node.status;
  const badge = status ? STATUS_BADGE[status] : null;
  const BadgeIcon = badge?.icon ?? null;

  return (
    <>
      <div className="flex items-center gap-1.5">
        <span className="font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">
          {/* docs/adr.md ADR-060 #11 — named nodes show the person's name.
              Quick-mode nodes split per individual show "#1"/"#2"/... instead. */}
          {node.name ? `${node.name} (` : ""}
          {FARAID_HEIR_TYPE_LABELS[node.heirType]}
          {node.indexLabel ? ` ${node.indexLabel}` : ""}
          {node.name ? ")" : ""}
        </span>
        {node.count > 1 && (
          <span className="text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">× {node.count}</span>
        )}
        {node.ruleIds.length > 0 && (
          <Info size={12} className="text-gray-400 dark:text-obsidian-on-surface-variant" />
        )}
      </div>

      <div className="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1">
        {badge && BadgeIcon && (
          <Badge size="sm" color={badge.color} startIcon={<BadgeIcon size={12} />}>
            {badge.label}
          </Badge>
        )}
        {node.shareText && (
          <span className="font-semibold text-gray-700 text-theme-xs dark:text-obsidian-on-surface">{node.shareText}</span>
        )}
        {node.impedimentLabel && (
          <span className="text-theme-xs text-error-600 dark:text-error-400">{node.impedimentLabel}</span>
        )}
      </div>

      {node.reduced && (
        <div className="mt-1 flex items-center gap-0.5 text-theme-xs text-warning-700 dark:text-warning-400">
          <ArrowDownRight size={12} />
          Dikurangkan
        </div>
      )}
      {node.isAsabah && (
        <div className="mt-0.5 flex items-center gap-0.5 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
          <Users size={12} />
          Asabah
        </div>
      )}
      {node.blockedBy && (
        <div className="mt-0.5 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
          Terdinding oleh {FARAID_HEIR_TYPE_LABELS[node.blockedBy]}
        </div>
      )}
    </>
  );
}

/**
 * Founder request — the family tree shows the RM amount + rule explanation
 * ("asbab") behind a click rather than an always-visible badge, to keep the
 * tree readable. Reuses the same rule-explanation popup the flat list uses
 * (ADR-057), extended with an amount line (`FaraidRuleExplanationModal`'s
 * `amountLine` prop) — one register, two entry points. Nodes with no rules
 * at all (structure-mode preview, no result yet) render as a plain
 * non-interactive box.
 */
function TreeNodeBox({ node }: { node: TreeNode }) {
  const amount = node.amountSen !== null ? formatSen(node.amountSen) : null;
  const amountLine = [node.shareText, amount].filter(Boolean).join(" · ") || undefined;

  if (node.ruleIds.length === 0) {
    return (
      <div className={`shrink-0 rounded-lg border px-3 py-2 ${nodeTone(node.status)}`}>
        <TreeNodeBody node={node} />
      </div>
    );
  }

  return (
    <FaraidRuleExplanationModal
      ruleIds={node.ruleIds}
      amountLine={amountLine}
      renderTrigger={(onClick) => (
        <button
          type="button"
          onClick={onClick}
          className={`shrink-0 rounded-lg border px-3 py-2 text-left transition-shadow hover:shadow-sm ${nodeTone(node.status)}`}
        >
          <TreeNodeBody node={node} />
        </button>
      )}
    />
  );
}

function DeceasedNode({ deceasedGender }: { deceasedGender?: FaraidDeceasedGender }) {
  const label =
    deceasedGender === "MALE" ? "Si Mati (Lelaki)" : deceasedGender === "FEMALE" ? "Si Mati (Perempuan)" : "Si Mati";
  return (
    <div className="shrink-0 rounded-lg border border-brand-500/50 bg-brand-50 px-4 py-2 dark:border-brand-500/30 dark:bg-brand-500/10">
      <span className="font-semibold text-brand-900 text-theme-sm dark:text-brand-400">{label}</span>
    </div>
  );
}

function Legend() {
  return (
    <div className="flex flex-wrap items-center justify-center gap-x-4 gap-y-1 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
      <span className="flex items-center gap-1.5">
        <span className="h-2 w-2 rounded-full bg-success-500" />
        Layak
      </span>
      <span className="flex items-center gap-1.5">
        <span className="h-2 w-2 rounded-full bg-error-500" />
        Terdinding / Halangan Pusaka
      </span>
      <span className="flex items-center gap-1.5">
        <span className="h-2 w-2 rounded-full bg-warning-500" />
        Perlu Semakan
      </span>
      <span className="flex items-center gap-1">
        <ArrowDownRight size={12} />
        Dikurangkan
      </span>
      <span className="flex items-center gap-1">
        <Users size={12} />
        Asabah
      </span>
    </div>
  );
}

type Section = { kind: "band"; label: string; nodes: TreeNode[] } | { kind: "deceased" };

/**
 * docs/adr.md ADR-056 — read-only family tree preview over the aggregate
 * heir model. Two modes, one component:
 *   - structure mode (no `result`): build nodes from `heirCounts` (+ optional
 *     `impedimentRows`), no status coloring — used in the 1B wizard's Step 4
 *     Semakan before the case is calculated.
 *   - status mode (`result` given): one node per FaraidHeirResult (eligible +
 *     blocked/disqualified), colored by HeirStatus — shown as a toggle
 *     alongside the flat list on every FaraidResultView call site.
 * List mode stays the canonical input (PRD §28.3); this is presentation only.
 */
export default function FaraidFamilyTree({
  deceasedGender,
  heirCounts,
  impedimentRows,
  result,
  caseHeirs,
  mode,
}: {
  deceasedGender?: FaraidDeceasedGender;
  heirCounts?: Record<FaraidHeirType, number>;
  impedimentRows?: FaraidHeirImpedimentInput[];
  result?: FaraidCalculationResult;
  // Same purpose as FaraidResultView's props — lets quick-mode grouped
  // entries split per individual with a clickable amount+rule popup.
  caseHeirs?: FaraidCaseHeirRow[];
  mode?: "quick" | "named";
}) {
  const nodes = buildNodes(heirCounts, impedimentRows, result, caseHeirs, mode);
  if (nodes.length === 0) return null;

  // Explicit visual order: grandparents → parents/spouse → deceased → children
  // → grandchildren → siblings to the side (ADR-056). Each band only renders
  // when it actually has nodes; the deceased always renders as the anchor.
  const bandFor = (types: FaraidHeirType[]) => nodes.filter((n) => types.includes(n.heirType));

  const sections: Section[] = [];

  const [grandparents, parents, children, grandchildren, siblings] = GENERATION_ROWS;
  const pushBand = (row: { label: string; types: FaraidHeirType[] }) => {
    const rowNodes = bandFor(row.types);
    if (rowNodes.length > 0) sections.push({ kind: "band", label: row.label, nodes: rowNodes });
  };

  pushBand(grandparents);
  pushBand(parents);
  sections.push({ kind: "deceased" });
  pushBand(children);
  pushBand(grandchildren);
  pushBand(siblings);

  const leftover = nodes.filter((n) => !ALL_GENERATION_TYPES.has(n.heirType));
  if (leftover.length > 0) sections.push({ kind: "band", label: "Waris lain", nodes: leftover });

  const statusMode = Boolean(result);

  return (
    <div className="overflow-x-auto">
      <div className="mx-auto flex w-max min-w-full flex-col items-center gap-1.5 px-2 py-3">
        {sections.map((section, i) => (
          <React.Fragment key={i}>
            {i > 0 && <div className="mx-auto h-6 w-px bg-gray-300 dark:bg-obsidian-outline-variant" />}
            {section.kind === "deceased" ? (
              <DeceasedNode deceasedGender={deceasedGender} />
            ) : (
              <TreeBand label={section.label} nodes={section.nodes} />
            )}
          </React.Fragment>
        ))}
        {statusMode && <Legend />}
      </div>
    </div>
  );
}
