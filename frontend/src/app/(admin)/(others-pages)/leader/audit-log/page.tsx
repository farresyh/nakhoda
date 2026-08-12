import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import AuditLogManager from "@/components/leader/audit-log/AuditLogManager";
import GroupPillNav from "@/layout/GroupPillNav";
import { navItems } from "@/layout/navItems";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Audit Log | Nakhoda",
  description: "Searchable/filterable activity log by user, action, and entity (AUDIT-8, ADR-035)",
};

const knowledgeManagementItems = navItems.find((n) => n.name === "Knowledge Management")!.subItems!;

export default function AuditLogPage() {
  return (
    <div>
      <PageBreadcrumb pageTitle="Audit Log" />
      <GroupPillNav items={knowledgeManagementItems} />
      <AuditLogManager />
    </div>
  );
}
