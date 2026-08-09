import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import KnowledgeCategoriesManager from "@/components/leader/knowledge-categories/KnowledgeCategoriesManager";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Knowledge Categories | Nakhoda",
  description: "Manage knowledge categories (PROD-3)",
};

export default function KnowledgeCategoriesPage() {
  return (
    <div>
      <PageBreadcrumb
        pageTitle="Knowledge Categories"
        description="Categories used to organize the Knowledge Library. Use the arrows to control display order; deactivating a category never deletes historical knowledge."
      />
      <KnowledgeCategoriesManager />
    </div>
  );
}
