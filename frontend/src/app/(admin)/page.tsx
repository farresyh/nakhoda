import type { Metadata } from "next";
import DashboardHome from "@/components/dashboard/DashboardHome";

export const metadata: Metadata = {
  title: "Dashboard | Nakhoda",
  description: "Leader and agent home dashboard (docs/prd.md §8.1/§8.13, docs/adr.md ADR-028)",
};

export default function Home() {
  return <DashboardHome />;
}
