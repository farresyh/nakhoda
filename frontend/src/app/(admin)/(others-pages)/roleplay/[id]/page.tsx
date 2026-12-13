import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import RoleplaySessionChat from "@/components/roleplay/RoleplaySessionChat";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Role-play Session | Nakhoda",
  description: "Sales role-play session — the AI plays the customer, grounded on approved knowledge (ROLE-1..6)",
};

export default async function RoleplaySessionPage({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;

  return (
    <div>
      <PageBreadcrumb pageTitle="Role-play Session" />
      <RoleplaySessionChat key={id} sessionId={Number(id)} />
    </div>
  );
}
