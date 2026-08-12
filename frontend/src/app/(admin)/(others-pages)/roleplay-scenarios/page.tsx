import ComponentCard from "@/components/common/ComponentCard";
import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import RoleplayScenariosManager from "@/components/roleplay-scenarios/RoleplayScenariosManager";
import GroupPillNav from "@/layout/GroupPillNav";
import { navItems } from "@/layout/navItems";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Sales Role-play Scenarios | Nakhoda",
  description: "Shared and personal role-play scenarios agents can start a simulated-customer session against (ROLE-4/12)",
};

const salesRoleplayItems = navItems.find((n) => n.name === "Sales Role-play")!.subItems!;

export default function RoleplayScenariosPage() {
  return (
    <div>
      <PageBreadcrumb pageTitle="Sales Role-play" />
      <GroupPillNav items={salesRoleplayItems} />
      <div className="space-y-6">
        <ComponentCard
          title="Scenarios"
          desc="Shared scenarios are set up by your leader; scenarios you create yourself stay private to you. Starting a role-play session comes next — this screen manages scenarios only for now."
        >
          <RoleplayScenariosManager />
        </ComponentCard>
      </div>
    </div>
  );
}
