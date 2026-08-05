import ComponentCard from "@/components/common/ComponentCard";
import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import EditKnowledgeItemClient from "@/components/leader/knowledge-items/EditKnowledgeItemClient";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Edit Knowledge Item | Nakhoda",
  description: "Edit a knowledge item",
};

export default async function EditKnowledgeItemPage({
  params,
}: {
  params: Promise<{ id: string }>;
}) {
  const { id } = await params;

  return (
    <div>
      <PageBreadcrumb pageTitle="Edit Knowledge Item" />
      <div className="space-y-6">
        <ComponentCard title="Edit Knowledge Item">
          <EditKnowledgeItemClient itemId={Number(id)} />
        </ComponentCard>
      </div>
    </div>
  );
}
