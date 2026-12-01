"use client";

import { useSidebar } from "@/context/SidebarContext";
import { useAuth } from "@/context/AuthContext";
import AppHeader from "@/layout/AppHeader";
import AppSidebar from "@/layout/AppSidebar";
import Backdrop from "@/layout/Backdrop";
import BottomTabBar from "@/layout/BottomTabBar";
import MoreSheet from "@/layout/MoreSheet";
import { useRouter } from "next/navigation";
import React, { useEffect } from "react";

export default function AdminLayout({
  children,
}: {
  children: React.ReactNode;
}) {
  const { isExpanded, isHovered, isMobileOpen } = useSidebar();
  const { user, isLoading, logout } = useAuth();
  const router = useRouter();

  // docs/adr.md ADR-044 #3 — a platform_admin has no organization, so
  // every leader/agent page here would either crash or render nonsense for
  // that role. Their own session is still valid, just on the wrong side —
  // redirect only, no logout (compare SignInForm.tsx's stricter reject,
  // which undoes a session it JUST created rather than one already valid
  // elsewhere). Same non-destructive redirect for a user who still owes a
  // password change (ADR-065 #6) — catch a session that landed here before
  // the flag was cleared.
  // ADR-043: if !user (stale nakhoda_authed indicator cookie outlived the
  // Laravel session), clear the indicator cookie via logout() before
  // redirecting to /signin so proxy.ts does not loop back here.
  useEffect(() => {
    if (isLoading) return;
    if (!user) {
      logout().finally(() => router.replace("/signin"));
      return;
    }
    if (user.role === "platform_admin") {
      router.replace("/platform/organizations");
    } else if (user.must_change_password) {
      router.replace("/change-password");
    }
  }, [isLoading, user, router, logout]);

  if (isLoading || !user || user.role === "platform_admin" || user.must_change_password) {
    return null;
  }

  // Dynamic class for main content margin based on sidebar state
  const mainContentMargin = isMobileOpen
    ? "ml-0"
    : isExpanded || isHovered
    ? "lg:ml-[var(--sidebar-width-expanded)]"
    : "lg:ml-[var(--sidebar-width-collapsed)]";

  return (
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
      <MoreSheet />
    </div>
  );
}
