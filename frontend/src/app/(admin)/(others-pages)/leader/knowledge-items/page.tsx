import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import KnowledgeItemsListManager from "@/components/leader/knowledge-items/KnowledgeItemsListManager";
import GroupPillNav from "@/layout/GroupPillNav";
import { navItems } from "@/layout/navItems";
import { Metadata } from "next";
import React, { Suspense } from "react";

export const metadata: Metadata = {
  title: "Knowledge Library | Nakhoda",
  description: "Manage knowledge items (KNOW-1, KNOW-2, KNOW-7)",
};

const knowledgeManagementItems = navItems.find((n) => n.name === "Knowledge Management")!.subItems!;

export default function KnowledgeItemsPage() {
  return (
    <div>
      <PageBreadcrumb
        pageTitle="Knowledge Library"
        description="Draft, published, and archived knowledge. Only items that were never published can be deleted — anything that went live is archived instead, to keep its history intact."
      />
      <GroupPillNav items={knowledgeManagementItems} />
      {/* useSearchParams (reading ?source_document_id=) needs a Suspense boundary. */}
      <Suspense fallback={null}>
        <KnowledgeItemsListManager />
      </Suspense>
    </div>
  );
}
