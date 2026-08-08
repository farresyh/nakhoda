import ComponentCard from "@/components/common/ComponentCard";
import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import RecordingAnalysisHistoryManager from "@/components/roleplay/RecordingAnalysisHistoryManager";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Recording Analysis History | Nakhoda",
  description: "Past client-recording analyses — private to you, no leader visibility (docs/adr.md ADR-040 #17)",
};

export default function RecordingAnalysisHistoryPage() {
  return (
    <div>
      <PageBreadcrumb pageTitle="Recording Analysis History" />
      <div className="space-y-6">
        <ComponentCard
          title="Your Recordings"
          desc="Upload a real client-meeting recording for a coaching breakdown, or review a past one. Private to you — your leader can't see these."
        >
          <RecordingAnalysisHistoryManager />
        </ComponentCard>
      </div>
    </div>
  );
}
