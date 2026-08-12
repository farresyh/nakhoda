import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import AnswerFeedbackListManager from "@/components/leader/answer-feedback/AnswerFeedbackListManager";
import GroupPillNav from "@/layout/GroupPillNav";
import { navItems } from "@/layout/navItems";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Reported Answers | Nakhoda",
  description: "Review answers agents flagged as incorrect (DASH-5, CONV-6)",
};

const knowledgeManagementItems = navItems.find((n) => n.name === "Knowledge Management")!.subItems!;

export default function AnswerFeedbackPage() {
  return (
    <div>
      <PageBreadcrumb pageTitle="Reported Answers" />
      <GroupPillNav items={knowledgeManagementItems} />
      <AnswerFeedbackListManager />
    </div>
  );
}
