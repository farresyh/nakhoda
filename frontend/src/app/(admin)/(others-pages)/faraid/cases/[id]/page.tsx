import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import FaraidCaseDetailClient from "@/components/faraid/FaraidCaseDetailClient";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Faraid Case | Nakhoda",
  description: "Saved Faraid calculation detail (docs/adr.md ADR-049)",
};

export default async function FaraidCaseDetailPage({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;

  return (
    <div>
      <PageBreadcrumb pageTitle="Faraid Case" />
      <FaraidCaseDetailClient caseId={Number(id)} />
    </div>
  );
}
