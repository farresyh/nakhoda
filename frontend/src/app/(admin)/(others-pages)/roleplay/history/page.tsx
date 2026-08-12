import ComponentCard from "@/components/common/ComponentCard";
import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import RoleplayHistoryManager from "@/components/roleplay/RoleplayHistoryManager";
import GroupPillNav from "@/layout/GroupPillNav";
import { navItems } from "@/layout/navItems";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Role-play History | Nakhoda",
  description: "Past sales role-play sessions and coaching reports (ROLE-10/11)",
};

const salesRoleplayItems = navItems.find((n) => n.name === "Sales Role-play")!.subItems!;

export default function RoleplayHistoryPage() {
  return (
    <div>
      <PageBreadcrumb pageTitle="Role-play History" />
      <GroupPillNav items={salesRoleplayItems} />
      <div className="space-y-6">
        <ComponentCard title="Your Role-play Sessions" desc="View past sessions and their coaching reports, or repeat a scenario — optionally at a higher difficulty.">
          <RoleplayHistoryManager />
        </ComponentCard>
      </div>
    </div>
  );
}
