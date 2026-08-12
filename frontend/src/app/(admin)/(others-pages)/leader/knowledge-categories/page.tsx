import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import KnowledgeCategoriesManager from "@/components/leader/knowledge-categories/KnowledgeCategoriesManager";
import GroupPillNav from "@/layout/GroupPillNav";
import { navItems } from "@/layout/navItems";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Knowledge Categories | Nakhoda",
  description: "Manage knowledge categories (PROD-3)",
};

const knowledgeManagementItems = navItems.find((n) => n.name === "Knowledge Management")!.subItems!;

export default function KnowledgeCategoriesPage() {
  return (
    <div>
      <PageBreadcrumb
        pageTitle="Knowledge Categories"
        description="Categories used to organize the Knowledge Library. Use the arrows to control display order; deactivating a category never deletes historical knowledge."
      />
      <GroupPillNav items={knowledgeManagementItems} />
      <KnowledgeCategoriesManager />
    </div>
  );
}
