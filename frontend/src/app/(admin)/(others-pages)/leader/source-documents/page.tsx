import ComponentCard from "@/components/common/ComponentCard";
import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import SourceDocumentsManager from "@/components/leader/source-documents/SourceDocumentsManager";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Document Ingestion | Nakhoda",
  description: "Upload or paste documents to generate knowledge drafts (DOC-1..DOC-9)",
};

export default function SourceDocumentsPage() {
  return (
    <div>
      <PageBreadcrumb pageTitle="Document Ingestion" />
      <div className="space-y-6">
        <ComponentCard
          title="Document Ingestion"
          desc="Upload a file or paste text — it's turned into a draft knowledge item automatically. AI suggestions fill in the details, but every draft still needs your review before it publishes."
        >
          <SourceDocumentsManager />
        </ComponentCard>
      </div>
    </div>
  );
}
