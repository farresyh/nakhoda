import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import ProductsManager from "@/components/leader/products/ProductsManager";
import GroupPillNav from "@/layout/GroupPillNav";
import { navItems } from "@/layout/navItems";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Products | Nakhoda",
  description: "Manage products available for knowledge scoping (PROD-1, PROD-2)",
};

const knowledgeManagementItems = navItems.find((n) => n.name === "Knowledge Management")!.subItems!;

export default function ProductsPage() {
  return (
    <div>
      <PageBreadcrumb
        pageTitle="Products"
        description="Products a knowledge item can be scoped to. Deactivating a product never deletes historical knowledge or conversation links."
      />
      <GroupPillNav items={knowledgeManagementItems} />
      <ProductsManager />
    </div>
  );
}
