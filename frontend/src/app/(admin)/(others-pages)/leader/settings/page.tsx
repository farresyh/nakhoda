import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import SettingsManager from "@/components/leader/settings/SettingsManager";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Settings | Nakhoda",
  description: "Organisation display name, BYOK, agent-facing text (AUDIT-4, ADR-035)",
};

export default function SettingsPage() {
  return (
    <div>
      <PageBreadcrumb pageTitle="Settings" />
      <SettingsManager />
    </div>
  );
}
