"use client";

import SessionBoundary from "@/components/auth/SessionBoundary";
import PlatformSidebar from "@/components/platform/PlatformSidebar";
import PlatformHeader from "@/components/platform/PlatformHeader";
import PlatformNavigation from "@/components/platform/PlatformNavigation";

export default function PlatformGuardedLayout({ children }: { children: React.ReactNode }) {
  return (
    <SessionBoundary view="console">
      <div className="flex min-h-dvh flex-col lg:flex-row">
        <PlatformSidebar />
        <div className="min-w-0 flex-1 lg:ml-[var(--sidebar-width-expanded)]">
          <PlatformHeader />
          <main className="mx-auto max-w-(--breakpoint-2xl) p-4 md:p-6">{children}</main>
        </div>
        <PlatformNavigation placement="bottom" />
      </div>
    </SessionBoundary>
  );
}
