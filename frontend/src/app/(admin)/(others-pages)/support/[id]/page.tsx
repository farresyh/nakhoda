import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import SupportTicketDetailClient from "@/components/support/SupportTicketDetailClient";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Support Ticket | Nakhoda",
};

export default async function SupportTicketDetailPage({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;

  return (
    <div>
      <PageBreadcrumb pageTitle="Support Ticket" />
      <SupportTicketDetailClient ticketId={Number(id)} />
    </div>
  );
}
