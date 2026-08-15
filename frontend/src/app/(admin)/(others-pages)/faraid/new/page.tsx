import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import FaraidCalculatorForm from "@/components/faraid/FaraidCalculatorForm";
import GroupPillNav from "@/layout/GroupPillNav";
import { navItems } from "@/layout/navItems";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "New Calculation | Nakhoda",
  description: "Faraid Calculator — Release 1A (docs/adr.md ADR-049)",
};

const faraidItems = navItems.find((n) => n.name === "Faraid Calculator")!.subItems!;

export default function FaraidNewCalculationPage() {
  return (
    <div>
      <PageBreadcrumb pageTitle="New Calculation" description="Kalkulator Faraid — anggaran sahaja, bukan pengesahan hukum rasmi." />
      <GroupPillNav items={faraidItems} />
      <FaraidCalculatorForm />
    </div>
  );
}
