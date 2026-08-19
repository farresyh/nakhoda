import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import SupportTicketsListManager from "@/components/support/SupportTicketsListManager";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Support | Nakhoda",
  description: "Report a bug or request a feature — every ticket lands with the platform team in one place (ADR-070)",
};

export default function SupportTicketsPage() {
  return (
    <div>
      <PageBreadcrumb
        pageTitle="Support"
        description="Found a bug, or need a feature? Submit a ticket here — the platform team sees everything in one queue."
      />
      <SupportTicketsListManager />
    </div>
  );
}
