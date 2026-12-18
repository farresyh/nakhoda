import React from "react";
import {
  ChatIcon,
  DocsIcon,
  GridIcon,
  UserCircleIcon,
} from "../icons/index";
import { Calculator, Drama, Gauge, LifeBuoy, Scale, Settings, Users, UserSearch } from "lucide-react";

// Plain data module (no "use client") — imported by both the client-side
// nav shell (AppSidebar/BottomTabBar/MoreSheet) and server-component pages
// (GroupPillNav's item lists). A "use client" module can only export
// components across that boundary, not arbitrary values like this array —
// keeping it here avoids the `navItems.find is not a function` build break
// that showed up the first time this lived inside AppSidebar.tsx.

export type SubNavItem = {
  name: string;
  path: string;
  pro?: boolean;
  new?: boolean;
  // Only rendered for this role; omitted entirely means visible to everyone.
  leaderOnly?: boolean;
  // docs/adr.md ADR-050 #10 — same enabled_modules gate as NavItem's own
  // requiresModule, at the sub-item level (a group's own gate, e.g.
  // faraid_calculator, still applies on top of this).
  requiresModule?: string;
};

export type NavItem = {
  name: string;
  icon: React.ReactNode;
  path?: string;
  subItems?: SubNavItem[];
  // Only rendered for this role; omitted entirely means visible to everyone.
  leaderOnly?: boolean;
  // docs/adr.md ADR-046 #6 — only rendered when the user's organization has
  // this key in enabled_modules; omitted entirely means visible to everyone.
  requiresModule?: string;
  // docs/adr.md ADR-048 — bottom-tab-bar pinned slot, mobile only (below the
  // `sm` breakpoint). Roles not listed here fall through to the "More"
  // overflow sheet instead. The desktop/iPad sidebar render ignores this
  // field entirely — only getMobileNavSplit() below reads it.
  mobilePinnedFor?: Array<"agent" | "leader">;
  mobileLabel?: string;
  // Some sections have detail routes outside their visible GroupPillNav links.
  mobileSectionPaths?: string[];
};

export const navItems: NavItem[] = [
  {
    icon: <GridIcon />,
    name: "Dashboard",
    subItems: [{ name: "Overview", path: "/", pro: false }],
    mobilePinnedFor: ["agent", "leader"],
  },
  {
    icon: <ChatIcon />,
    name: "Knowledge Assistant",
    mobileLabel: "Knowledge",
    path: "/chat",
    mobilePinnedFor: ["agent", "leader"],
  },
  {
    icon: <DocsIcon />,
    name: "Knowledge Management",
    leaderOnly: true,
    subItems: [
      { name: "Library", path: "/leader/knowledge-items" },
      { name: "Builder", path: "/leader/knowledge-builder" },
      { name: "Categories", path: "/leader/knowledge-categories" },
      { name: "Products", path: "/leader/products" },
      { name: "Document Ingestion", path: "/leader/source-documents" },
      { name: "Unanswered Questions", path: "/leader/unanswered-questions" },
      { name: "Reported Answers", path: "/leader/answer-feedback" },
      { name: "Audit Log", path: "/leader/audit-log" },
    ],
  },
  {
    icon: <Drama size={20} />,
    name: "Sales Role-play",
    mobileLabel: "Role-play",
    mobileSectionPaths: ["/roleplay"],
    subItems: [
      { name: "Scenarios", path: "/roleplay-scenarios" },
      { name: "History", path: "/roleplay/history" },
      {
        name: "Training Types",
        path: "/leader/roleplay-training-types",
        leaderOnly: true,
      },
    ],
    mobilePinnedFor: ["agent"],
  },
  {
    icon: <Calculator size={20} />,
    name: "Calculators",
    path: "/tools",
    requiresModule: "jw_calculators",
    // ADR-048 #5 — module/custom pages always live in More, never pinned.
  },
  {
    icon: <Scale size={20} />,
    name: "Faraid Calculator",
    requiresModule: "faraid_calculator",
    // ADR-049 #5 — multi-route group (GroupPillNav), same as Knowledge
    // Management/Sales Role-play, not a single-route page like Calculators.
    subItems: [
      { name: "New Calculation", path: "/faraid/new" },
      { name: "Cases", path: "/faraid/cases" },
      // ADR-050 #11 — only visible when the org also has faraid_estate.
      { name: "Estate Workflow", path: "/faraid/estate/new", requiresModule: "faraid_estate" },
      // ADR-054 #5 — PRD §7 IA's "Rule / Source Information" branch.
      { name: "Rule & Source Info", path: "/faraid/rule-source" },
      // ADR-058 — VERIFIED_INTERNAL reviewer workflow; leaders only.
      { name: "Semakan", path: "/faraid/review", leaderOnly: true },
    ],
    // ADR-048 #5 — module/custom pages always live in More, never pinned.
  },
  {
    icon: <UserSearch size={20} />,
    // docs/adr.md ADR-077 — generic feature, visible to every org (no
    // requiresModule) for both roles; ADR-048 #5 keeps it in More on mobile.
    name: "Client Tracker",
    path: "/client-tracker",
  },
  {
    icon: <Users size={20} />,
    name: "Team",
    path: "/leader/agents",
    leaderOnly: true,
    mobilePinnedFor: ["leader"],
  },
  {
    icon: <Gauge size={20} />,
    name: "Usage",
    path: "/leader/usage",
    leaderOnly: true,
  },
  {
    icon: <Settings size={20} />,
    name: "Settings",
    path: "/leader/settings",
    leaderOnly: true,
  },
  {
    icon: <LifeBuoy size={20} />,
    // docs/adr.md ADR-070 — agent+leader accessible (no leaderOnly), visibility
    // split (own tickets vs org-wide) is enforced server-side, not here.
    name: "Support",
    path: "/support",
  },
  {
    icon: <UserCircleIcon />,
    name: "User Profile",
    mobileLabel: "Profile",
    path: "/profile",
    mobilePinnedFor: ["agent", "leader"],
  },
];

