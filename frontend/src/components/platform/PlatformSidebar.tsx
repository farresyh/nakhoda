"use client";

import PlatformNavigation from "./PlatformNavigation";

export default function PlatformSidebar() {
  return (
    <aside className="fixed left-0 top-0 z-40 hidden h-screen w-[var(--sidebar-width-expanded)] flex-col border-r border-gray-200 bg-white px-5 py-6 lg:flex dark:border-obsidian-outline-variant dark:bg-obsidian-surface">
      <div className="mb-8">
        <span className="text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">Nakhoda</span>
        <span className="ml-2 text-theme-xs text-gray-400 dark:text-obsidian-outline">Platform Console</span>
      </div>
      <PlatformNavigation placement="sidebar" />
    </aside>
  );
}
