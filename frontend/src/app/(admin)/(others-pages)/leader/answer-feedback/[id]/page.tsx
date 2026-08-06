import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import AnswerFeedbackDetailClient from "@/components/leader/answer-feedback/AnswerFeedbackDetailClient";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Reported Answer | Nakhoda",
  description: "Review a reported answer's thread and cited knowledge (ADR-028 #5/#6)",
};

export default async function AnswerFeedbackDetailPage({
  params,
}: {
  params: Promise<{ id: string }>;
}) {
  const { id } = await params;

  return (
    <div>
      <PageBreadcrumb pageTitle="Reported Answer" />
      <AnswerFeedbackDetailClient feedbackId={Number(id)} />
    </div>
  );
}