// docs/adr.md ADR-048 — pinned vs overflow split for the mobile bottom-tab-bar
// shell (built by BottomTabBar/MoreSheet). Applies the same
// leaderOnly/requiresModule visibility rules the desktop sidebar already
// uses, so a role/module never sees an item here it wouldn't also see in the
// full sidebar. Array order is preserved from navItems, which is already
// ADR-048 Decision #4's tab order (Dashboard, Knowledge Assistant, then
// role-specific, then Profile) — the caller inserts the "More" slot between
// index 1 and 2 (its fixed center position) once it slices this.
export function visibleNavItems(
  role: "agent" | "leader" | "platform_admin" | undefined,
  enabledModules: string[],
  hasAcpAccess: boolean,
): NavItem[] {
  return navItems.flatMap((nav) => {
    if (nav.leaderOnly && role !== "leader") return [];
    if (!nav.requiresModule || enabledModules.includes(nav.requiresModule)) return [nav];
    // No JW suite is implied: a named leader without it receives a single ACP entry.
    return role === "leader" && hasAcpAccess && nav.requiresModule === "jw_calculators"
      ? [{ ...nav, name: "Jadual Anggaran ACP", path: "/tools?calc=majestic_acp" }] : [];
  });
}

export function getMobileNavSplit(
  role: "agent" | "leader" | "platform_admin" | undefined,
  enabledModules: string[] = [],
  hasAcpAccess = false,
): { pinned: NavItem[]; overflow: NavItem[] } {
  const isLeader = role === "leader";
  const roleKey: "agent" | "leader" = isLeader ? "leader" : "agent";

  const visible = visibleNavItems(role, enabledModules, hasAcpAccess);

  return {
    pinned: visible.filter((nav) => nav.mobilePinnedFor?.includes(roleKey)),
    overflow: visible.filter((nav) => !nav.mobilePinnedFor?.includes(roleKey)),
  };
}

// docs/adr.md ADR-048 Decision #8 — a group (>1 sub-item) has no path of its
// own on mobile; tapping it (from a pinned tab or a More-sheet row) goes to
// its first visible sub-item's route, which then renders GroupPillNav so the
// rest of the group is reachable without going back. Leaf items just use
// their own path. Same rule regardless of entry point, per Decision #8's
// "one mechanism" requirement.
export function getMobileLandingPath(nav: NavItem, isLeader: boolean, enabledModules: string[] = []): string | undefined {
  if (nav.path) return nav.path;
  const firstVisible = nav.subItems?.find(
    (sub) => (!sub.leaderOnly || isLeader) && (!sub.requiresModule || enabledModules.includes(sub.requiresModule))
  );
  return firstVisible?.path;
}

// docs/adr.md ADR-048 Decision #8 — the sub-items GroupPillNav should render
// for a given group nav item, respecting the same leaderOnly/requiresModule
// visibility rules.
export function getMobileGroupSubItems(nav: NavItem, isLeader: boolean, enabledModules: string[] = []): SubNavItem[] {
  return (
    nav.subItems?.filter(
      (sub) => (!sub.leaderOnly || isLeader) && (!sub.requiresModule || enabledModules.includes(sub.requiresModule))
    ) ?? []
  );
}

// "page" is the landing link itself; "location" marks a visible child/detail.
// Match complete path segments and keep "/" exact so Dashboard isn't always active.
export function getMobileNavCurrent(
  nav: NavItem,
  pathname: string,
  isLeader: boolean,
  enabledModules: string[] = [],
): "page" | "location" | undefined {
  const path = pathname.replace(/\/+$/, "") || "/";
  const landing = getMobileLandingPath(nav, isLeader, enabledModules)?.split("?")[0];
  if (!landing) return undefined;
  if (path === landing) return "page";

  return [
    landing,
    ...getMobileGroupSubItems(nav, isLeader, enabledModules).map((subItem) => subItem.path),
    ...(nav.mobileSectionPaths ?? []),
  ].some((section) => section !== "/" && (path === section || path.startsWith(`${section}/`)))
    ? "location"
    : undefined;
}
