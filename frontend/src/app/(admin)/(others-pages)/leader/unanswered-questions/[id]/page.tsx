import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import UnansweredQuestionDetailClient from "@/components/leader/unanswered-questions/UnansweredQuestionDetailClient";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Unanswered Question | Nakhoda",
  description: "Review an unanswered question (UQ-5, UQ-6)",
};

export default async function UnansweredQuestionDetailPage({
  params,
}: {
  params: Promise<{ id: string }>;
}) {
  const { id } = await params;

  return (
    <div>
      <PageBreadcrumb pageTitle="Unanswered Question" />
      <UnansweredQuestionDetailClient questionId={Number(id)} />
    </div>
  );
}
