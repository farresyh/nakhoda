import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import RecordingAnalysisUploadClient from "@/components/roleplay/RecordingAnalysisUploadClient";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Analyze a Recording | Nakhoda",
  description: "Upload a real client-meeting recording for a moment-by-moment coaching breakdown (docs/adr.md ADR-040)",
};

export default function RecordingAnalysisUploadPage() {
  return (
    <div>
      <PageBreadcrumb pageTitle="Analyze a Recording" />
      <RecordingAnalysisUploadClient />
    </div>
  );
}
