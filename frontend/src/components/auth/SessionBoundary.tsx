"use client";

import { useEffect, useState, type ReactNode } from "react";
import { useAuth } from "@/context/AuthContext";
import type { AuthUser } from "@/lib/api/auth";
import Button from "@/components/ui/button/Button";

type View = "agency" | "console" | "password" | "sign-in";

export function sessionDestination(view: View, user: AuthUser | null): string | null {
  if (!user) {
    if (view === "sign-in") return null;
    return view === "console" ? "/platform/login" : "/signin";
  }
  if (view === "password") return null;
  if (user.must_change_password) return "/change-password";
  const platform = user.role === "platform_admin";
  if ((view === "console" && platform) || (view === "agency" && !platform)) return null;
  return platform ? "/platform/organizations" : "/";
}

export default function SessionBoundary({ view, children }: { view: View; children: ReactNode }) {
  const { session, user, refresh } = useAuth();
  const [retrying, setRetrying] = useState(false);
  const target = session.status === "checking" || session.status === "unavailable"
    ? null : sessionDestination(view, user);

  useEffect(() => {
    // Identity transitions must not reuse a cached optimistic routing decision.
    if (target) window.location.replace(target);
  }, [target]);

  if (session.status === "unavailable") return (
    <main className="flex min-h-dvh items-center justify-center p-6">
      <section className="max-w-md space-y-4" aria-live="polite">
        <h1 className="text-lg font-semibold">We couldn’t check your session</h1>
        <p>Try again when your connection is back. You haven’t been signed out by this check.</p>
        <Button type="button" disabled={retrying} onClick={async () => {
          setRetrying(true);
          try { await refresh(); } finally { setRetrying(false); }
        }}>{retrying ? "Checking…" : "Try again"}</Button>
      </section>
    </main>
  );
  if (session.status === "checking" || target) return <p role="status" className="p-6 text-sm">Checking your session…</p>;
  return children;
}
