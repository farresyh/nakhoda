"use client";
import React from "react";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { useAuth } from "@/context/AuthContext";
import type { SubNavItem } from "./navItems";

/**
 * docs/adr.md ADR-048 Decision #8 — the pill/segmented switcher shown atop a
 * group's landing page (Sales Role-play, Knowledge Management) on mobile.
 * Reuses ToolsClient.tsx's AE Tools/AE Plan pill *look*, not its code — each
 * pill here is a real route (Link), not a client-side state swap, since the
 * group's sub-items stay separate pages with their own data-fetching.
 * Desktop/iPad already has this via AppSidebar's submenu — mount this
 * `sm:hidden` on group landing pages only.
 *
 * `items` is passed unfiltered straight from AppSidebar.tsx's navItems
 * (single source of truth for the group's own sub-items) — filtered here by
 * role since the pages that render this are server components without
 * direct access to useAuth().
 */
export default function GroupPillNav({ items: rawItems }: { items: SubNavItem[] }) {
  const pathname = usePathname();
  const { user } = useAuth();
  const isLeader = user?.role === "leader";
  const enabledModules = user?.organization?.enabled_modules ?? [];
  const items = rawItems.filter(
    (item) => (!item.leaderOnly || isLeader) && (!item.requiresModule || enabledModules.includes(item.requiresModule))
  );

  if (items.length < 2) return null;

  return (
    // Single-row horizontal scroll, not wrap — a group with many sub-items
    // (Knowledge Management's 8) would otherwise wrap to several rows and
    // push real page content down. no-scrollbar keeps the mobile-native
    // "swipe, no visible scrollbar" feel instead of a webkit scrollbar.
    <div className="no-scrollbar mb-4 flex gap-2 overflow-x-auto sm:hidden">
      {items.map((item) => {
        const active = pathname === item.path;
        return (
          <Link
            key={item.path}
            href={item.path}
            className={`shrink-0 whitespace-nowrap rounded-lg px-3.5 py-2 text-theme-sm font-bold transition ${
              active
                ? "bg-brand-500 text-brand-950"
                : "bg-gray-100 text-gray-600 hover:bg-gray-200 dark:bg-obsidian-surface-container dark:text-obsidian-on-surface-variant dark:hover:bg-obsidian-surface-container-high"
            }`}
          >
            {item.name}
          </Link>
        );
      })}
    </div>
  );
}
