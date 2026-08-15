import ComponentCard from "@/components/common/ComponentCard";
import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import FaraidCasesManager from "@/components/faraid/FaraidCasesManager";
import GroupPillNav from "@/layout/GroupPillNav";
import { navItems } from "@/layout/navItems";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Faraid Cases | Nakhoda",
  description: "Saved Faraid calculations (docs/adr.md ADR-049)",
};

const faraidItems = navItems.find((n) => n.name === "Faraid Calculator")!.subItems!;

export default function FaraidCasesPage() {
  return (
    <div>
      <PageBreadcrumb pageTitle="Faraid Calculator" />
      <GroupPillNav items={faraidItems} />
      <div className="space-y-6">
        <ComponentCard title="Cases" desc="Kes yang telah anda kira dan simpan. Setiap kes memaparkan snapshot keputusan yang tidak boleh diubah.">
          <FaraidCasesManager />
        </ComponentCard>
      </div>
    </div>
  );
}
