"use client";

import { createContext, useContext, useEffect, useRef, useState, useCallback } from "react";
import { AuthUser, getMe, login as apiLogin, logout as apiLogout } from "@/lib/api/auth";
import { hasCsrfCookie } from "@/lib/api/client";
import { publicAuthPage } from "@/lib/auth/pages";

type Session = { status: "checking" | "guest" | "unavailable" } | { status: "authenticated"; user: AuthUser };
type AuthContextValue = {
  session: Session;
  user: AuthUser | null;
  login: typeof apiLogin;
  logout: () => Promise<void>;
  refresh: () => Promise<void>;
};
const AuthContext = createContext<AuthContextValue | undefined>(undefined);

async function readBrowserSession(skipPublicGuest: boolean, signal: AbortSignal): Promise<Session> {
  try {
    const user = skipPublicGuest ? null : await getMe(signal);
    return user ? { status: "authenticated", user } : { status: "guest" };
  } catch {
    return { status: "unavailable" };
  }
}

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [session, setSession] = useState<Session>({ status: "checking" });
  const pending = useRef<AbortController | null>(null);

  const probe = useCallback((skipPublicGuest = false) => {
    pending.current?.abort();
    const controller = new AbortController();
    pending.current = controller;
    return readBrowserSession(skipPublicGuest, controller.signal).then((snapshot) => {
      if (!controller.signal.aborted) setSession(snapshot);
    });
  }, []);

  useEffect(() => {
    // Fresh visitors to public auth pages have no session to recover. A
    // returning browser normally has Sanctum's CSRF cookie; it is only a
    // reason to check, never evidence of identity/role. Protected pages
    // always verify, even if JS cannot see any cookies.
    const publicGuest = publicAuthPage(window.location.pathname) !== null && !hasCsrfCookie();
    void probe(publicGuest);
    return () => pending.current?.abort();
  }, [probe]);

  const refresh = useCallback(() => probe(), [probe]);

  const login = useCallback(async (email: string, password: string) => {
    pending.current?.abort();
    // The sign-in forms decide which portal the newly created session can
    // enter, then hard-navigate. Only an independent profile read may
    // auto-forward a returning visitor on a public sign-in page.
    return apiLogin(email, password);
  }, []);

  const logout = useCallback(async () => {
    pending.current?.abort();
    await apiLogout();
    setSession({ status: "guest" });
  }, []);

  return (
    <AuthContext.Provider value={{ session, user: session.status === "authenticated" ? session.user : null, login, logout, refresh }}>
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth(): AuthContextValue {
  const context = useContext(AuthContext);
  if (!context) throw new Error("useAuth must be used within AuthProvider");
  return context;
}
