"use client";

import Link from "next/link";
import { useAuth } from "@/context/AuthContext";

export default function PlatformHeader() {
  const { user, logout } = useAuth();

  async function handleSignOut() {
    await logout();
    // Hard navigation — see SignInForm.tsx's identical comment on
    // proxy.ts + Router Cache.
    window.location.href = "/platform/login";
  }

  return (
    <>
      {/* lg+ gets the sidebar's own branding, this header is sign-out only */}
      <header className="hidden items-center justify-end border-b border-gray-200 bg-white px-6 py-4 lg:flex dark:border-obsidian-outline-variant dark:bg-obsidian-surface">
        <HeaderActions user={user} onSignOut={handleSignOut} />
      </header>
      {/* below lg there's no sidebar (PlatformSidebar.tsx), so this is the only nav */}
      <header className="flex items-center justify-between border-b border-gray-200 bg-white px-4 py-4 lg:hidden dark:border-obsidian-outline-variant dark:bg-obsidian-surface">
        <Link href="/platform/organizations" className="text-theme-sm font-semibold text-gray-800 dark:text-obsidian-on-surface">
          Nakhoda Platform Console
        </Link>
        <HeaderActions user={user} onSignOut={handleSignOut} />
      </header>
    </>
  );
}

function HeaderActions({
  user,
  onSignOut,
}: {
  user: { name: string } | null;
  onSignOut: () => void;
}) {
  return (
    <div className="flex items-center gap-3 text-theme-xs">
      <span className="text-gray-500 dark:text-obsidian-on-surface-variant">{user?.name}</span>
      <button onClick={onSignOut} className="font-medium text-brand-800 dark:text-brand-500 hover:underline">
        Sign out
      </button>
    </div>
  );
}
