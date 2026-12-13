"use client";

import Link from "next/link";
import Label from "@/components/form/Label";
import Badge from "@/components/ui/badge/Badge";
import Button from "@/components/ui/button/Button";
import {
  EXPIRY_PAGE_SIZE,
  EXPIRY_STATUSES,
  type ExpiryFilter,
  type ExpiryPreview,
  type ExpiryPreviewItem,
  type ExpiryStatus,
} from "@/lib/api/platformExpiryPreview";
import { BillingDate } from "./BillingCoverageBadge";
import { usePaidExpiryPreview } from "./usePaidExpiryPreview";

const STATUS_BADGES = {
  candidate: { label: "Possible expiry", color: "warning" },
  review: { label: "Needs review", color: "warning" },
  already_suspended: { label: "Already suspended", color: "light" },
  in_grace: { label: "Within grace", color: "info" },
  covered: { label: "Covered", color: "success" },
  not_applicable: { label: "Not applicable", color: "light" },
} as const satisfies Record<ExpiryStatus, { label: string; color: string }>;

const REASON_LABELS: Record<string, string> = {
  paid_coverage_ended: "Recorded paid coverage ended beyond the selected grace period.",
  conflicting_payment_tiers: "Recorded payments list conflicting tiers.",
  coverage_gap: "There is a gap before the next recorded paid period.",
  future_coverage_only: "Recorded paid coverage starts later.",
  missing_payment_history: "No usable paid-period history was found.",
  billing_state_unconfirmed: "The recorded billing status needs verification.",
  access_inactive: "Access is already inactive. This preview doesn’t show why.",
  within_grace_period: "Recorded paid coverage ended within the selected grace period.",
  coverage_current: "A recorded payment period covers this date.",
  unpaid_trial: "The organization is a trial with no paid history.",
  no_paid_subscription: "No paid subscription is recorded.",
};

const GRACE_OPTIONS = [0, 3, 7, 14, 30];
const PANEL = "rounded-lg border border-gray-200 bg-white p-4 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container";
const MUTED = "text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant";
const FIELD = "h-11 w-full rounded-md border border-gray-300 bg-white px-3 text-sm text-gray-800 focus:border-brand-500 focus:outline-2 focus:outline-brand-500 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-on-surface";

function PaidExpiryRow({ item }: { item: ExpiryPreviewItem }) {
  const status = STATUS_BADGES[item.status];
  const reason = Object.hasOwn(REASON_LABELS, item.reason)
    ? REASON_LABELS[item.reason]
    : "Review the recorded payments to confirm this result.";

  return (
    <li className={`${PANEL} grid min-w-0 gap-3 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)_minmax(0,1fr)]`}>
      <div className="min-w-0">
        <Link
          href={`/platform/organizations/${item.id}`}
          className="inline-flex min-h-11 items-center wrap-anywhere font-medium text-brand-800 hover:underline focus-visible:outline-2 focus-visible:outline-brand-800 dark:text-brand-400 dark:focus-visible:outline-brand-400"
        >
          {item.name}
        </Link>
        <p className={`${MUTED} wrap-anywhere`}>{item.code}</p>
      </div>
      <div className="min-w-0 space-y-1">
        <Badge size="sm" color={status.color}>{status.label}</Badge>
        <p className={MUTED}>{reason}</p>
      </div>
      <dl className="grid min-w-0 grid-cols-2 gap-2 text-theme-sm">
        <div className="min-w-0">
          <dt className={MUTED}>Paid through</dt>
          <dd className="font-medium text-gray-800 dark:text-obsidian-on-surface">
            {item.paid_through ? <BillingDate date={item.paid_through} /> : "Not recorded"}
          </dd>
        </div>
        <div className="min-w-0">
          <dt className={MUTED}>Next paid period</dt>
          <dd className="font-medium text-gray-800 dark:text-obsidian-on-surface">
            {item.next_period_start ? <BillingDate date={item.next_period_start} /> : "Not recorded"}
          </dd>
        </div>
      </dl>
    </li>
  );
}

function PreviewPagination({ result, loading, setPage }: {
  result?: ExpiryPreview;
  loading: boolean;
  setPage: (page: number) => void;
}) {
  if (!result && !loading) return null;
  const start = result ? (result.page - 1) * EXPIRY_PAGE_SIZE + 1 : 0;
  const summary = loading
    ? "Loading expiry preview…"
    : result?.items.length
      ? `Showing ${start}–${start + result.items.length - 1} of ${result.total}`
      : `Showing 0 of ${result?.total ?? 0}`;
  const previousDisabled = !result || result.page <= 1;
  const nextDisabled = !result || result.page >= result.last_page;
  const pagerClass = "inline-flex min-h-11 items-center rounded-md px-4 text-sm font-medium text-gray-700 ring-1 ring-inset ring-gray-300 hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-brand-800 aria-disabled:opacity-50 dark:text-obsidian-on-surface-variant dark:ring-obsidian-outline-variant dark:hover:bg-white/5 dark:focus-visible:outline-brand-400";

  return (
    <nav aria-label="Expiry preview pages" className="flex flex-wrap items-center justify-between gap-3">
      <p role="status" className={MUTED}>{summary}</p>
      <div className="flex flex-wrap gap-2">
        {/* Keep the user's keyboard focus on the paging control while its read is pending. */}
        <button type="button" aria-disabled={previousDisabled} className={pagerClass}
          onClick={() => { if (result && !previousDisabled) setPage(Math.min(result.page - 1, result.last_page)); }}>
          Previous
        </button>
        <button type="button" aria-disabled={nextDisabled} className={pagerClass}
          onClick={() => { if (result && !nextDisabled) setPage(result.page + 1); }}>
          Next
        </button>
      </div>
    </nav>
  );
}

