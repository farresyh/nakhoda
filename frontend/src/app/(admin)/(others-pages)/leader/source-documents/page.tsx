import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import SourceDocumentsManager from "@/components/leader/source-documents/SourceDocumentsManager";
import GroupPillNav from "@/layout/GroupPillNav";
import { navItems } from "@/layout/navItems";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Document Ingestion | Nakhoda",
  description: "Upload or paste documents to generate knowledge drafts (DOC-1..DOC-9)",
};

const knowledgeManagementItems = navItems.find((n) => n.name === "Knowledge Management")!.subItems!;

export default function SourceDocumentsPage() {
  return (
    <div>
      <PageBreadcrumb
        pageTitle="Document Ingestion"
        description="Upload a file or paste text — it's turned into a draft knowledge item automatically. AI suggestions fill in the details, but every draft still needs your review before it publishes."
      />
      <GroupPillNav items={knowledgeManagementItems} />
      <SourceDocumentsManager />
    </div>
  );
}
