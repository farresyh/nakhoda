"use client";

import { useSidebar } from "@/context/SidebarContext";
import SessionBoundary from "@/components/auth/SessionBoundary";
import AppHeader from "@/layout/AppHeader";
import AppSidebar from "@/layout/AppSidebar";
import Backdrop from "@/layout/Backdrop";
import BottomTabBar from "@/layout/BottomTabBar";
import React from "react";

export default function AdminLayout({
  children,
}: {
  children: React.ReactNode;
}) {
  const { isExpanded, isHovered, isMobileOpen } = useSidebar();
  // Dynamic class for main content margin based on sidebar state
  const mainContentMargin = isMobileOpen
    ? "ml-0"
    : isExpanded || isHovered
    ? "lg:ml-[var(--sidebar-width-expanded)]"
    : "lg:ml-[var(--sidebar-width-collapsed)]";

  return (
    <SessionBoundary view="agency">
      <div className="min-h-screen xl:flex">
        {/* Sidebar and Backdrop */}
        <AppSidebar />
        <Backdrop />
        {/* Main Content Area */}
        <div
          className={`flex-1 transition-all  duration-300 ease-in-out ${mainContentMargin}`}
        >
          {/* Header */}
          <AppHeader />
          {/* Page Content — bottom padding below `sm` clears the fixed
              bottom-tab-bar (ADR-048), safe-area via --safe-bottom (globals.css) */}
          <div className="p-4 pb-[calc(4rem+var(--safe-bottom))] mx-auto max-w-(--breakpoint-2xl) sm:pb-4 md:p-6">
            {children}
          </div>
        </div>
        {/* docs/adr.md ADR-048 — mobile nav shell, `sm:hidden` internally */}
        <BottomTabBar />
      </div>
    </SessionBoundary>
  );
}
