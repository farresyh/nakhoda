import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import AuditLogManager from "@/components/leader/audit-log/AuditLogManager";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Audit Log | Nakhoda",
  description: "Searchable/filterable activity log by user, action, and entity (AUDIT-8, ADR-035)",
};

export default function AuditLogPage() {
  return (
    <div>
      <PageBreadcrumb pageTitle="Audit Log" />
      <AuditLogManager />
    </div>
  );
}
