import PlatformOrganizationsManager from "@/components/platform/PlatformOrganizationsManager";
import { Metadata } from "next";

export const metadata: Metadata = {
  title: "Organizations | Platform Console",
};

export default function PlatformOrganizationsPage() {
  return (
    <div>
      <div className="mb-6">
        <h2 className="text-xl font-semibold text-gray-800 dark:text-white/90">Organizations</h2>
        <p className="mt-1 text-theme-sm text-gray-500 dark:text-gray-400">
          Create client organizations, track their subscription, and manage access.
        </p>
      </div>
      <PlatformOrganizationsManager />
    </div>
  );
}
