import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import TeamManager from "@/components/leader/agents/TeamManager";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Team | Nakhoda",
  description: "Manage agent accounts — add, edit, deactivate, reactivate (USER-1..5)",
};

export default function TeamPage() {
  return (
    <div>
      <PageBreadcrumb
        pageTitle="Team"
        description="Agent accounts for this organization. Deactivating an agent revokes access without deleting their history."
      />
      <TeamManager />
    </div>
  );
}
