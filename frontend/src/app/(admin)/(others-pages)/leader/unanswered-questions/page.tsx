import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import UnansweredQuestionsListManager from "@/components/leader/unanswered-questions/UnansweredQuestionsListManager";
import GroupPillNav from "@/layout/GroupPillNav";
import { navItems } from "@/layout/navItems";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Unanswered Questions | Nakhoda",
  description: "Review questions the assistant couldn't answer (UQ-1..UQ-13)",
};

const knowledgeManagementItems = navItems.find((n) => n.name === "Knowledge Management")!.subItems!;

export default function UnansweredQuestionsPage() {
  return (
    <div>
      <PageBreadcrumb pageTitle="Unanswered Questions" />
      <GroupPillNav items={knowledgeManagementItems} />
      <UnansweredQuestionsListManager />
    </div>
  );
}
