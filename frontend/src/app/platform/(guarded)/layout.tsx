"use client";

import { useEffect } from "react";
import { useRouter } from "next/navigation";
import { useAuth } from "@/context/AuthContext";
import PlatformSidebar from "@/components/platform/PlatformSidebar";
import PlatformHeader from "@/components/platform/PlatformHeader";
import PlatformBottomTabBar from "@/components/platform/PlatformBottomTabBar";

/**
 * docs/adr.md ADR-044 #3/#5. Route group only — doesn't affect the URL
 * (/platform/organizations, not /platform/(guarded)/organizations) — exists
 * purely so /platform/login sits OUTSIDE this guard while everything else
 * under /platform/* sits inside it, same pattern (admin) already uses.
 *
 * proxy.ts already redirected an unauthenticated /platform/* visitor to
 * /platform/login (coarse, cookie-presence only, can't check role) — this
 * is the precise check: a leader/agent's still-valid session landing here
 * gets redirected to "/", NOT to /platform/login (their session is
 * legitimate, just on the wrong side — compare PlatformLoginForm.tsx's
 * stricter reject, which undoes a session it just created). Redirecting to
 * /platform/login here would loop forever: proxy.ts treats any request
 * carrying the auth cookie as "authed", so it would immediately bounce that
 * request straight back to /platform/organizations — confirmed live during
 * this build's own browser testing, not just reasoned about.
 *
 * The `!user` branch (no session at all — either never logged in, or a
 * STALE nakhoda_authed cookie outliving an already-dead session, same
 * failure class ADR-043 fixed for the product side) calls logout() before
 * redirecting, for the same reason ADR-043 made /logout callable
 * unauthenticated: a stale indicator cookie that only client-side code
 * tries to route around, without ever clearing it server-side, sends every
 * subsequent request right back into this same loop.
 */
export default function PlatformGuardedLayout({ children }: { children: React.ReactNode }) {
  const { user, isLoading, logout } = useAuth();
  const router = useRouter();

  useEffect(() => {
    if (isLoading) return;
    if (!user) {
      logout().finally(() => router.replace("/platform/login"));
      return;
    }
    if (user.role !== "platform_admin") {
      router.replace("/");
    } else if (user.must_change_password) {
      // docs/adr.md ADR-065 #6 — same force-change catch as (admin)/layout.
      router.replace("/change-password");
    }
  }, [user, isLoading, router, logout]);

  if (isLoading || !user || user.role !== "platform_admin" || user.must_change_password) {
    return null;
  }

  return (
    <div className="min-h-screen lg:flex">
      <PlatformSidebar />
      <div className="flex-1 lg:ml-[var(--sidebar-width-expanded)]">
        <PlatformHeader />
        <div className="mx-auto max-w-(--breakpoint-2xl) p-4 pb-[calc(4rem+var(--safe-bottom))] md:p-6 lg:pb-6">{children}</div>
      </div>
      <PlatformBottomTabBar />
    </div>
  );
}
