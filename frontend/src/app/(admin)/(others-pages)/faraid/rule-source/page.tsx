import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import FaraidRuleSourceInfo from "@/components/faraid/FaraidRuleSourceInfo";
import GroupPillNav from "@/layout/GroupPillNav";
import { navItems } from "@/layout/navItems";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Faraid Rule & Source Information | Nakhoda",
  description: "Active rule profile and its governance source register (docs/adr.md ADR-054 #5)",
};

const faraidItems = navItems.find((n) => n.name === "Faraid Calculator")!.subItems!;

export default function FaraidRuleSourcePage() {
  return (
    <div>
      <PageBreadcrumb pageTitle="Faraid Calculator" />
      <GroupPillNav items={faraidItems} />
      <FaraidRuleSourceInfo />
    </div>
  );
}
