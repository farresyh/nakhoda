"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { NAV_ITEMS } from "./PlatformSidebar";

/**
 * Bug #4 (2026-08-21 support-ticket batch) — PlatformSidebar.tsx is
 * `hidden lg:flex`, and PlatformHeader.tsx's own `lg:hidden` mobile header
 * was sign-out-only (its own comment admitted "there's no sidebar below
 * lg" without ever adding real nav there). Below `lg`, the founder had no
 * way to reach Sharing Groups/Usage Analytics/Balance Provider/Support
 * Tickets at all.
 *
 * Deliberately its own small component, not BottomTabBar.tsx reused —
 * same reasoning PlatformSidebar.tsx already gives for not reusing
 * AppSidebar: that component (and its pinned/overflow "More" sheet split)
 * is built around Agent/Leader role logic via useAuth()/navItems.tsx,
 * or a single platform_admin role with 5 flat items, so a small dedicated
 * bar is more compatible than threading a third role through machinery
 * built for two. Breakpoint is `lg` (not BottomTabBar's `sm`) to match
 * PlatformSidebar/PlatformHeader's own existing threshold — using `sm`
 * here would just move the gap to the sm–lg (tablet) range instead of
 * closing it.
 */
export default function PlatformBottomTabBar() {
  const pathname = usePathname();

  return (
    <nav
      className="pb-[var(--safe-bottom)] fixed inset-x-0 bottom-0 z-99999 flex items-stretch border-t border-gray-200 bg-white lg:hidden dark:border-obsidian-outline-variant dark:bg-obsidian-surface"
      aria-label="Primary"
    >
      {NAV_ITEMS.map((item) => {
        const active = pathname.startsWith(item.href);
        return (
          <Link
            key={item.href}
            href={item.href}
            className={`flex flex-1 flex-col items-center justify-center gap-1 px-1 py-2 text-center text-theme-xs font-medium ${
              active ? "text-brand-800 dark:text-brand-400" : "text-gray-500 dark:text-gray-400"
            }`}
          >
            <span className="w-full truncate">{item.label}</span>
          </Link>
        );
      })}
    </nav>
  );
}
