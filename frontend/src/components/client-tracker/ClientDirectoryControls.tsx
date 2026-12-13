import Button from "@/components/ui/button/Button";
import {
  CLIENT_DIRECTORY_PAGE_SIZES, type ClientDirectoryPage, type ClientDirectoryPageSize,
  type ClientDirectoryQuery, type ClientDirectorySort,
} from "@/lib/api/clients";

const sorts: [ClientDirectorySort, string, string][] = [
  ["date", "Date: oldest first", "Date: newest first"],
  ["client_name", "Client name: A to Z", "Client name: Z to A"],
  ["id", "Record no.: lowest first", "Record no.: highest first"],
  ["monthly_sen", "Monthly: lowest first", "Monthly: highest first"],
  ["payment_status", "Payment status: A to Z", "Payment status: Z to A"],
  ["policy_status", "Policy status: A to Z", "Policy status: Z to A"],
  ["owner", "Owner: A to Z", "Owner: Z to A"],
];

const selectStyle = "h-11 max-w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-700 focus:border-brand-300 focus:outline-hidden focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300";

export function ClientDirectoryMobileSort({ query, showOwner, onSort }: {
  query: ClientDirectoryQuery;
  showOwner: boolean;
  onSort: (sort: ClientDirectorySort, direction: ClientDirectoryQuery["direction"]) => void;
}) {
  return (
    <select
      className={`lg:hidden ${selectStyle}`}
      aria-label="Sort client records"
      value={`${query.sort}:${query.direction}`}
      onChange={(event) => {
        const [field, direction] = event.target.value.split(":");
        const choice = sorts.find(([key]) => field === key);
        if (choice) onSort(choice[0], direction === "asc" ? "asc" : "desc");
      }}
    >
      {sorts.filter(([field]) => showOwner || field !== "owner").flatMap(([field, asc, desc]) => [
        <option key={`${field}:asc`} value={`${field}:asc`}>{asc}</option>,
        <option key={`${field}:desc`} value={`${field}:desc`}>{desc}</option>,
      ])}
    </select>
  );
}

export function ClientDirectoryPager({ page, perPage, result, pending, onPage, onPageSize }: {
  page: number;
  perPage: ClientDirectoryPageSize;
  result: ClientDirectoryPage["directory"] | undefined;
  pending: boolean;
  onPage: (page: number) => void;
  onPageSize: (perPage: ClientDirectoryPageSize) => void;
}) {
  const rangeStart = result ? (result.page - 1) * result.per_page + 1 : 0;
  return (
    <nav className="flex flex-wrap items-center justify-between gap-3" aria-label="Client records pagination">
      <p className="text-sm text-gray-600 dark:text-gray-300" role="status">
        {pending ? "Updating client records…" : result?.total
          ? `Showing ${rangeStart}–${Math.min(rangeStart + result.per_page - 1, result.total)} of ${result.total} · Page ${result.page} of ${result.last_page}`
          : result ? "0 matching records" : ""}
      </p>
      <div className="flex flex-wrap items-center gap-2">
        <Button type="button" size="sm" variant="outline" onClick={() => onPage(page - 1)}
          disabled={pending || !result || page <= 1}>Previous</Button>
        <Button type="button" size="sm" variant="outline" onClick={() => onPage(page + 1)}
          disabled={pending || !result || page >= result.last_page}>Next</Button>
        <select
          aria-label="Client records per page"
          className={selectStyle}
          value={perPage}
          onChange={(event) => {
            const next = CLIENT_DIRECTORY_PAGE_SIZES.find((size) => size === Number(event.target.value));
            if (next) onPageSize(next);
          }}
        >
          {CLIENT_DIRECTORY_PAGE_SIZES.map((size) => <option key={size} value={size}>{size} per page</option>)}
        </select>
      </div>
    </nav>
  );
}
