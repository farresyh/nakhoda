import PlatformUsageAnalyticsManager from "@/components/platform/PlatformUsageAnalyticsManager";
import { Metadata } from "next";

export const metadata: Metadata = {
  title: "Usage Analytics | Platform Console",
};

export default function PlatformUsageAnalyticsPage() {
  return (
    <div>
      <div className="mb-6">
        <h2 className="text-xl font-semibold text-gray-800 dark:text-white/90">Usage Analytics</h2>
        <p className="mt-1 text-theme-sm text-gray-500 dark:text-gray-400">
          Chat and role-play activity across every organization, for a date range you choose — not the calendar-month
          window quota enforcement uses. Click a row for its per-agent breakdown.
        </p>
      </div>
      <PlatformUsageAnalyticsManager />
    </div>
  );
}
