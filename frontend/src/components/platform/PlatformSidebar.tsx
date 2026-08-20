"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";

// docs/adr.md ADR-044 #3 — deliberately its own small component, not
// AppSidebar reused with a different nav list: AppSidebar is tightly
// coupled to leader/agent concerns (leaderOnly filtering, collapse/hover
// state via SidebarContext, dropdown groups). The founder flagged more
// platform pages coming (analytics, a dedicated payment view) — real
// sidebar shell now, kept simple (always-expanded, no collapse).
// docs/adr.md ADR-045 #1 — "Sharing Groups" second, right after
// "Organizations" (assigning an org still happens on that page's detail
// view, this page only manages the group entity itself).
// docs/adr.md ADR-069 #2/#7/#8 — "Usage Analytics" and "Balance Provider"
// are their own top-level pages, deliberately NOT tabs on Organization
// detail (founder: that page is already dense).
// Exported so PlatformBottomTabBar.tsx (the lg:hidden mobile equivalent)
// reads the same list — one place to add a page, both nav surfaces stay
// in sync automatically.
export const NAV_ITEMS = [
  { href: "/platform/organizations", label: "Organizations" },
  { href: "/platform/sharing-groups", label: "Sharing Groups" },
  { href: "/platform/usage-analytics", label: "Usage Analytics" },
  { href: "/platform/balance-provider", label: "Balance Provider" },
  // docs/adr.md ADR-070 — support tickets from every org, one place.
  { href: "/platform/support-tickets", label: "Support Tickets" },
];

export default function PlatformSidebar() {
  const pathname = usePathname();

  return (
    <aside className="fixed left-0 top-0 z-40 hidden h-screen w-[var(--sidebar-width-expanded)] flex-col border-r border-gray-200 bg-white px-5 py-6 lg:flex dark:border-obsidian-outline-variant dark:bg-obsidian-surface">
      <div className="mb-8">
        <span className="text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">Nakhoda</span>
        <span className="ml-2 text-theme-xs text-gray-400 dark:text-obsidian-outline">Platform Console</span>
      </div>
      <nav className="flex flex-col gap-1">
        {NAV_ITEMS.map((item) => {
          const active = pathname.startsWith(item.href);
          return (
            <Link
              key={item.href}
              href={item.href}
              className={`rounded-lg px-3 py-2 text-theme-sm font-medium ${
                active
                  ? "bg-brand-50 text-brand-800 dark:text-brand-500 dark:bg-brand-500/10"
                  : "text-gray-600 hover:bg-gray-50 dark:text-obsidian-on-surface-variant dark:hover:bg-obsidian-surface-container"
              }`}
            >
              {item.label}
            </Link>
          );
        })}
      </nav>
    </aside>
  );
}
