import { ApiError } from "./client";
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
  created_at?: string | null;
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

export const CLIENT_DIRECTORY_PAGE_SIZES = [10, 25, 50] as const;
export const CLIENT_DIRECTORY_SORT_FIELDS = ["id", "date", "client_name", "monthly_sen", "payment_status", "policy_status", "owner"] as const;
export type ClientDirectorySort = (typeof CLIENT_DIRECTORY_SORT_FIELDS)[number];
export type ClientDirectoryPageSize = (typeof CLIENT_DIRECTORY_PAGE_SIZES)[number];

export type ClientDirectoryQuery = {
  search: string;
  policy: ClientRecordPolicyStatus | "";
  payment: ClientRecordPaymentStatus | "";
  sort: ClientDirectorySort;
  direction: "asc" | "desc";
  page: number;
  perPage: ClientDirectoryPageSize;
};

type ClientRecordList = { client_records: ClientRecord[] };

export type ClientDirectoryPage = ClientRecordList & {
  directory: {
    page: number;
    per_page: ClientDirectoryPageSize;
    last_page: number;
    total: number;
  };
};

const CLIENT_RECORDS_PATH = "/api/client-records";

export async function listClientDirectory(
  query: ClientDirectoryQuery,
  signal?: AbortSignal,
): Promise<ClientDirectoryPage> {
  const params = new URLSearchParams({
    directory: "1",
    page: String(query.page),
    per_page: String(query.perPage),
    sort: query.sort,
    direction: query.direction,
  });
  // An older backend ignores these namespaced filters and returns all visible
  // records. That lets the fallback use the same matching rules and page.
  if (query.search.trim()) params.set("filter[search]", query.search.trim());
  if (query.policy) params.set("filter[policy_status]", query.policy);
  if (query.payment) params.set("filter[payment_status]", query.payment);
  const response = await leaderFetch<ClientRecordList | ClientDirectoryPage>(
    `${CLIENT_RECORDS_PATH}?${params}`, { signal },
  );
  return "directory" in response ? response : pageLegacy(response.client_records, query);
}

const nameOrder = new Intl.Collator(undefined, { sensitivity: "accent", numeric: true });

function pageLegacy(rows: ClientRecord[], query: ClientDirectoryQuery): ClientDirectoryPage {
  const needle = query.search.trim().toLowerCase();
  const matching = rows.filter((row) => (
    (!query.policy || row.policy_status === query.policy) &&
    (!query.payment || row.payment_status === query.payment) &&
    (!needle || [row.client_name, row.ic_number, row.certificate_number, row.phone_number]
      .some((value) => value?.toLowerCase().includes(needle)))
  ));
  matching.sort((a, b) => {
    const left = query.sort === "owner" ? a.creator?.name : a[query.sort];
    const right = query.sort === "owner" ? b.creator?.name : b[query.sort];
    if (left == null && right != null) return 1;
    if (right == null && left != null) return -1;
    const comparison = typeof left === "number" && typeof right === "number" ? left - right
      : typeof left === "string" && typeof right === "string" ? nameOrder.compare(left, right) : 0;
    return comparison * (query.direction === "asc" ? 1 : -1)
      || (b.created_at ?? "").localeCompare(a.created_at ?? "")
      || b.id - a.id;
  });
  const start = (query.page - 1) * query.perPage;
  return {
    client_records: matching.slice(start, start + query.perPage),
    directory: {
      page: query.page,
      per_page: query.perPage,
      last_page: Math.max(1, Math.ceil(matching.length / query.perPage)),
      total: matching.length,
    },
  };
}

export type ClientImportIdentity = Pick<ClientRecord, "id" | "created_by" | "client_name" | "ic_number">;

const IMPORT_MATCH_BATCH_SIZE = 500;

export async function findClientImportMatches(
  identifiers: string[],
  callerId: number,
  signal?: AbortSignal,
): Promise<ClientImportIdentity[]> {
  const requested = [...new Set(identifiers.map((id) => id.trim()).filter(Boolean))];
  const matches: ClientImportIdentity[] = [];

  for (let offset = 0; offset < requested.length; offset += IMPORT_MATCH_BATCH_SIZE) {
    try {
      const response = await leaderFetch<{ matches: ClientImportIdentity[] }>(
        `${CLIENT_RECORDS_PATH}/import/preview`,
        {
          method: "POST",
          body: JSON.stringify({ ic_numbers: requested.slice(offset, offset + IMPORT_MATCH_BATCH_SIZE) }),
          signal,
        },
      );
      matches.push(...response.matches);
    } catch (error) {
      // Compatibility only: a pre-ADR-107 API has no preview route.
      // A permissions/storage/server error is not evidence of no duplicates.
      if (!(error instanceof ApiError) || (error.status !== 404 && error.status !== 405)) throw error;
      const legacy = await leaderFetch<ClientRecordList>(CLIENT_RECORDS_PATH, { signal });
      const submitted = new Set(requested);
      const preferred = new Map<string, ClientImportIdentity>();
      for (const { id, created_by, client_name, ic_number } of legacy.client_records) {
        const key = ic_number?.trim();
        if (!key || !submitted.has(key)) continue;
        const previous = preferred.get(key);
        const owned = created_by === callerId;
        if (!previous || (owned && previous.created_by !== callerId) ||
            (owned === (previous.created_by === callerId) && id > previous.id)) {
          preferred.set(key, { id, created_by, client_name, ic_number: key });
        }
      }
      return [...preferred.values()];
    }
  }

  return matches;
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
