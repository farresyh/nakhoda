"use client";

import { Building2, LifeBuoy } from "lucide-react";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { DollarLineIcon, GroupIcon, PieChartIcon } from "@/icons";

// ADR-044/045/069/070: keep platform destinations separate from tenant roles
// and in one list for the desktop sidebar and mobile tab bar.
const destinations = [
  {
    href: "/platform/organizations",
    label: "Organizations",
    shortLabel: "Orgs",
    mobileName: "Orgs (Organizations)",
    icon: Building2,
  },
  {
    href: "/platform/sharing-groups",
    label: "Sharing Groups",
    shortLabel: "Groups",
    icon: GroupIcon,
  },
  {
    href: "/platform/usage-analytics",
    label: "Usage Analytics",
    shortLabel: "Usage",
    icon: PieChartIcon,
  },
  {
    href: "/platform/balance-provider",
    label: "Balance Provider",
    shortLabel: "Balance",
    icon: DollarLineIcon,
  },
  {
    href: "/platform/support-tickets",
    label: "Support Tickets",
    shortLabel: "Support",
    icon: LifeBuoy,
  },
] as const;

function currentLocation(pathname: string, href: string) {
  if (pathname === href || pathname === `${href}/`) return "page";
  // A section is active on its detail pages, but not on lookalike prefixes.
  return pathname.startsWith(`${href}/`) ? "location" : undefined;
}

export default function PlatformNavigation({ placement }: { placement: "bottom" | "sidebar" }) {
  const pathname = usePathname();
  const isBottom = placement === "bottom";

  return (
    <nav
      aria-label="Primary"
      className={
        isBottom
          ? "sticky bottom-0 z-99999 grid shrink-0 auto-cols-fr grid-flow-col border-t border-gray-200 bg-white pb-[var(--safe-bottom)] pl-[env(safe-area-inset-left,0px)] pr-[env(safe-area-inset-right,0px)] lg:hidden dark:border-obsidian-outline-variant dark:bg-obsidian-surface"
          : "flex flex-col gap-1"
      }
    >
      {destinations.map((item) => {
        const { href, label, shortLabel, icon: Icon } = item;
        const current = currentLocation(pathname, href);
        return (
          <Link
            key={href}
            href={href}
            aria-label={isBottom ? ("mobileName" in item ? item.mobileName : label) : undefined}
            aria-current={current}
            className={`flex items-center rounded-lg focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand-800 dark:focus-visible:outline-brand-400 ${
              isBottom
                ? "min-h-14 min-w-0 flex-col justify-center gap-1 px-1 py-2 text-center text-theme-xs"
                : "min-h-11 px-3 py-2 text-theme-sm"
            } ${
              current
                ? "bg-brand-50 font-semibold text-brand-800 dark:bg-brand-500/10 dark:text-brand-400"
                : "font-medium text-gray-600 hover:bg-gray-50 dark:text-obsidian-on-surface-variant dark:hover:bg-obsidian-surface-container"
            }`}
          >
            {isBottom ? (
              <>
                <Icon aria-hidden="true" focusable="false" className="size-5 shrink-0" />
                <span className="w-full wrap-anywhere">{shortLabel}</span>
              </>
            ) : label}
          </Link>
        );
      })}
    </nav>
  );
}
