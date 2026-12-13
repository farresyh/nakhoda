"use client";

import { useState } from "react";
import Button from "@/components/ui/button/Button";
import Label from "@/components/form/Label";
import {
  DIRECTORY_PAGE_SIZES,
  type CoverageFilter,
  type CoverageStatus,
  type DirectoryDirection,
  type DirectoryPageSize,
  type DirectorySort,
  type OrganizationDirectory,
  type OrganizationDirectoryMeta,
  type OrganizationDirectoryQuery,
} from "@/lib/api/platformDirectory";
import { COVERAGE_BADGES } from "./BillingCoverageBadge";

const FIELD_CLASS = "h-11 w-full rounded-md border border-gray-300 bg-white px-3 text-sm text-gray-800 focus:border-brand-500 focus:outline-2 focus:outline-brand-500 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-on-surface";

const coverageOptions = Object.keys(COVERAGE_BADGES) as CoverageStatus[];

const sortOptions: [DirectorySort, DirectoryDirection, string][] = [
  ["name", "asc", "Name A to Z"], ["name", "desc", "Name Z to A"],
  ["tier", "asc", "Tier ascending"], ["tier", "desc", "Tier descending"],
  ["subscription_status", "asc", "Recorded subscription A to Z"], ["subscription_status", "desc", "Recorded subscription Z to A"],
  ["status", "asc", "Active access first"], ["status", "desc", "Suspended access first"],
];

export function DirectoryControls({ query, facets, onChange }: {
  query: OrganizationDirectoryQuery;
  facets: OrganizationDirectoryMeta | undefined;
  onChange: (changes: Partial<Omit<OrganizationDirectoryQuery, "page">>) => void;
}) {
  const [searchInput, setSearchInput] = useState(query.search);

  return (
    <section aria-label="Find organizations" className="space-y-4 rounded-lg border border-gray-200 bg-white p-4 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
      <form role="search" className="flex flex-wrap items-end gap-2" onSubmit={(event) => {
        event.preventDefault();
        onChange({ search: searchInput.trim() });
      }}>
        <div className="min-w-0 flex-1 basis-full sm:basis-48">
          <Label htmlFor="organization-search">Search by organization name or code</Label>
          <input id="organization-search" value={searchInput} maxLength={120}
            onChange={(event) => setSearchInput(event.target.value)}
            className={FIELD_CLASS} />
        </div>
        <Button type="submit" size="sm" className="min-h-11">Search</Button>
        <Button type="button" size="sm" variant="outline" className="min-h-11" disabled={!query.search && !searchInput}
          onClick={() => { setSearchInput(""); onChange({ search: "" }); }}>
          Clear search
        </Button>
      </form>
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div className="max-w-xl">
          <h2 className="text-base font-semibold text-gray-800 dark:text-obsidian-on-surface">Payment coverage</h2>
          <p className="mt-1 text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
            Based on recorded payment periods (Malaysia time). Due soon means coverage ends today or within 7 days. Billing status does not control access.
          </p>
        </div>
        <div className="w-full sm:w-auto sm:min-w-52">
          <Label htmlFor="coverage-filter">Filter by coverage</Label>
          <select id="coverage-filter" value={query.coverage} className={FIELD_CLASS}
            onChange={(event) => onChange({ coverage: event.target.value as CoverageFilter })}>
            <option value="all">All organizations{facets ? ` (${facets.search_total})` : ""}</option>
            {coverageOptions.map((status) => (
              (status !== "unavailable" || Boolean(facets?.coverage_counts.unavailable) || query.coverage === status) && (
                <option key={status} value={status}>
                  {COVERAGE_BADGES[status].label}{facets ? ` (${facets.coverage_counts[status] ?? 0})` : ""}
                </option>
              )
            ))}
          </select>
        </div>
        <div className="w-full sm:w-auto lg:hidden">
          <Label htmlFor="organization-sort">Sort organizations</Label>
          <select id="organization-sort" value={`${query.sort}:${query.direction}`} className={FIELD_CLASS}
            onChange={(event) => {
              const option = sortOptions.find(([sort, direction]) => `${sort}:${direction}` === event.target.value);
              if (option) onChange({ sort: option[0], direction: option[1] });
            }}>
            {sortOptions.map(([sort, direction, label]) => <option key={label} value={`${sort}:${direction}`}>{label}</option>)}
          </select>
        </div>
        <div className="w-full sm:w-auto">
          <Label htmlFor="organization-page-size">Rows per page</Label>
          <select id="organization-page-size" value={query.perPage} className={FIELD_CLASS}
            onChange={(event) => onChange({ perPage: Number(event.target.value) as DirectoryPageSize })}>
            {DIRECTORY_PAGE_SIZES.map((size) => <option key={size} value={size}>{size}</option>)}
          </select>
        </div>
      </div>
    </section>
  );
}

export function DirectoryPagination({ result, loading, onPage }: {
  result?: OrganizationDirectory;
  loading: boolean;
  onPage: (page: number) => void;
}) {
  const meta = result?.directory;
  const shown = result?.organizations.length ?? 0;
  const first = meta ? (meta.page - 1) * meta.per_page + 1 : 0;
  const status = loading ? "Loading organizations…" : !meta ? ""
    : shown === 0 ? `Showing 0 of ${meta.total} organizations`
      : `Showing ${first}–${first + shown - 1} of ${meta.total} organizations`;
  return (
    <nav aria-label="Organization pages" className="flex flex-wrap items-center justify-between gap-3">
      <p role="status" className="text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">{status}</p>
      <div className="flex items-center gap-2">
        <Button size="sm" variant="outline" className="min-h-11" disabled={!meta || meta.page <= 1}
          onClick={() => { if (meta) onPage(Math.min(meta.page - 1, meta.last_page)); }}>
          Previous
        </Button>
        <Button size="sm" variant="outline" className="min-h-11" disabled={!meta || meta.page >= meta.last_page}
          onClick={() => { if (meta) onPage(meta.page + 1); }}>
          Next
        </Button>
      </div>
    </nav>
  );
}
