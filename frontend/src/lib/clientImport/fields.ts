// Client Tracker import — field registry + value normalization
// (docs/adr.md ADR-083). The core of header pairing: every importable field
// carries a set of BM/EN header aliases (matched by NAME, never position,
// since sheet column order varies) plus a normalizer that turns the raw cell
// text into the exact shape the API expects (sen integers, Y-m-d dates,
// enum values, booleans). Anything the normalizer can't parse becomes a
// row-level error the preview surfaces before anything is saved.

import { ClientRecordInput } from "@/lib/api";

export type ClientImportFieldKey = keyof ClientRecordInput;

export type NormalizedResult<T> = { ok: true; value: T } | { ok: false; reason: string };

export type ClientImportField = {
  key: ClientImportFieldKey;
  label: string;
  aliases: string[];
  required?: boolean;
  toValue: (raw: string, customMap?: Record<string, unknown>) => NormalizedResult<unknown>;
};

// Lowercase, strip everything non-alphanumeric — "Client Name", "client-name",
// "Nama *", "IC No." all collapse to the same token.
export function normalizeHeader(h: string): string {
  return h.toLowerCase().replace(/[^a-z0-9]+/g, "");
}

export function suggestField(header: string): ClientImportFieldKey | null {
  const n = normalizeHeader(header);
  if (n === "") return null;
  for (const field of CLIENT_IMPORT_FIELDS) {
    if (field.aliases.some((a) => normalizeHeader(a) === n)) return field.key;
  }
  return null;
}

function isLeapYear(y: number): boolean {
  return y % 4 === 0 && (y % 100 !== 0 || y % 400 === 0);
}

function daysInMonth(y: number, m: number): number {
  return [31, isLeapYear(y) ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31][m - 1];
}

function isValidYmd(y: number, m: number, d: number): boolean {
  return y >= 1900 && y <= 2100 && m >= 1 && m <= 12 && d >= 1 && d <= daysInMonth(y, m);
}

function fmtYmd(y: number, m: number, d: number): string {
  return `${y}-${String(m).padStart(2, "0")}-${String(d).padStart(2, "0")}`;
}

function parseDate(raw: string, customMap?: Record<string, unknown>): NormalizedResult<string | null> {
  const t = raw.trim();
  if (t === "") return { ok: true, value: null };
  if (customMap && customMap[t] !== undefined) return { ok: true, value: customMap[t] as string | null };
  // Excel serial date (days since 1899-12-30) — some system exports write
  // dates as the underlying serial number instead of text.
  if (/^\d{5}$/.test(t)) {
    const date = new Date((Number(t) - 25569) * 86400 * 1000);
    if (!Number.isNaN(date.getTime())) {
      return { ok: true, value: fmtYmd(date.getUTCFullYear(), date.getUTCMonth() + 1, date.getUTCDate()) };
    }
  }
  let m = t.match(/^(\d{4})[\/\-.](\d{1,2})[\/\-.](\d{1,2})$/);
  if (m) {
    const y = Number(m[1]);
    const mo = Number(m[2]);
    const d = Number(m[3]);
    if (isValidYmd(y, mo, d)) return { ok: true, value: fmtYmd(y, mo, d) };
  }
  // DD/MM/YYYY (Malaysian convention), also DD-MM-YYYY / DD.MM.YYYY.
  m = t.match(/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4})$/);
  if (m) {
    const d = Number(m[1]);
    const mo = Number(m[2]);
    const y = Number(m[3]);
    if (isValidYmd(y, mo, d)) return { ok: true, value: fmtYmd(y, mo, d) };
  }
  return { ok: false, reason: `"${t}" is not a valid date (use DD/MM/YYYY or YYYY-MM-DD)` };
}

function parseMoneyToSen(raw: string, customMap?: Record<string, unknown>): NormalizedResult<number | null> {
  const t = raw.trim();
  if (t === "") return { ok: true, value: null };
  if (customMap && customMap[t] !== undefined) return { ok: true, value: customMap[t] as number | null };
  const cleaned = t.replace(/[^0-9.,-]/g, "");
  if (cleaned === "") return { ok: false, reason: `"${t}" is not a valid amount` };
  let norm: string;
  if (/^\d{1,3}(,\d{3})+(\.\d+)?$/.test(cleaned)) {
    norm = cleaned.replace(/,/g, "");
  } else if (/^-?\d+([.,]\d+)?$/.test(cleaned)) {
    norm = cleaned.replace(",", ".");
  } else {
    return { ok: false, reason: `"${t}" is not a valid amount` };
  }
  const n = Number(norm);
  if (!Number.isFinite(n) || n < 0) return { ok: false, reason: `"${t}" is not a valid amount` };
  return { ok: true, value: Math.round(n * 100) };
}

