import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import ToolsClient from "@/components/tools/ToolsClient";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Calculators | Nakhoda",
  description: "JW Agency's calculator suite (docs/adr.md ADR-046)",
};

export default function ToolsPage() {
  return (
    <div>
      <PageBreadcrumb pageTitle="Calculators" description="JW Agency's tools, ported from tslagroup.my." />
      <ToolsClient />
    </div>
  );
}
