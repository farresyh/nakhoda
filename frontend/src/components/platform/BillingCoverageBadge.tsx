import Badge from "@/components/ui/badge/Badge";
import type { SubscriptionCoverage } from "@/lib/api/platform";

export const COVERAGE_BADGES = {
  due_soon: { label: "Due soon", color: "warning" },
  overdue: { label: "Overdue", color: "error" },
  gap: { label: "Coverage gap", color: "error" },
  paid: { label: "Paid through", color: "success" },
  upcoming: { label: "Scheduled", color: "info" },
  trial: { label: "Trial", color: "light" },
  trial_ended: { label: "Trial ended", color: "light" },
  no_payment: { label: "No payment recorded", color: "light" },
  unavailable: { label: "Coverage unavailable", color: "light" },
} as const satisfies Record<SubscriptionCoverage["status"] | "unavailable", { label: string; color: string }>;

const dateFormatter = new Intl.DateTimeFormat("en-MY", {
  day: "numeric",
  month: "short",
  year: "numeric",
  timeZone: "UTC",
});

export function BillingDate({ date }: { date: string }) {
  // The server sent a Malaysia calendar day, not a date-time to convert to the browser's zone.
  return <time dateTime={date}>{dateFormatter.format(new Date(`${date}T00:00:00Z`))}</time>;
}

export default function BillingCoverageBadge({ coverage }: { coverage?: SubscriptionCoverage }) {
  const badge = COVERAGE_BADGES[coverage?.status ?? "unavailable"];
  if (!coverage) return <Badge size="sm" color={badge.color}>{badge.label}</Badge>;

  const isCurrent = coverage.status === "paid" || coverage.status === "due_soon";
  const hasUpcomingGap = isCurrent && coverage.next_period_start !== null;

  return (
    <div className="space-y-1.5">
      <Badge size="sm" color={hasUpcomingGap ? "warning" : badge.color}>
        {badge.label}
        {coverage.status === "paid" && coverage.paid_through && <BillingDate date={coverage.paid_through} />}
      </Badge>
      <div className="space-y-1 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
        {coverage.status !== "paid" && coverage.paid_through && (
          <p>Paid through <BillingDate date={coverage.paid_through} /></p>
        )}
        {coverage.next_period_start && (
          <p>{hasUpcomingGap ? "Gap before paid period on " : "Next paid period starts "}<BillingDate date={coverage.next_period_start} /></p>
        )}
        {coverage.trial_ends_on && (
          <p>{coverage.status === "trial_ended" ? "Ended " : "Ends "}<BillingDate date={coverage.trial_ends_on} /></p>
        )}
      </div>
    </div>
  );
}
