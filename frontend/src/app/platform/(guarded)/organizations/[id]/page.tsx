import PlatformOrganizationDetailClient from "@/components/platform/PlatformOrganizationDetailClient";
import { Metadata } from "next";

export const metadata: Metadata = {
  title: "Organization | Platform Console",
};

export default async function PlatformOrganizationDetailPage({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;

  return (
    <div>
      <div className="mb-6">
        <h2 className="text-xl font-semibold text-gray-800 dark:text-white/90">Organization</h2>
      </div>
      <PlatformOrganizationDetailClient organizationId={Number(id)} />
    </div>
  );
}
