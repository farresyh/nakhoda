import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import RoleplayTrainingTypesManager from "@/components/leader/roleplay-training-types/RoleplayTrainingTypesManager";
import GroupPillNav from "@/layout/GroupPillNav";
import { navItems } from "@/layout/navItems";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Role-play Training Types | Nakhoda",
  description: "Manage the training-type labels agents pick when starting a sales role-play (ROLE-2)",
};

const salesRoleplayItems = navItems.find((n) => n.name === "Sales Role-play")!.subItems!;

export default function RoleplayTrainingTypesPage() {
  return (
    <div>
      <PageBreadcrumb
        pageTitle="Role-play Training Types"
        description="Labels agents choose from when starting a role-play (Objection Handling, Closing, etc). Deactivating one never deletes past sessions that used it."
      />
      <GroupPillNav items={salesRoleplayItems} />
      <RoleplayTrainingTypesManager />
    </div>
  );
}
