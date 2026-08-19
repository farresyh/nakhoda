import PlatformSupportTicketDetailClient from "@/components/platform/PlatformSupportTicketDetailClient";
import { Metadata } from "next";

export const metadata: Metadata = {
  title: "Support Ticket | Platform Console",
};

export default async function PlatformSupportTicketDetailPage({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;

  return (
    <div>
      <div className="mb-6">
        <h2 className="text-xl font-semibold text-gray-800 dark:text-white/90">Support Ticket</h2>
      </div>
      <PlatformSupportTicketDetailClient ticketId={Number(id)} />
    </div>
  );
}
