"use client";
import React from "react";
import { useRouter, usePathname } from "next/navigation";
import { X } from "lucide-react";
import { useSidebar } from "@/context/SidebarContext";
import { useAuth } from "@/context/AuthContext";
import { getMobileLandingPath, getMobileNavSplit } from "./navItems";

/**
 * docs/adr.md ADR-048 Decision #7 — the bottom-sheet opened by the
 * bottom-tab-bar's center "More" slot. New component, not a reuse of the old
 * hamburger drawer overlay. Lists whatever getMobileNavSplit() didn't pin for
 * this role (Knowledge Management/Usage/Settings for a leader, Calculators
 * for either role when the org has it enabled, etc.) — module/custom pages
 * always land here per Decision #5, never as a pinned tab.
 */
export default function MoreSheet() {
  const { isMoreSheetOpen, closeMoreSheet } = useSidebar();
  const { user } = useAuth();
  const router = useRouter();
  const pathname = usePathname();

  if (!isMoreSheetOpen) return null;

  const isLeader = user?.role === "leader";
  const enabledModules = user?.organization?.enabled_modules ?? [];
  const { overflow } = getMobileNavSplit(user?.role, enabledModules);

  function go(path: string | undefined) {
    if (!path) return;
    closeMoreSheet();
    router.push(path);
  }

  return (
    <div className="fixed inset-0 z-999999 sm:hidden" role="dialog" aria-modal="true" aria-label="More">
      <div className="absolute inset-0 bg-gray-900/50" onClick={closeMoreSheet} />
      <div className="pb-[var(--safe-bottom)] absolute inset-x-0 bottom-0 max-h-[75vh] overflow-y-auto rounded-t-2xl bg-white shadow-theme-xl dark:bg-obsidian-surface">
        <div className="sticky top-0 flex items-center justify-between border-b border-gray-200 bg-white px-5 py-4 dark:border-obsidian-outline-variant dark:bg-obsidian-surface">
          <h2 className="text-theme-sm font-semibold text-gray-800 dark:text-obsidian-on-surface">
            More
          </h2>
          <button
            onClick={closeMoreSheet}
            aria-label="Close"
            className="flex h-9 w-9 items-center justify-center rounded-full text-gray-500 hover:bg-gray-100 dark:text-obsidian-on-surface-variant dark:hover:bg-obsidian-surface-container"
          >
            <X size={20} />
          </button>
        </div>
        <ul className="flex flex-col gap-1 p-3">
          {overflow.map((nav) => {
            const landingPath = getMobileLandingPath(nav, isLeader);
            const active =
              landingPath === pathname ||
              nav.subItems?.some((sub) => sub.path === pathname);
            return (
              <li key={nav.name}>
                <button
                  onClick={() => go(landingPath)}
                  className={`flex w-full items-center gap-3 rounded-lg px-3 py-3 text-left text-theme-sm font-medium ${
                    active
                      ? "bg-brand-50 text-brand-800 dark:bg-brand-500/[0.12] dark:text-brand-400"
                      : "text-gray-700 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-white/5"
                  }`}
                >
                  <span className="text-gray-500 dark:text-gray-400">{nav.icon}</span>
                  {nav.name}
                </button>
              </li>
            );
          })}
        </ul>
      </div>
    </div>
  );
}
