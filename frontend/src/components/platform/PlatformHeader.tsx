"use client";

import Link from "next/link";
import { useState } from "react";
import { useAuth } from "@/context/AuthContext";

export default function PlatformHeader() {
  const { user, logout } = useAuth();

  const [signOutError, setSignOutError] = useState(false);

  async function handleSignOut() {
    setSignOutError(false);
    try { await logout(); } catch { setSignOutError(true); return; }
    // Hard navigation — see SignInForm.tsx's identical comment on
    // proxy.ts + Router Cache.
    window.location.href = "/platform/login";
  }

  return (
    <header className="flex items-center justify-between gap-3 border-b border-gray-200 bg-white px-4 py-2 lg:justify-end lg:px-6 lg:py-4 dark:border-obsidian-outline-variant dark:bg-obsidian-surface">
      {/* The desktop sidebar already carries the platform wordmark. */}
      <Link
        href="/platform/organizations"
        className="flex min-h-11 min-w-11 items-center rounded-md text-theme-sm font-semibold text-gray-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-800 lg:hidden dark:text-obsidian-on-surface dark:focus-visible:outline-brand-400"
      >
        Nakhoda Platform Console
      </Link>
      <div className="flex min-w-0 items-center gap-3 text-theme-xs">
        <span className="hidden min-w-0 max-w-56 truncate text-gray-500 sm:block dark:text-obsidian-on-surface-variant">
          {user?.name}
        </span>
        {signOutError && <p role="alert">Could not sign out. Please try again.</p>}
        <button
          type="button"
          onClick={handleSignOut}
          className="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center rounded-md px-2 font-medium whitespace-nowrap text-brand-800 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-800 dark:text-brand-500 dark:focus-visible:outline-brand-400"
        >
          Sign out
        </button>
      </div>
    </header>
  );
}
