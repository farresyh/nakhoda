"use client";

import React, { useCallback, useEffect, useMemo, useState } from "react";
import { useDropzone } from "react-dropzone";
import Button from "@/components/ui/button/Button";
import Badge from "@/components/ui/badge/Badge";
import { Modal } from "@/components/ui/modal";
import { useAuth } from "@/context/AuthContext";
import {
  ApiError,
  ClientRecord,
  ClientRecordImportResult,
  importClientRecords,
  listClientRecords,
} from "@/lib/api";
import { ParsedCsv, readCsvFile } from "@/lib/clientImport/csv";
import { CLIENT_IMPORT_FIELD_OPTIONS, ClientImportFieldKey, suggestField } from "@/lib/clientImport/fields";
import {
  applyMode,
  classifyRows,
  ClientImportFieldMapping,
  ImportClassification,
  ImportMode,
  ImportPlan,
} from "@/lib/clientImport/classify";

// docs/adr.md ADR-083 — bulk CSV import with a header-mapping + preview step.
// Headers are paired by NAME (never position) via the field registry in
// src/lib/clientImport/fields.ts; unrecognised headers default to "Ignore"
// and can be mapped manually. Every row is classified (new / duplicate /
// owned-by-someone-else / error) against the caller's existing records, and
// the user picks how duplicates behave before anything is submitted. UI text
// is English-only (founder decision, 2026-08-26): language sync with the
// org settings is explicitly out of scope for now.

const MODE_OPTIONS: { value: ImportMode; label: string; hint: string }[] = [
  { value: "create_all", label: "Create everything", hint: "Import all rows, including ones that match an existing record." },
  { value: "skip_duplicates", label: "Skip duplicates", hint: "Leave existing matching records unchanged." },
  { value: "overwrite", label: "Overwrite existing", hint: "Update the existing records you own with the sheet's values." },
];

const REQUIRED_FIELDS: ClientImportFieldKey[] = ["client_name", "date"];

function sampleCell(rows: string[][], col: number): string {
  for (const row of rows) {
    if ((row[col] ?? "").trim() !== "") return row[col].trim();
  }
  return "";
}

function buildAutoMapping(headers: string[]): ClientImportFieldMapping {
  const mapping: ClientImportFieldMapping = {};
  const used = new Set<ClientImportFieldKey>();
  headers.forEach((header, col) => {
    if (header.trim() === "") return;
    const field = suggestField(header);
    if (field && !used.has(field)) {
      mapping[col] = field;
      used.add(field);
    } else {
      mapping[col] = "ignore";
    }
  });
  return mapping;
}

