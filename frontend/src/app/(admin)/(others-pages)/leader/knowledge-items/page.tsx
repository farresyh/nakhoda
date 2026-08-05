import ComponentCard from "@/components/common/ComponentCard";
import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import KnowledgeItemsListManager from "@/components/leader/knowledge-items/KnowledgeItemsListManager";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Knowledge Library | Nakhoda",
  description: "Manage knowledge items (KNOW-1, KNOW-2, KNOW-7)",
};

export default function KnowledgeItemsPage() {
  return (
    <div>
      <PageBreadcrumb pageTitle="Knowledge Library" />
      <div className="space-y-6">
        <ComponentCard
          title="Knowledge Library"
          desc="Draft, published, and archived knowledge. Only items that were never published can be deleted — anything that went live is archived instead, to keep its history intact."
        >
          <KnowledgeItemsListManager />
        </ComponentCard>
      </div>
    </div>
  );
}
