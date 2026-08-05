import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import UnansweredQuestionsListManager from "@/components/leader/unanswered-questions/UnansweredQuestionsListManager";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Unanswered Questions | Nakhoda",
  description: "Review questions the assistant couldn't answer (UQ-1..UQ-13)",
};

export default function UnansweredQuestionsPage() {
  return (
    <div>
      <PageBreadcrumb pageTitle="Unanswered Questions" />
      <UnansweredQuestionsListManager />
    </div>
  );
}
