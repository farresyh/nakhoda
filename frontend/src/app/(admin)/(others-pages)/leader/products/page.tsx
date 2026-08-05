import ComponentCard from "@/components/common/ComponentCard";
import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import ProductsManager from "@/components/leader/products/ProductsManager";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Products | Nakhoda",
  description: "Manage products available for knowledge scoping (PROD-1, PROD-2)",
};

export default function ProductsPage() {
  return (
    <div>
      <PageBreadcrumb pageTitle="Products" />
      <div className="space-y-6">
        <ComponentCard
          title="Products"
          desc="Products a knowledge item can be scoped to. Deactivating a product never deletes historical knowledge or conversation links."
        >
          <ProductsManager />
        </ComponentCard>
      </div>
    </div>
  );
}
