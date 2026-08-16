import ComponentCard from "@/components/common/ComponentCard";
import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import FaraidReviewQueueManager from "@/components/faraid/FaraidReviewQueueManager";
import GroupPillNav from "@/layout/GroupPillNav";
import { navItems } from "@/layout/navItems";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Semakan Faraid | Nakhoda",
  description: "Review queue for Faraid cases (docs/adr.md ADR-058)",
};

const faraidItems = navItems.find((n) => n.name === "Faraid Calculator")!.subItems!;

// docs/adr.md ADR-058 — leader-only review queue. Route guarded server-side
// (leader middleware on GET /faraid/review-queue) and the nav sub-item is
// leaderOnly:true; agents hitting this URL directly get a 403 from the API.
export default function FaraidReviewPage() {
  return (
    <div>
      <PageBreadcrumb pageTitle="Faraid Calculator" />
      <GroupPillNav items={faraidItems} />
      <div className="space-y-6">
        <ComponentCard title="Semakan" desc="Sahkan kes yang memerlukan atau telah dikira — VERIFIED_INTERNAL.">
          <FaraidReviewQueueManager />
        </ComponentCard>
      </div>
    </div>
  );
}