export default function PlatformPaidExpiryPreview() {
  const { query, overview, result, error, loading, setGraceDays, setFilter, setPage, retry } = usePaidExpiryPreview();

  return (
    <div className="space-y-4">
      <section aria-label="Preview limitations" className={`${PANEL} border-l-4 border-l-warning-500 space-y-1`}>
        <p className="font-semibold text-gray-800 dark:text-obsidian-on-surface">Read-only simulation</p>
        <p className={MUTED}>
          This preview uses recorded payments only. Confirm any pending or off-platform payments and renewals
          before deciding what to do. The preview does not suspend accounts or change subscriptions.
        </p>
      </section>

      <section aria-label="Simulation settings" className={`${PANEL} grid gap-4 sm:grid-cols-2`}>
        <div className="min-w-0">
          <Label htmlFor="expiry-grace-days">Simulated grace period</Label>
          <select
            id="expiry-grace-days"
            value={query.graceDays}
            aria-describedby="expiry-grace-description"
            className={FIELD}
            onChange={(event) => setGraceDays(Number(event.target.value))}
          >
            {GRACE_OPTIONS.map((days) => (
              <option key={days} value={days}>{days === 0 ? "No grace (0 days)" : `${days} days`}</option>
            ))}
          </select>
          <p id="expiry-grace-description" className={`${MUTED} mt-1`}>7 days is the preview default, not an adopted billing policy.</p>
        </div>
        <div className="min-w-0">
          <Label htmlFor="expiry-filter">Show results</Label>
          <select id="expiry-filter" value={query.filter} className={FIELD}
            onChange={(event) => setFilter(event.target.value as ExpiryFilter)}>
            <option value="all">All statuses</option>
            {EXPIRY_STATUSES.map((value) => (
              <option key={value} value={value}>
                {STATUS_BADGES[value].label}{overview ? ` (${overview.counts[value]})` : ""}
              </option>
            ))}
          </select>
        </div>
        {overview && (
          <p className={`${MUTED} sm:col-span-2`}>As of <BillingDate date={overview.as_of} /> (Malaysia time)</p>
        )}
      </section>

      {overview && (
        <section aria-label="Priority results" className="grid grid-cols-2 gap-3">
          {(["candidate", "review"] as const).map((status) => (
            <button
              key={status}
              type="button"
              aria-pressed={query.filter === status}
              onClick={() => setFilter(status)}
              className={`${PANEL} min-w-0 text-left focus-visible:outline-2 focus-visible:outline-brand-800 dark:focus-visible:outline-brand-400 ${
                query.filter === status ? "ring-2 ring-brand-500" : "hover:border-brand-500"
              }`}
            >
              <span className="block text-theme-sm font-medium text-gray-700 dark:text-obsidian-on-surface">{STATUS_BADGES[status].label}</span>
              <span className="block text-xl font-semibold tabular-nums text-gray-900 dark:text-obsidian-on-surface">{overview.counts[status]}</span>
            </button>
          ))}
        </section>
      )}


      {error && (
        <div className={`${PANEL} flex flex-wrap items-center justify-between gap-3`}>
          <p role="alert" className={`${MUTED} min-w-0 flex-1 basis-48`}>
            {error === "not_available"
              ? "The current server doesn’t have this preview yet. Recorded coverage is still available in Organizations."
              : "Unable to load the expiry preview. No result was produced."}
          </p>
          <Button size="md" variant="outline" onClick={retry}>Retry</Button>
        </div>
      )}

      {result && (
        <section aria-labelledby="expiry-results" className="space-y-3">
          <h2 id="expiry-results" className="text-base font-semibold text-gray-800 dark:text-obsidian-on-surface">Preview results</h2>
          {result.items.length ? (
            <ul className="space-y-2">
              {result.items.map((item) => <PaidExpiryRow key={item.id} item={item} />)}
            </ul>
          ) : (
            <p className={`${PANEL} ${MUTED}`}>
              {result.total > 0
                ? "This page no longer has results. Return to the previous page."
                : "No organizations match this filter and simulated grace period."}
            </p>
          )}
        </section>
      )}
      <PreviewPagination result={result} loading={loading} setPage={setPage} />
    </div>
  );
}
