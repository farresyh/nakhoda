import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import KnowledgeBuilderChat from "@/components/leader/knowledge-builder/KnowledgeBuilderChat";
import GroupPillNav from "@/layout/GroupPillNav";
import { navItems } from "@/layout/navItems";
import { Metadata } from "next";
import React, { Suspense } from "react";

export const metadata: Metadata = {
  title: "Teach the Assistant | Nakhoda",
  description: "AI Knowledge Builder — teach the assistant new knowledge through chat (BUILD-1..9, ADR-035)",
};

const knowledgeManagementItems = navItems.find((n) => n.name === "Knowledge Management")!.subItems!;

export default function KnowledgeBuilderPage() {
  return (
    <div>
      <PageBreadcrumb pageTitle="Teach the Assistant" />
      <GroupPillNav items={knowledgeManagementItems} />
      {/* useSearchParams (reading ?conversation=) needs a Suspense boundary. */}
      <Suspense fallback={null}>
        <KnowledgeBuilderChat />
      </Suspense>
    </div>
  );
}