export default function ClientImportModal({
  isOpen,
  onClose,
  onImported,
}: {
  isOpen: boolean;
  onClose: () => void;
  onImported: () => void;
}) {
  const { user } = useAuth();
  const currentUserId = user?.id ?? -1;

  const [existing, setExisting] = useState<ClientRecord[] | null>(null);
  const [parsed, setParsed] = useState<ParsedCsv | null>(null);
  const [mapping, setMapping] = useState<ClientImportFieldMapping>({});
  const [mode, setMode] = useState<ImportMode>("create_all");
  const [phase, setPhase] = useState<"pick" | "map" | "done">("pick");
  const [fileError, setFileError] = useState<string | null>(null);
  const [importing, setImporting] = useState(false);
  const [result, setResult] = useState<ClientRecordImportResult | null>(null);

  useEffect(() => {
    if (!isOpen) return;
    setExisting(null);
    setParsed(null);
    setMapping({});
    setMode("create_all");
    setPhase("pick");
    setFileError(null);
    setImporting(false);
    setResult(null);
    // Fresh comparison set for duplicate detection — unfiltered, so a search
    // or status filter active in the manager can't skew it.
    listClientRecords({})
      .then(setExisting)
      .catch(() => setExisting([]));
  }, [isOpen]);

  const onDrop = useCallback(async (files: File[]) => {
    const file = files?.[0];
    if (!file) return;
    if (!file.name.toLowerCase().endsWith(".csv")) {
      setFileError("Please choose a .csv file. Export your spreadsheet to CSV first.");
      return;
    }
    setFileError(null);
    try {
      const parsedCsv = await readCsvFile(file);
      if (parsedCsv.headers.length === 0 || parsedCsv.rows.length === 0) {
        setFileError("The file has a header but no data rows. Check it and try again.");
        return;
      }
      setParsed(parsedCsv);
      setMapping(buildAutoMapping(parsedCsv.headers));
      setPhase("map");
    } catch {
      setFileError("Could not read that file. Make sure it is a valid CSV.");
    }
  }, []);

  const { getRootProps, getInputProps, isDragActive } = useDropzone({
    onDrop,
    accept: { ".csv": [] },
    multiple: false,
    maxSize: 5 * 1024 * 1024,
  });

  const classification: ImportClassification | null = useMemo(() => {
    if (!parsed || existing === null) return null;
    return classifyRows(parsed.headers, parsed.rows, mapping, existing, currentUserId);
  }, [parsed, mapping, existing, currentUserId]);

  const plan: ImportPlan | null = useMemo(() => {
    if (!classification) return null;
    return applyMode(classification, mode);
  }, [classification, mode]);

  const mappedFields = useMemo(() => new Set(Object.values(mapping).filter((v) => v !== "ignore")), [mapping]);
  const requiredUnmapped = REQUIRED_FIELDS.filter((f) => !mappedFields.has(f));

  function setMappingColumn(col: number, value: string) {
    setMapping((prev) => ({ ...prev, [col]: value === "" ? "ignore" : (value as ClientImportFieldKey) }));
  }

  async function handleImport() {
    if (!plan || importing) return;
    setImporting(true);
    setFileError(null);
    try {
      // Server re-derives duplicates from the DB (defense-in-depth) — the
      // plan's inputs are exactly the rows to create/update, with within-file
      // duplicates already collapsed by the mode semantics.
      const records = [...plan.create, ...plan.update.map((u) => u.input)];
      const res = await importClientRecords(records, mode);
      setResult(res);
      setPhase("done");
      onImported();
    } catch (err) {
      setFileError(err instanceof ApiError ? err.message : "Import failed. Please try again.");
    } finally {
      setImporting(false);
    }
  }

  const totalRows = parsed?.rows.length ?? 0;
  const canImport =
    plan !== null &&
    requiredUnmapped.length === 0 &&
    (plan.create.length > 0 || plan.update.length > 0);

  return (
    <Modal isOpen={isOpen} onClose={onClose} className="max-w-3xl p-6">
      <h4 className="mb-5 text-lg font-medium text-gray-800 dark:text-white/90">
        {phase === "done" ? "Import Complete" : "Import Client Records"}
      </h4>

      {phase === "pick" && (
        <div className="space-y-4">
          <p className="text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
            Import client records from a CSV file. Headers are matched by name (not column position), so your
            spreadsheet&apos;s column order does not matter.
          </p>
          <div
            {...getRootProps()}
            className={`flex cursor-pointer flex-col items-center justify-center rounded-xl border border-dashed px-6 py-10 text-center transition-colors ${
              isDragActive
                ? "border-brand-500 bg-gray-100 dark:bg-gray-800"
                : "border-gray-300 bg-gray-50 hover:border-brand-500 dark:border-gray-700 dark:bg-gray-900"
            }`}
          >
            <input {...getInputProps()} />
            <span className="font-medium text-gray-800 text-theme-sm dark:text-white/90">
              {isDragActive ? "Drop the CSV here" : "Drag & drop a CSV file here"}
            </span>
            <span className="mt-1 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
              or click to browse — .csv only, up to 5 MB
            </span>
          </div>
          {fileError && (
            <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
              {fileError}
            </div>
          )}
        </div>
      )}

      {phase === "map" && parsed && (
        <div className="space-y-5">
          <div className="flex flex-wrap items-center gap-3">
            <Badge color="info">{totalRows} data rows</Badge>
            <Badge color="light">{parsed.headers.length} columns</Badge>
            <button
              type="button"
              onClick={() => {
                setParsed(null);
                setPhase("pick");
                setFileError(null);
              }}
              className="ml-auto text-theme-sm font-medium text-brand-800 hover:underline dark:text-brand-500"
            >
              Choose a different file
            </button>
          </div>

          {requiredUnmapped.length > 0 && (
            <div className="rounded-lg border border-warning-200 bg-warning-50 px-4 py-3 text-theme-sm text-warning-700 dark:border-warning-500/20 dark:bg-warning-500/10 dark:text-warning-400">
              {requiredUnmapped.map((f) => (f === "client_name" ? "Client Name" : "Date")).join(" and ")}{" "}
              {requiredUnmapped.length > 1 ? "are" : "is"} required — map a column to {requiredUnmapped.length > 1 ? "them" : "it"} to enable import.
            </div>
          )}

          <div>
            <h5 className="mb-2 text-theme-sm font-semibold uppercase tracking-wide text-gray-500 dark:text-obsidian-on-surface-variant">
              Column Mapping
            </h5>
            <div className="max-h-64 overflow-y-auto rounded-lg border border-gray-200 dark:border-obsidian-outline-variant">
              <table className="w-full text-left text-theme-sm">
                <thead className="bg-gray-50 text-theme-xs uppercase tracking-wide text-gray-500 dark:bg-obsidian-surface-container dark:text-obsidian-on-surface-variant">
                  <tr>
                    <th className="px-3 py-2 font-semibold">Sheet Column</th>
                    <th className="px-3 py-2 font-semibold">Example</th>
                    <th className="px-3 py-2 font-semibold">Import to</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-gray-100 dark:divide-obsidian-outline-variant">
                  {parsed.headers.map((header, col) => {
                    const value = mapping[col] ?? "ignore";
                    const isRequired = REQUIRED_FIELDS.includes(value as ClientImportFieldKey);
                    return (
                      <tr key={col}>
                        <td className="px-3 py-2 font-medium text-gray-800 dark:text-obsidian-on-surface">{header || `Column ${col + 1}`}</td>
                        <td className="max-w-[200px] truncate px-3 py-2 text-gray-500 dark:text-obsidian-on-surface-variant">
                          {sampleCell(parsed.rows, col) || "—"}
                        </td>
                        <td className="px-3 py-2">
                          <select
                            value={value}
                            onChange={(e) => setMappingColumn(col, e.target.value)}
                            aria-label={`Map "${header}" to field`}
                            className="h-9 w-full rounded-md border border-gray-300 bg-white px-2 text-theme-sm text-gray-700 focus:border-brand-300 focus:outline-hidden focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90"
                          >
                            <option value="">— Ignore —</option>
                            {CLIENT_IMPORT_FIELD_OPTIONS.map((opt) => (
                              <option key={opt.value} value={opt.value}>
                                {opt.label}
                                {isRequired && opt.value === value ? " (required)" : ""}
                              </option>
                            ))}
                          </select>
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          </div>

          {classification && (
            <div>
              <h5 className="mb-2 text-theme-sm font-semibold uppercase tracking-wide text-gray-500 dark:text-obsidian-on-surface-variant">
                Preview
              </h5>
              <div className="flex flex-wrap items-center gap-2">
                <Badge color="success">{classification.newCount} new</Badge>
                <Badge color="warning">{classification.duplicateCount} duplicate</Badge>
                {classification.existsElsewhereCount > 0 && (
                  <Badge color="info">{classification.existsElsewhereCount} owned by others</Badge>
                )}
                <Badge color="error">{classification.errorCount} with errors</Badge>
              </div>
              <p className="mt-2 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                With the selected option below: <strong>{plan?.create.length ?? 0} created</strong>
                {mode === "overwrite" && <span> · <strong>{plan?.update.length ?? 0} updated</strong></span>}
                {mode === "skip_duplicates" && <span> · <strong>{plan?.duplicatesSkipped ?? 0} skipped</strong></span>}
                {mode === "create_all" && <span> · duplicates imported as new rows</span>}
                <span> · {plan?.skipped.length ?? 0} row{plan && plan.skipped.length === 1 ? "" : "s"} skipped due to errors</span>
              </p>

              {classification.duplicateCount > 0 && (
                <div className="mt-3 max-h-40 overflow-y-auto rounded-lg border border-gray-200 bg-gray-50 p-3 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
                  <p className="mb-2 text-theme-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-obsidian-on-surface-variant">
                    Matching existing records
                  </p>
                  <ul className="space-y-1 text-theme-sm text-gray-700 dark:text-obsidian-on-surface-variant">
                    {classification.rows
                      .filter((r): r is Extract<typeof r, { kind: "duplicate" }> => r.kind === "duplicate")
                      .slice(0, 10)
                      .map((r) => (
                        <li key={r.rowNumber}>
                          Row {r.rowNumber}: {r.input.client_name ?? "(no name)"} →{" "}
                          {r.existing
                            ? `matches "${r.existing.client_name}"${r.existing.ic_number ? ` (IC ${r.existing.ic_number})` : ""}`
                            : "duplicate of an earlier row in this file"}
                        </li>
                      ))}
                  </ul>
                  {classification.duplicateCount > 10 && (
                    <p className="mt-1 text-theme-xs text-gray-400 dark:text-obsidian-on-surface-variant">
                      …and {classification.duplicateCount - 10} more
                    </p>
                  )}
                </div>
              )}

              {classification.errorCount > 0 && (
                <div className="mt-3 max-h-40 overflow-y-auto rounded-lg border border-gray-200 bg-gray-50 p-3 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
                  <p className="mb-2 text-theme-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-obsidian-on-surface-variant">
                    Rows with errors (will be skipped)
                  </p>
                  <ul className="space-y-1 text-theme-sm text-error-600 dark:text-error-400">
                    {classification.rows
                      .filter((r): r is Extract<typeof r, { kind: "error" }> => r.kind === "error")
                      .slice(0, 10)
                      .map((r) => (
                        <li key={r.rowNumber}>
                          Row {r.rowNumber}: {r.reasons.join("; ")}
                        </li>
                      ))}
                  </ul>
                  {classification.errorCount > 10 && (
                    <p className="mt-1 text-theme-xs text-gray-400 dark:text-obsidian-on-surface-variant">
                      …and {classification.errorCount - 10} more
                    </p>
                  )}
                </div>
              )}
            </div>
          )}

          <div>
            <h5 className="mb-2 text-theme-sm font-semibold uppercase tracking-wide text-gray-500 dark:text-obsidian-on-surface-variant">
              Duplicate handling
            </h5>
            <div className="space-y-2">
              {MODE_OPTIONS.map((opt) => (
                <label
                  key={opt.value}
                  className="flex cursor-pointer items-start gap-3 rounded-lg border border-gray-200 px-3 py-2.5 dark:border-obsidian-outline-variant"
                >
                  <input
                    type="radio"
                    name="import-mode"
                    value={opt.value}
                    checked={mode === opt.value}
                    onChange={() => setMode(opt.value)}
                    className="mt-0.5 h-4 w-4 accent-brand-500"
                  />
                  <span>
                    <span className="block text-theme-sm font-medium text-gray-800 dark:text-obsidian-on-surface">{opt.label}</span>
                    <span className="block text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">{opt.hint}</span>
                  </span>
                </label>
              ))}
            </div>
          </div>

          {fileError && (
            <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
              {fileError}
            </div>
          )}

          <div className="flex items-center justify-end gap-3">
            <Button size="sm" variant="outline" onClick={onClose}>
              Cancel
            </Button>
            <Button size="sm" onClick={handleImport} disabled={!canImport || importing}>
              {importing ? "Importing..." : `Import${plan ? ` ${plan.create.length + plan.update.length}` : ""} row${plan && plan.create.length + plan.update.length === 1 ? "" : "s"}`}
            </Button>
          </div>
        </div>
      )}

      {phase === "done" && result && (
        <div className="space-y-4">
          <div className="flex flex-wrap items-center gap-2">
            <Badge color="success">{result.created} created</Badge>
            {result.updated > 0 && <Badge color="info">{result.updated} updated</Badge>}
            {result.duplicates_skipped > 0 && <Badge color="warning">{result.duplicates_skipped} duplicates skipped</Badge>}
          </div>

          {result.skipped.length > 0 && (
            <div className="rounded-lg border border-gray-200 bg-gray-50 p-3 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
              <p className="mb-2 text-theme-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-obsidian-on-surface-variant">
                Rows not imported
              </p>
              <ul className="max-h-40 space-y-1 overflow-y-auto text-theme-sm text-gray-600 dark:text-obsidian-on-surface-variant">
                {result.skipped.map((s, i) => (
                  <li key={i}>
                    Row {s.row}: {s.reason}
                  </li>
                ))}
              </ul>
            </div>
          )}

          <div className="flex items-center justify-end gap-3">
            <Button size="sm" onClick={onClose}>
              Done
            </Button>
          </div>
        </div>
      )}
    </Modal>
  );
}