function enumFromSynonyms<T extends string>(
  raw: string,
  byValue: Record<T, string[]>,
  values: readonly T[],
  customMap?: Record<string, unknown>,
): NormalizedResult<T | null> {
  const rawTrim = raw.trim();
  if (rawTrim === "") return { ok: true, value: null };
  if (customMap) {
    if (customMap[rawTrim] !== undefined) return { ok: true, value: customMap[rawTrim] as T | null };
    if (customMap[rawTrim.toLowerCase()] !== undefined) return { ok: true, value: customMap[rawTrim.toLowerCase()] as T | null };
  }
  const t = rawTrim.toLowerCase();
  if ((values as readonly string[]).includes(t)) return { ok: true, value: t as T };
  for (const value of values) {
    if ((byValue[value] ?? []).includes(t)) return { ok: true, value };
  }
  return { ok: false, reason: `"${raw}" is not a valid option` };
}

function parseCollected(raw: string, customMap?: Record<string, unknown>): NormalizedResult<1 | 2 | 3 | null> {
  const rawTrim = raw.trim();
  if (rawTrim === "") return { ok: true, value: null };
  if (customMap) {
    if (customMap[rawTrim] !== undefined) return { ok: true, value: customMap[rawTrim] as 1 | 2 | 3 | null };
    if (customMap[rawTrim.toLowerCase()] !== undefined) return { ok: true, value: customMap[rawTrim.toLowerCase()] as 1 | 2 | 3 | null };
  }
  const t = rawTrim.toLowerCase();
  if (t === "1" || t === "2" || t === "3") return { ok: true, value: Number(t) as 1 | 2 | 3 };
  if (t.includes("sebulan") || t === "1 bln" || t === "1 bulan") return { ok: true, value: 1 };
  if (t.includes("dua bulan") || t === "2 bln" || t === "2 bulan") return { ok: true, value: 2 };
  if (t.includes("tiga bulan") || t === "3 bln" || t === "3 bulan") return { ok: true, value: 3 };
  const m = t.match(/^(\d)\D/);
  if (m) {
    const n = Number(m[1]);
    if (n >= 1 && n <= 3) return { ok: true, value: n as 1 | 2 | 3 };
  }
  return { ok: false, reason: `"${raw}" is not 1, 2 or 3 months` };
}

function parseYesNo(raw: string, customMap?: Record<string, unknown>): NormalizedResult<boolean | null> {
  const rawTrim = raw.trim();
  if (rawTrim === "") return { ok: true, value: null };
  if (customMap) {
    if (customMap[rawTrim] !== undefined) return { ok: true, value: customMap[rawTrim] as boolean | null };
    if (customMap[rawTrim.toLowerCase()] !== undefined) return { ok: true, value: customMap[rawTrim.toLowerCase()] as boolean | null };
  }
  const t = rawTrim.toLowerCase();
  if (["yes", "y", "true", "1", "ya", "ada", "/", "✓", "w", "v"].includes(t)) return { ok: true, value: true };
  if (["no", "n", "false", "0", "tidak", "tak", "tiada", "x", "-", "nw"].includes(t)) return { ok: true, value: false };
  return { ok: false, reason: `"${raw}" is not yes/no` };
}

function requiredText(raw: string): NormalizedResult<string> {
  const t = raw.trim();
  if (t === "") return { ok: false, reason: "value is required" };
  return { ok: true, value: t };
}

function requiredDate(raw: string, customMap?: Record<string, unknown>): NormalizedResult<string> {
  const r = parseDate(raw, customMap);
  if (!r.ok) return r;
  if (r.value === null) return { ok: false, reason: "date is required" };
  return { ok: true, value: r.value };
}

function optionalText(raw: string): NormalizedResult<string | null> {
  const t = raw.trim();
  return { ok: true, value: t === "" ? null : t };
}

