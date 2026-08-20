import ComponentCard from "@/components/common/ComponentCard";
import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import RoleplayScenariosManager from "@/components/roleplay-scenarios/RoleplayScenariosManager";
import GroupPillNav from "@/layout/GroupPillNav";
import { navItems } from "@/layout/navItems";
import { Metadata } from "next";
import React, { Suspense } from "react";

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
          {/* useSearchParams (reading ?scenario= — ADR-071 #4/#6, auto-opens
              Edit for a just-generated draft) needs a Suspense boundary. */}
          <Suspense fallback={null}>
            <RoleplayScenariosManager />
          </Suspense>
        </ComponentCard>
      </div>
    </div>
  );
}
