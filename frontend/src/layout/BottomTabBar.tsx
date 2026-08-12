"use client";
import React from "react";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { MoreHorizontal } from "lucide-react";
import { useAuth } from "@/context/AuthContext";
import { useSidebar } from "@/context/SidebarContext";
import { getMobileLandingPath, getMobileNavSplit, type NavItem } from "./navItems";

/**
 * docs/adr.md ADR-048 — the mobile nav shell itself, below the `sm` (640px)
 * breakpoint only. Fully replaces the hamburger drawer at that width
 * (Decision #3) rather than coexisting with it — the caller is responsible
 * for not also rendering AppSidebar's drawer trigger there.
 *
 * Slot order per role (Decision #4), "More" fixed center, Profile fixed
 * right: Agent = Dashboard | Knowledge Assistant | More | Sales Role-play |
 * Profile. Leader = Dashboard | Knowledge Assistant | More | Team | Profile.
 * getMobileNavSplit()'s `pinned` array is already in this order minus
 * "More" — see that function's own comment for why.
 */
export default function BottomTabBar() {
  const { user } = useAuth();
  const { openMoreSheet, isMoreSheetOpen } = useSidebar();
  const pathname = usePathname();

  const isLeader = user?.role === "leader";
  const enabledModules = user?.organization?.enabled_modules ?? [];
  const { pinned, overflow } = getMobileNavSplit(user?.role, enabledModules);

  function isActive(nav: NavItem): boolean {
    const landingPath = getMobileLandingPath(nav, isLeader);
    return landingPath === pathname || (nav.subItems?.some((sub) => sub.path === pathname) ?? false);
  }

  const moreActive =
    isMoreSheetOpen ||
    overflow.some((nav) => isActive(nav));

  const [left, right] = [pinned.slice(0, 2), pinned.slice(2)];

  return (
    <nav
      className="pb-[var(--safe-bottom)] fixed inset-x-0 bottom-0 z-99999 flex items-stretch border-t border-gray-200 bg-white sm:hidden dark:border-obsidian-outline-variant dark:bg-obsidian-surface"
      aria-label="Primary"
    >
      {left.map((nav) => (
        <TabLink key={nav.name} nav={nav} active={isActive(nav)} isLeader={isLeader} />
      ))}

      <button
        onClick={openMoreSheet}
        aria-label="More"
        aria-haspopup="dialog"
        className={`flex flex-1 flex-col items-center justify-center gap-1 py-2 text-theme-xs font-medium ${
          moreActive
            ? "text-brand-800 dark:text-brand-400"
            : "text-gray-500 dark:text-gray-400"
        }`}
      >
        <MoreHorizontal size={22} />
        <span className="w-full truncate px-1 text-center">More</span>
      </button>

      {right.map((nav) => (
        <TabLink key={nav.name} nav={nav} active={isActive(nav)} isLeader={isLeader} />
      ))}
    </nav>
  );
}

function TabLink({ nav, active, isLeader }: { nav: NavItem; active: boolean; isLeader: boolean }) {
  const path = getMobileLandingPath(nav, isLeader);
  if (!path) return null;

  return (
    <Link
      href={path}
      className={`flex flex-1 flex-col items-center justify-center gap-1 py-2 text-theme-xs font-medium ${
        active ? "text-brand-800 dark:text-brand-400" : "text-gray-500 dark:text-gray-400"
      }`}
    >
      <span className="[&>svg]:h-5.5 [&>svg]:w-5.5">{nav.icon}</span>
      <span className="w-full truncate px-1 text-center">{nav.name}</span>
    </Link>
  );
}
