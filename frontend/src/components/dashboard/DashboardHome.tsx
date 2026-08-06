"use client";

import React from "react";
import { useAuth } from "@/context/AuthContext";
import LeaderDashboard from "@/components/leader/dashboard/LeaderDashboard";
import AgentHomeDashboard from "@/components/dashboard/AgentHomeDashboard";

/**
 * "/" branches by role, one route (docs/adr.md ADR-028 #1) — not two
 * separate routes.
 */
export default function DashboardHome() {
  const { user } = useAuth();

  if (user?.role === "leader") {
    return <LeaderDashboard />;
  }

  return <AgentHomeDashboard />;
}
