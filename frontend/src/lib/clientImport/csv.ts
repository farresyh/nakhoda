// CSV parsing for the Client Tracker bulk import (docs/adr.md ADR-083).
//
// Deliberately hand-rolled — a ~60-line RFC-4180-ish parser covers the real
// shapes agents export (quoted fields, escaped quotes, newlines inside
// quotes, UTF-8 BOM, windows-1252 Excel export, semicolon/tab dialects)
// without pulling a spreadsheet library into the bundle. The mapping preview
// is a client-side concern, so parsing happens here, not on the server.

export type ParsedCsv = {
  headers: string[];
  rows: string[][];
};

function detectDelimiter(firstLine: string): string {
  const options = [",", ";", "\t"];
  let best = ",";
  let bestCount = -1;
  for (const d of options) {
    const count = firstLine.split(d).length - 1;
    if (count > bestCount) {
      bestCount = count;
      best = d;
    }
  }
  return best;
}

export function parseCsv(text: string): string[][] {
  const firstLine = text.split(/\r?\n/, 1)[0] ?? "";
  const delimiter = detectDelimiter(firstLine);

  const rows: string[][] = [];
  let row: string[] = [];
  let field = "";
  let inQuotes = false;

  for (let i = 0; i < text.length; i++) {
    const c = text[i];
    if (inQuotes) {
      if (c === '"') {
        if (text[i + 1] === '"') {
          field += '"';
          i++;
        } else {
          inQuotes = false;
        }
      } else {
        field += c;
      }
    } else if (c === '"') {
      inQuotes = true;
    } else if (c === delimiter) {
      row.push(field);
      field = "";
    } else if (c === "\n") {
      row.push(field);
      field = "";
      rows.push(row);
      row = [];
    } else if (c !== "\r") {
      field += c;
    }
  }
  if (field !== "" || row.length > 0) {
    row.push(field);
    rows.push(row);
  }
  return rows;
}

export async function readCsvFile(file: File): Promise<ParsedCsv> {
  const bytes = new Uint8Array(await file.arrayBuffer());
  let text: string;

  if (bytes.length >= 3 && bytes[0] === 0xef && bytes[1] === 0xbb && bytes[2] === 0xbf) {
    text = new TextDecoder("utf-8").decode(bytes.subarray(3));
  } else {
    text = new TextDecoder("utf-8").decode(bytes);
    // Excel on Windows often exports "CSV" as windows-1252 (CP1252). Bytes
    // >0x7F decode as U+FFFD replacement chars under UTF-8; if any appear,
    // re-decode as CP1252 — a cheap heuristic that covers the real case
    // without sniffing every codepage.
    if (text.includes("\uFFFD")) {
      text = new TextDecoder("windows-1252").decode(bytes);
    }
  }

  const grid = parseCsv(text).filter((r) => r.some((c) => c.trim() !== ""));
  if (grid.length === 0) return { headers: [], rows: [] };

  return {
    headers: grid[0].map((h) => h.trim()),
    rows: grid.slice(1),
  };
}
