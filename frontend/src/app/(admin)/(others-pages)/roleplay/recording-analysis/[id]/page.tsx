import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import RecordingAnalysisDetailClient from "@/components/roleplay/RecordingAnalysisDetailClient";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Recording Analysis | Nakhoda",
  description: "Transcript review and coaching analysis for an uploaded client recording (docs/adr.md ADR-040)",
};

export default async function RecordingAnalysisDetailPage({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;

  return (
    <div>
      <PageBreadcrumb pageTitle="Recording Analysis" />
      <RecordingAnalysisDetailClient recordingId={Number(id)} />
    </div>
  );
}
