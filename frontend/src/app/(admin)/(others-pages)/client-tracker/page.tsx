import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import ClientTrackerManager from "@/components/client-tracker/ClientTrackerManager";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Client Tracker | Nakhoda",
  description: "Track your clients — policies, payments, and follow-ups (docs/adr.md ADR-077)",
};

export default function ClientTrackerPage() {
  return (
    <div>
      <PageBreadcrumb
        pageTitle="Client Tracker"
        description="Track your clients' policies and payments. Your records are private to you; your leader can view them read-only."
      />
      <ClientTrackerManager />
    </div>
  );
}
