import PlatformSupportTicketsManager from "@/components/platform/PlatformSupportTicketsManager";
import { Metadata } from "next";

export const metadata: Metadata = {
  title: "Support Tickets | Platform Console",
};

export default function PlatformSupportTicketsPage() {
  return (
    <div>
      <div className="mb-6">
        <h2 className="text-xl font-semibold text-gray-800 dark:text-white/90">Support Tickets</h2>
        <p className="mt-1 text-theme-sm text-gray-500 dark:text-gray-400">
          Bug reports and feature requests from every organization, in one queue.
        </p>
      </div>
      <PlatformSupportTicketsManager />
    </div>
  );
}