export const CLIENT_IMPORT_FIELDS: ClientImportField[] = [
  {
    key: "client_name",
    label: "Client Name",
    required: true,
    aliases: ["client name", "name", "nama", "nama pelanggan", "nama klien", "full name", "customer name", "nama penuh", "client"],
    toValue: requiredText,
  },
  {
    key: "date",
    label: "Date",
    required: true,
    aliases: ["date", "tarikh", "record date", "entry date", "tanggal", "tarikh rekod", "tarikh daftar", "tarikh masuk"],
    toValue: requiredDate,
  },
  {
    key: "ic_number",
    label: "IC Number",
    aliases: ["ic", "ic number", "ic no", "ic no.", "nric", "nric no", "no kp", "no kad pengenalan", "kad pengenalan", "mykad", "kp", "no ic", "nokp", "no. kp", "no. ic"],
    toValue: optionalText,
  },
  {
    key: "certificate_number",
    label: "Certificate Number",
    aliases: ["certificate", "certificate number", "certificate no", "cert no", "cert no.", "no sijil", "sijil", "no cert", "polisi no", "no polisi", "policy no", "policy number", "no. sijil", "no. polisi"],
    toValue: optionalText,
  },
  {
    key: "phone_number",
    label: "Phone Number",
    aliases: ["phone", "phone number", "phone no", "no phone", "no tel", "tel", "telefon", "hp", "no hp", "contact", "contact number", "mobile", "mobile number", "no. tel", "no. telefon", "no. hp"],
    toValue: optionalText,
  },
  {
    key: "payment_status",
    label: "Payment Status",
    aliases: ["payment status", "status payment", "status bayaran", "status pembayaran", "bayaran", "payment", "payment state", "keadaan bayaran", "bayar status", "status bayar"],
    toValue: (raw, customMap) =>
      enumFromSynonyms(
        raw,
        {
          done: ["done", "paid", "settled", "complete", "completed", "lunas", "bayar", "dibayar", "sudah", "sudah bayar", "yes", "ok", "cleared", "settle"],
          pending: ["pending", "unpaid", "outstanding", "belum", "belum bayar", "belum dibayar", "no", "tunggak", "tertunggak", "lewat"],
        },
        ["done", "pending"],
        customMap,
      ),
  },
  {
    key: "monthly_sen",
    label: "Monthly (RM)",
    aliases: ["monthly", "monthly premium", "premium", "premium bulanan", "monthly rm", "amount", "monthly amount", "premi", "premium bulan", "caruman", "caruman bulanan", "total premium", "amaun", "bulanan"],
    toValue: parseMoneyToSen,
  },
  {
    key: "payment_collected",
    label: "Payment Collected",
    aliases: ["payment collected", "collected", "months paid", "bulan dibayar", "dibayar", "months collected", "payment months", "bilangan bulan", "bil bulan", "bulan caruman", "jumlah bulan"],
    toValue: parseCollected,
  },
  {
    key: "payment_method",
    label: "Payment Method",
    aliases: ["payment method", "method", "cara bayaran", "kaedah bayaran", "payment mode", "cara potongan", "potongan", "mod bayaran", "saluran bayaran", "mode of payment", "mop", "jenis bayaran", "kaedah potongan"],
    toValue: (raw, customMap) =>
      enumFromSynonyms(
        raw,
        {
          biro_angkasa: ["biro angkasa", "biro", "ba", "biroangkasa", "angkasa", "potongan biro", "potongan gaji", "pg", "potongan angkasa", "biro gaji", "bpa"],
          card: ["card", "credit card", "debit card", "kad", "kad kredit", "kad debit", "cc", "dc"],
          bank: ["bank", "bank transfer", "transfer", "bank in", "online transfer", "direct debit", "autodebit", "auto debit", "dd", "fpx", "standing instruction", "si", "maybank", "cimb", "rhb", "bank islam", "bsn", "public bank", "ambank", "hlb", "jompang"],
        },
        ["biro_angkasa", "card", "bank"],
        customMap,
      ),
  },
  {
    key: "due_date",
    label: "Due Date",
    aliases: ["due date", "due", "tarikh akhir", "deadline", "payment due date", "tarikh due", "tarikh luput", "next due", "tarikh matang", "due date bayaran"],
    toValue: parseDate,
  },
  {
    key: "issue_date",
    label: "Issue Date",
    aliases: ["issue date", "issued date", "date issue", "tarikh issue", "tarikh keluar", "policy issue date", "effective date", "tarikh mula", "tarikh kuatkuasa", "tarikh sijil", "tarikh berkuatkuasa"],
    toValue: parseDate,
  },
  {
    key: "policy_status",
    label: "Policy Status",
    aliases: ["policy status", "status policy", "status polisi", "polisi", "policy state", "status", "status sijil", "status pelan", "keadaan polisi", "status semasa"],
    toValue: (raw, customMap) =>
      enumFromSynonyms(
        raw,
        {
          inforce: ["inforce", "in force", "in-force", "active", "aktif", "effective", "berkuat kuasa", "berkuatkuasa", "berjalan", "lulus", "approved"],
          lapsed: ["lapsed", "lapse", "expired", "expiry", "mati", "luput", "tamat", "batal", "cancelled", "cancel", "ntu", "surrender", "gagal"],
          pending: ["pending", "in progress", "belum", "proses", "underwriting", "menunggu", "kiv", "new", "baru"],
        },
        ["inforce", "lapsed", "pending"],
        customMap,
      ),
  },
  {
    key: "wasiat",
    label: "Wasiat",
    aliases: ["wasiat", "will", "has will", "ada wasiat", "hibah/wasiat", "status wasiat", "ada hibah", "wasiat/hibah"],
    toValue: parseYesNo,
  },
  {
    key: "birthday",
    label: "Birthday",
    aliases: ["birthday", "birth date", "date of birth", "dob", "tarikh lahir", "t.lahir", "hari lahir"],
    toValue: parseDate,
  },
  {
    key: "area",
    label: "Area",
    aliases: ["area", "kawasan", "region", "location", "zone", "daerah", "negeri", "lokasi"],
    toValue: optionalText,
  },
  {
    key: "school_name",
    label: "School Name",
    aliases: ["school", "school name", "sekolah", "nama sekolah", "tempat kerja", "majikan", "institusi"],
    toValue: optionalText,
  },
  {
    key: "retired",
    label: "Retired",
    aliases: ["retired", "pesara", "bersara", "status persaraan", "pencen", "status pesara"],
    toValue: parseYesNo,
  },
];

export const CLIENT_IMPORT_FIELD_OPTIONS: Array<{ value: ClientImportFieldKey; label: string }> =
  CLIENT_IMPORT_FIELDS.map((f) => ({ value: f.key, label: f.label }));
