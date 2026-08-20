import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import TeachTheAssistantClient from "@/components/leader/knowledge-builder/TeachTheAssistantClient";
import GroupPillNav from "@/layout/GroupPillNav";
import { navItems } from "@/layout/navItems";
import { Metadata } from "next";
import React, { Suspense } from "react";

export const metadata: Metadata = {
  title: "Teach the Assistant | Nakhoda",
  description:
    "AI Knowledge Builder + Scenario Builder — teach the assistant new knowledge or a role-play scenario through chat (BUILD-1..9 ADR-035, ADR-071)",
};

const knowledgeManagementItems = navItems.find((n) => n.name === "Knowledge Management")!.subItems!;

export default function KnowledgeBuilderPage() {
  return (
    <div>
      <PageBreadcrumb pageTitle="Teach the Assistant" />
      <GroupPillNav items={knowledgeManagementItems} />
      {/* useSearchParams (reading ?conversation=) needs a Suspense boundary. */}
      <Suspense fallback={null}>
        <TeachTheAssistantClient />
      </Suspense>
    </div>
  );
}
