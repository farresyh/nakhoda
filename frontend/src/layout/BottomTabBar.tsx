"use client";

import { useEffect, useId, useState } from "react";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { MoreHorizontal } from "lucide-react";
import { useAuth } from "@/context/AuthContext";
import MoreSheet from "./MoreSheet";
import { getMobileLandingPath, getMobileNavCurrent, getMobileNavSplit, type NavItem } from "./navItems";

// ADR-048: five equal slots below Tailwind's sm breakpoint. Longer desktop
// names remain accessible; compact visible labels fit a 320px screen.
const NAV_SLOT = "flex min-h-14 min-w-0 flex-col items-center justify-center gap-1 px-0.5 py-2 text-[11px] leading-4 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand-800 dark:focus-visible:outline-brand-400";
const ACTIVE = "font-semibold text-brand-800 dark:text-brand-400";
const IDLE = "font-medium text-gray-600 dark:text-gray-400";

export default function BottomTabBar() {
  const { user } = useAuth();
  const pathname = usePathname();
  const sheetId = useId();
  const [open, setOpen] = useState(false);

  useEffect(() => {
    // A portalled modal isn't hidden by the nav's CSS when resizing. Close
    // through the same lifecycle so desktop is never left focus/scroll locked.
    const sidebarBreakpoint = window.matchMedia("(min-width: 40rem)");
    const close = () => setOpen(false);
    sidebarBreakpoint.addEventListener("change", close);
    window.addEventListener("popstate", close);
    return () => {
      sidebarBreakpoint.removeEventListener("change", close);
      window.removeEventListener("popstate", close);
    };
  }, []);

  const isLeader = user?.role === "leader";
  const enabledModules = user?.organization?.enabled_modules ?? [];
  const { pinned, overflow } = getMobileNavSplit(user?.role, enabledModules, user?.capabilities?.majestic_acp === true);

  const current = (nav: NavItem) => getMobileNavCurrent(nav, pathname, isLeader, enabledModules);
  const moreActive = open || overflow.some((nav) => current(nav));
  const renderTab = (nav: NavItem) => {
    const href = getMobileLandingPath(nav, isLeader, enabledModules);
    if (!href) return null;
    const ariaCurrent = current(nav);
    const label = nav.mobileLabel ?? nav.name;
    return (
      <Link
        key={nav.name}
        href={href}
        aria-label={label === nav.name ? undefined : nav.name}
        aria-current={ariaCurrent}
        className={`${NAV_SLOT} ${ariaCurrent ? ACTIVE : IDLE}`}
      >
        <span aria-hidden="true" className="[&>svg]:h-5.5 [&>svg]:w-5.5">{nav.icon}</span>
        <span className="w-full truncate text-center">{label}</span>
      </Link>
    );
  };

  return (
    <>
      <nav
        className="pb-[var(--safe-bottom)] fixed inset-x-0 bottom-0 z-99999 grid grid-cols-5 border-t border-gray-200 bg-white sm:hidden dark:border-obsidian-outline-variant dark:bg-obsidian-surface"
        aria-label="Primary"
      >
        {pinned.slice(0, 2).map(renderTab)}
        <button
          type="button"
          onClick={(event) => {
            // Ensure Dialog captures this as its focus-return target even
            // on browsers that do not naturally focus tapped buttons.
            event.currentTarget.focus({ preventScroll: true });
            setOpen(true);
          }}
          aria-haspopup="dialog"
          aria-expanded={open}
          aria-controls={open ? sheetId : undefined}
          className={`${NAV_SLOT} ${moreActive ? ACTIVE : IDLE}`}
        >
          <MoreHorizontal size={22} aria-hidden="true" />
          <span className="w-full truncate text-center">More</span>
        </button>
        {pinned.slice(2).map(renderTab)}
      </nav>
      <MoreSheet
        id={sheetId}
        isOpen={open}
        onClose={() => setOpen(false)}
        items={overflow}
        pathname={pathname}
        isLeader={isLeader}
        enabledModules={enabledModules}
      />
    </>
  );
}
