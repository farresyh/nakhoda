import ComponentCard from "@/components/common/ComponentCard";
import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import KnowledgeItemForm from "@/components/leader/knowledge-items/KnowledgeItemForm";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Add Knowledge Item | Nakhoda",
  description: "Create a new knowledge item",
};

export default function NewKnowledgeItemPage() {
  return (
    <div>
      <PageBreadcrumb pageTitle="Add Knowledge Item" />
      <div className="space-y-6">
        <ComponentCard title="Add Knowledge Item">
          <KnowledgeItemForm />
        </ComponentCard>
      </div>
    </div>
  );
}
