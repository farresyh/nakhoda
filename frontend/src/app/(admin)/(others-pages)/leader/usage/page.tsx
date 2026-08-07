import ComponentCard from "@/components/common/ComponentCard";
import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import UsageManager from "@/components/leader/usage/UsageManager";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Usage | Nakhoda",
  description: "Monthly chat and role-play pool usage, plus a per-agent breakdown (ADR-029/ADR-032)",
};

export default function UsagePage() {
  return (
    <div>
      <PageBreadcrumb pageTitle="Usage" />
      <div className="space-y-6">
        <ComponentCard
          title="Usage"
          desc="Your organization's monthly chat and role-play pools. Resets on the 1st of each month."
        >
          <UsageManager />
        </ComponentCard>
      </div>
    </div>
  );
}
