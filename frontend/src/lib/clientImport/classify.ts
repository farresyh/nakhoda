// Client Tracker import — row classification + mode planning
// (docs/adr.md ADR-083). Client-side preview step: given the parsed sheet, the
// header→field mapping and the caller's existing records, each data row is
// classified as new / duplicate / exists-elsewhere / error, then `applyMode`
// turns the classification into the exact payload the import endpoint needs.
// The server re-derives duplicates from the DB on submit — this preview is UX,
// not an authority.

import type { ClientImportIdentity, ClientRecordInput } from "@/lib/api/clients";
import { CLIENT_IMPORT_FIELDS, ClientImportFieldKey } from "./fields";

export type ClientImportFieldMapping = Record<number, ClientImportFieldKey | "ignore">;

export type ImportMode = "create_all" | "skip_duplicates" | "overwrite";

// "duplicate" = matches an existing record the caller can act on (created_by
// === current user), OR repeats an IC already seen earlier in this same file
// (existing is then null — there's nothing in the DB yet). "exists_elsewhere"
// = matches an existing record owned by someone else (leader view only); the
// caller may not overwrite it (ADR-077 #2), so it imports as a new row.
export type ImportRowOutcome =
  | { rowNumber: number; kind: "new"; input: ClientRecordInput; warnings?: string[] }
  | { rowNumber: number; kind: "duplicate"; input: ClientRecordInput; existing: ClientImportIdentity | null; warnings?: string[] }
  | { rowNumber: number; kind: "exists_elsewhere"; input: ClientRecordInput; existing: ClientImportIdentity; warnings?: string[] }
  | { rowNumber: number; kind: "error"; reasons: string[] };

export type ImportClassification = {
  rows: ImportRowOutcome[];
  newCount: number;
  duplicateCount: number;
  existsElsewhereCount: number;
  errorCount: number;
  warningCount: number;
};

function mappedColumns(mapping: ClientImportFieldMapping): Map<ClientImportFieldKey, number> {
  const columns = new Map<ClientImportFieldKey, number>();
  for (const [column, field] of Object.entries(mapping)) {
    if (field !== "ignore") columns.set(field, Number(column));
  }
  return columns;
}

export function importIdentityColumn(mapping: ClientImportFieldMapping): number | undefined {
  return mappedColumns(mapping).get("ic_number");
}

export function collectImportIdentifiers(dataRows: string[][], identityColumn: number | undefined): string[] {
  if (identityColumn === undefined) return [];
  return [...new Set(dataRows.map((row) => (row[identityColumn] ?? "").trim())
    // ClientRecord's save/import validator allows at most 20 characters.
    .filter((id) => id !== "" && [...id].length <= 20))];
}

export function classifyRows(
  headers: string[],
  dataRows: string[][],
  mapping: ClientImportFieldMapping,
  existing: ClientImportIdentity[],
  currentUserId: number,
  customValueMappings?: Record<string, Record<string, unknown>>
): ImportClassification {
  const existingByIc = new Map<string, ClientImportIdentity>();
  for (const r of existing) {
    if (r.ic_number && !existingByIc.has(r.ic_number.trim())) {
      existingByIc.set(r.ic_number.trim(), r);
    }
  }

  const fieldColumn = mappedColumns(mapping);

  const rows: ImportRowOutcome[] = [];
  const seenFileIc = new Map<string, number>();

  dataRows.forEach((cells, i) => {
    // Header is sheet row 1, so the first data row is sheet row 2.
    const rowNumber = i + 2;
    const input: Partial<ClientRecordInput> = {};
    const fatalReasons: string[] = [];
    const warnings: string[] = [];

    for (const field of CLIENT_IMPORT_FIELDS) {
      const col = fieldColumn.get(field.key);
      if (col === undefined) {
        if (field.required) fatalReasons.push(`${field.label} is not mapped`);
        continue;
      }
      const cellVal = cells[col] ?? "";
      const fieldCustomMap = customValueMappings ? customValueMappings[field.key] : undefined;
      const res = field.toValue(cellVal, fieldCustomMap);
      if (!res.ok) {
        if (field.required) {
          fatalReasons.push(`${field.label}: ${res.reason}`);
        } else if (cellVal.trim() !== "") {
          // docs/adr.md ADR-088: Soft validation — an unrecognized optional field
          // does NOT drop the client record. Set to null and issue a warning.
          warnings.push(`${field.label}: "${cellVal.trim()}" not recognized (left empty)`);
        }
        continue;
      }
      if (res.value !== null) (input as Record<string, unknown>)[field.key] = res.value;
    }

    if (fatalReasons.length > 0) {
      rows.push({ rowNumber, kind: "error", reasons: fatalReasons });
      return;
    }

    // Required fields are guaranteed present here (unmapped/missing required
    // fields pushed a fatal error above), so the partial input is complete.
    const finalInput = input as ClientRecordInput;
    const rowWarnings = warnings.length > 0 ? warnings : undefined;

    const ic = finalInput.ic_number?.trim();
    if (ic) {
      const match = existingByIc.get(ic);
      if (match) {
        if (match.created_by === currentUserId) {
          rows.push({ rowNumber, kind: "duplicate", input: finalInput, existing: match, warnings: rowWarnings });
        } else {
          rows.push({ rowNumber, kind: "exists_elsewhere", input: finalInput, existing: match, warnings: rowWarnings });
        }
        return;
      }
      if (seenFileIc.has(ic)) {
        rows.push({ rowNumber, kind: "duplicate", input: finalInput, existing: null, warnings: rowWarnings });
        return;
      }
      seenFileIc.set(ic, rowNumber);
    }

    rows.push({ rowNumber, kind: "new", input: finalInput, warnings: rowWarnings });
  });

  return {
    rows,
    newCount: rows.filter((r) => r.kind === "new").length,
    duplicateCount: rows.filter((r) => r.kind === "duplicate").length,
    existsElsewhereCount: rows.filter((r) => r.kind === "exists_elsewhere").length,
    errorCount: rows.filter((r) => r.kind === "error").length,
    warningCount: rows.filter((r) => r.kind !== "error" && !!r.warnings && r.warnings.length > 0).length,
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
