import PlatformSharingGroupsManager from "@/components/platform/PlatformSharingGroupsManager";
import { Metadata } from "next";

export const metadata: Metadata = {
  title: "Sharing Groups | Platform Console",
};

export default function PlatformSharingGroupsPage() {
  return (
    <div>
      <div className="mb-6">
        <h2 className="text-xl font-semibold text-gray-800 dark:text-white/90">Sharing Groups</h2>
        <p className="mt-1 text-theme-sm text-gray-500 dark:text-gray-400">
          Organizations in the same group share their knowledge library and role-play scenarios. Assign an
          organization to a group from its detail page.
        </p>
      </div>
      <PlatformSharingGroupsManager />
    </div>
  );
}
