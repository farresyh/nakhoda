import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import KnowledgeBuilderChat from "@/components/leader/knowledge-builder/KnowledgeBuilderChat";
import { Metadata } from "next";
import React, { Suspense } from "react";

export const metadata: Metadata = {
  title: "Teach the Assistant | Nakhoda",
  description: "AI Knowledge Builder — teach the assistant new knowledge through chat (BUILD-1..9, ADR-035)",
};

export default function KnowledgeBuilderPage() {
  return (
    <div>
      <PageBreadcrumb pageTitle="Teach the Assistant" />
      {/* useSearchParams (reading ?conversation=) needs a Suspense boundary. */}
      <Suspense fallback={null}>
        <KnowledgeBuilderChat />
      </Suspense>
    </div>
  );
}
