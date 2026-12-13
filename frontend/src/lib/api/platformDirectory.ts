import { leaderFetch } from "./helpers";
import type { PlatformOrganizationListRow, SubscriptionCoverage } from "./platform";

export const DIRECTORY_PAGE_SIZES = [10, 25, 50] as const;

export type DirectorySort = "name" | "tier" | "subscription_status" | "status";
export type DirectoryDirection = "asc" | "desc";
export type DirectoryPageSize = (typeof DIRECTORY_PAGE_SIZES)[number];
export type CoverageStatus = SubscriptionCoverage["status"] | "unavailable";
export type CoverageFilter = CoverageStatus | "all";

export type OrganizationDirectoryQuery = {
  search: string;
  coverage: CoverageFilter;
  sort: DirectorySort;
  direction: DirectoryDirection;
  page: number;
  perPage: DirectoryPageSize;
};

export type OrganizationDirectoryMeta = {
  page: number;
  per_page: DirectoryPageSize;
  last_page: number;
  total: number;
  search_total: number;
  coverage_counts: Partial<Record<CoverageStatus, number>>;
};

export type OrganizationDirectory = {
  organizations: PlatformOrganizationListRow[];
  directory: OrganizationDirectoryMeta;
};

export async function listPlatformOrganizationDirectory(
  query: OrganizationDirectoryQuery,
  signal?: AbortSignal,
): Promise<OrganizationDirectory> {
  const params = new URLSearchParams({
    directory: "1",
    sort: query.sort,
    direction: query.direction,
    page: String(query.page),
    per_page: String(query.perPage),
  });
  if (query.search) params.set("search", query.search);
  if (query.coverage !== "all") params.set("coverage", query.coverage);

  const result = await leaderFetch<OrganizationDirectory | { organizations: PlatformOrganizationListRow[] }>(
    `/api/platform/organizations?${params}`, { signal },
  );
  return "directory" in result ? result : paginateLegacyDirectory(result.organizations, query);
}

// An older Forge backend returns the full list with no directory metadata.
// Only that mixed-release response is filtered/paged in the browser.
function paginateLegacyDirectory(rows: PlatformOrganizationListRow[], query: OrganizationDirectoryQuery): OrganizationDirectory {
  const search = query.search.trim().toLowerCase();
  const matching = search
    ? rows.filter((row) => row.name.toLowerCase().includes(search) || row.code.toLowerCase().includes(search))
    : rows;
  const counts: OrganizationDirectoryMeta["coverage_counts"] = {};
  const statusOf = (row: PlatformOrganizationListRow) => row.billing_coverage?.status ?? "unavailable";
  for (const row of matching) {
    const status = statusOf(row);
    counts[status] = (counts[status] ?? 0) + 1;
  }
  const filtered = query.coverage === "all" ? [...matching] : matching.filter((row) => statusOf(row) === query.coverage);
  filtered.sort((a, b) => {
    const compared = a[query.sort].localeCompare(b[query.sort], undefined, { sensitivity: "accent" });
    return (query.direction === "desc" ? -compared : compared) || a.id - b.id;
  });
  const offset = (query.page - 1) * query.perPage;
  return {
    organizations: filtered.slice(offset, offset + query.perPage),
    directory: {
      page: query.page,
      per_page: query.perPage,
      last_page: Math.max(1, Math.ceil(filtered.length / query.perPage)),
      total: filtered.length,
      search_total: matching.length,
      coverage_counts: counts,
    },
  };
}
