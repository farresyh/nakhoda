// Client Tracker import — row classification + mode planning
// (docs/adr.md ADR-083). Client-side preview step: given the parsed sheet, the
// header→field mapping and the caller's existing records, each data row is
// classified as new / duplicate / exists-elsewhere / error, then `applyMode`
// turns the classification into the exact payload the import endpoint needs.
// The server re-derives duplicates from the DB on submit — this preview is UX,
// not an authority.

import { ClientRecord, ClientRecordInput } from "@/lib/api";
import { CLIENT_IMPORT_FIELDS, ClientImportFieldKey } from "./fields";

export type ClientImportFieldMapping = Record<number, ClientImportFieldKey | "ignore">;

export type ImportMode = "create_all" | "skip_duplicates" | "overwrite";

// "duplicate" = matches an existing record the caller can act on (created_by
// === current user), OR repeats an IC already seen earlier in this same file
// (existing is then null — there's nothing in the DB yet). "exists_elsewhere"
// = matches an existing record owned by someone else (leader view only); the
// caller may not overwrite it (ADR-077 #2), so it imports as a new row.
export type ImportRowOutcome =
  | { rowNumber: number; kind: "new"; input: ClientRecordInput }
  | { rowNumber: number; kind: "duplicate"; input: ClientRecordInput; existing: ClientRecord | null }
  | { rowNumber: number; kind: "exists_elsewhere"; input: ClientRecordInput; existing: ClientRecord }
  | { rowNumber: number; kind: "error"; reasons: string[] };

export type ImportClassification = {
  rows: ImportRowOutcome[];
  newCount: number;
  duplicateCount: number;
  existsElsewhereCount: number;
  errorCount: number;
};

export function classifyRows(
  headers: string[],
  dataRows: string[][],
  mapping: ClientImportFieldMapping,
  existing: ClientRecord[],
  currentUserId: number
): ImportClassification {
  const existingByIc = new Map<string, ClientRecord>();
  for (const r of existing) {
    if (r.ic_number && !existingByIc.has(r.ic_number.trim())) {
      existingByIc.set(r.ic_number.trim(), r);
    }
  }

  const fieldColumn = new Map<ClientImportFieldKey, number>();
  for (const [col, field] of Object.entries(mapping)) {
    if (field !== "ignore") fieldColumn.set(field as ClientImportFieldKey, Number(col));
  }

  const rows: ImportRowOutcome[] = [];
  const seenFileIc = new Map<string, number>();

  dataRows.forEach((cells, i) => {
    // Header is sheet row 1, so the first data row is sheet row 2.
    const rowNumber = i + 2;
    const input: Partial<ClientRecordInput> = {};
    const reasons: string[] = [];

    for (const field of CLIENT_IMPORT_FIELDS) {
      const col = fieldColumn.get(field.key);
      if (col === undefined) {
        if (field.required) reasons.push(`${field.label} is not mapped`);
        continue;
      }
      const res = field.toValue(cells[col] ?? "");
      if (!res.ok) {
        reasons.push(`${field.label}: ${res.reason}`);
        continue;
      }
      if (res.value !== null) (input as Record<string, unknown>)[field.key] = res.value;
    }

    if (reasons.length > 0) {
      rows.push({ rowNumber, kind: "error", reasons });
      return;
    }

    // Required fields are guaranteed present here (unmapped/missing required
    // fields pushed an error above), so the partial input is complete.
    const finalInput = input as ClientRecordInput;

    const ic = finalInput.ic_number?.trim();
    if (ic) {
      const match = existingByIc.get(ic);
      if (match) {
        if (match.created_by === currentUserId) {
          rows.push({ rowNumber, kind: "duplicate", input: finalInput, existing: match });
        } else {
          rows.push({ rowNumber, kind: "exists_elsewhere", input: finalInput, existing: match });
        }
        return;
      }
      if (seenFileIc.has(ic)) {
        rows.push({ rowNumber, kind: "duplicate", input: finalInput, existing: null });
        return;
      }
      seenFileIc.set(ic, rowNumber);
    }

    rows.push({ rowNumber, kind: "new", input: finalInput });
  });

  return {
    rows,
    newCount: rows.filter((r) => r.kind === "new").length,
    duplicateCount: rows.filter((r) => r.kind === "duplicate").length,
    existsElsewhereCount: rows.filter((r) => r.kind === "exists_elsewhere").length,
    errorCount: rows.filter((r) => r.kind === "error").length,
  };
}

export type ImportPlan = {
  create: ClientRecordInput[];
  update: { id: number; input: ClientRecordInput }[];
  duplicatesSkipped: number;
  skipped: { rowNumber: number; reasons: string[] }[];
};

export function applyMode(classification: ImportClassification, mode: ImportMode): ImportPlan {
  const plan: ImportPlan = { create: [], update: [], duplicatesSkipped: 0, skipped: [] };

  if (mode === "create_all") {
    for (const row of classification.rows) {
      if (row.kind === "error") {
        plan.skipped.push({ rowNumber: row.rowNumber, reasons: row.reasons });
      } else {
        plan.create.push(row.input);
      }
    }
    return plan;
  }

  // skip_duplicates / overwrite both need to know which ICs are already
  // queued, so within-file repeats resolve deterministically (skip mode drops
  // the later row; overwrite mode lets the later row win — "last one in the
  // sheet wins").
  const byIc = new Map<string, { updateId?: number; index: number }>();

  const pushCreate = (input: ClientRecordInput) => {
    const ic = input.ic_number?.trim();
    if (ic) byIc.set(ic, { index: plan.create.push(input) - 1 });
    else plan.create.push(input);
  };

  const overwriteSlot = (ic: string, input: ClientRecordInput, updateId?: number) => {
    const slot = byIc.get(ic);
    if (slot && slot.updateId !== undefined) {
      plan.update[slot.index] = { id: slot.updateId, input };
    } else if (slot) {
      plan.create[slot.index] = input;
    } else {
      const id = updateId;
      if (id !== undefined) byIc.set(ic, { updateId: id, index: plan.update.push({ id, input }) - 1 });
      else byIc.set(ic, { index: plan.create.push(input) - 1 });
    }
  };

  for (const row of classification.rows) {
    if (row.kind === "error") {
      plan.skipped.push({ rowNumber: row.rowNumber, reasons: row.reasons });
      continue;
    }

    const ic = row.input.ic_number?.trim() ?? "";

    if (row.kind === "duplicate") {
      if (mode === "skip_duplicates") {
        plan.duplicatesSkipped++;
        continue;
      }
      overwriteSlot(ic, row.input, row.existing ? row.existing.id : undefined);
      continue;
    }

    if (row.kind === "exists_elsewhere") {
      pushCreate(row.input);
      continue;
    }

    // kind === "new" — only reachable when ic isn't already in `byIc` (the
    // classifier marks repeats as within-file duplicates), so plain append.
    pushCreate(row.input);
  }

  return plan;
}
