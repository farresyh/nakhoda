import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import FaraidEstateWizard from "@/components/faraid/estate/FaraidEstateWizard";
import GroupPillNav from "@/layout/GroupPillNav";
import { navItems } from "@/layout/navItems";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Estate Workflow | Nakhoda",
  description: "Faraid Calculator — Release 1B estate workflow (docs/adr.md ADR-050)",
};

const faraidItems = navItems.find((n) => n.name === "Faraid Calculator")!.subItems!;

export default function FaraidEstateNewPage() {
  return (
    <div>
      <PageBreadcrumb pageTitle="Estate Workflow" description="Kalkulator Faraid dengan pengiraan harta pusaka bersih — anggaran sahaja, bukan pengesahan hukum rasmi." />
      <GroupPillNav items={faraidItems} />
      <FaraidEstateWizard />
    </div>
  );
}
