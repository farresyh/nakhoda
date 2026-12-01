import { leaderFetch } from "./helpers";

// docs/adr.md ADR-077 — Client Tracker, generic feature for every org (not
// module-gated, unlike Calculators). Agent sees own records only; leader
// sees the whole org but agent-owned rows are view-only — the ownership
// split is enforced server-side (403), the manager just hides edit/delete.
export type ClientRecordPolicyStatus = "inforce" | "lapsed" | "pending";
export type ClientRecordPaymentStatus = "done" | "pending";
export type ClientRecordPaymentMethod = "biro_angkasa" | "card" | "bank";

export type ClientRecord = {
  id: number;
  organization_id: number;
  created_by: number;
  client_name: string;
  date: string;
  ic_number: string | null;
  certificate_number: string | null;
  phone_number: string | null;
  payment_status: ClientRecordPaymentStatus | null;
  monthly_sen: number | null;
  payment_collected: 1 | 2 | 3 | null;
  payment_method: ClientRecordPaymentMethod | null;
  due_date: string | null;
  issue_date: string | null;
  policy_status: ClientRecordPolicyStatus | null;
  wasiat: boolean | null;
  birthday: string | null;
  area: string | null;
  school_name: string | null;
  retired: boolean | null;
  creator: { id: number; name: string } | null;
};

export type ClientRecordInput = {
  client_name: string;
  date: string;
  ic_number?: string | null;
  certificate_number?: string | null;
  phone_number?: string | null;
  payment_status?: ClientRecordPaymentStatus | null;
  monthly_sen?: number | null;
  payment_collected?: 1 | 2 | 3 | null;
  payment_method?: ClientRecordPaymentMethod | null;
  due_date?: string | null;
  issue_date?: string | null;
  policy_status?: ClientRecordPolicyStatus | null;
  wasiat?: boolean | null;
  birthday?: string | null;
  area?: string | null;
  school_name?: string | null;
  retired?: boolean | null;
};

export type ClientRecordFilters = {
  search?: string;
  policy_status?: ClientRecordPolicyStatus;
  payment_status?: ClientRecordPaymentStatus;
};

export async function listClientRecords(filters: ClientRecordFilters = {}): Promise<ClientRecord[]> {
  const params = new URLSearchParams();
  if (filters.search) params.set("search", filters.search);
  if (filters.policy_status) params.set("policy_status", filters.policy_status);
  if (filters.payment_status) params.set("payment_status", filters.payment_status);
  const qs = params.toString();
  const data = await leaderFetch<{ client_records: ClientRecord[] }>(`/api/client-records${qs ? `?${qs}` : ""}`);
  return data.client_records;
}

export async function createClientRecord(input: ClientRecordInput): Promise<ClientRecord> {
  const data = await leaderFetch<{ client_record: ClientRecord }>("/api/client-records", {
    method: "POST",
    body: JSON.stringify(input),
  });
  return data.client_record;
}

export async function updateClientRecord(id: number, input: ClientRecordInput): Promise<ClientRecord> {
  const data = await leaderFetch<{ client_record: ClientRecord }>(`/api/client-records/${id}`, {
    method: "PUT",
    body: JSON.stringify(input),
  });
  return data.client_record;
}

export async function deleteClientRecord(id: number): Promise<void> {
  await leaderFetch<void>(`/api/client-records/${id}`, { method: "DELETE" });
}

// docs/adr.md ADR-083 — bulk CSV import. The frontend normalizes + previews
// rows locally (src/lib/clientImport/), then submits the final payload with a
// duplicate-handling mode; the server re-validates every row and re-derives
// duplicates against records the caller owns.
export type ClientRecordImportMode = "create_all" | "skip_duplicates" | "overwrite";

export type ClientRecordImportResult = {
  created: number;
  updated: number;
  duplicates_skipped: number;
  skipped: { row: number; reason: string }[];
};

export async function importClientRecords(
  records: ClientRecordInput[],
  mode: ClientRecordImportMode
): Promise<ClientRecordImportResult> {
  const data = await leaderFetch<ClientRecordImportResult>("/api/client-records/import", {
    method: "POST",
    body: JSON.stringify({ mode, records }),
  });
  return data;
}

// docs/adr.md ADR-088 — Zero-PII AI normalizer for Client Tracker CSV imports.
export type ClientImportAiSuggestion = {
  header_mappings: Array<{ colIndex: number; field: string }>;
  value_mappings: Record<string, Record<string, string | number | boolean | null>>;
};

export async function getClientImportAiSuggestions(payload: {
  unmappedHeaders: Array<{ colIndex: number; header: string; samples: string[] }>;
  unmappedEnumValues: Array<{ field: string; rawValues: string[] }>;
}): Promise<ClientImportAiSuggestion> {
  return leaderFetch<ClientImportAiSuggestion>("/llm/client-import-suggest", {
    method: "POST",
    body: JSON.stringify(payload),
  });
}
