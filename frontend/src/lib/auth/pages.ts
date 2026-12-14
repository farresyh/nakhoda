/** Shared only by the optimistic route check and the public auth bootstrap. */
export function publicAuthPage(pathname: string): "sign-in" | "recovery" | null {
  if (pathname === "/signin" || pathname === "/platform/login") return "sign-in";
  if (pathname === "/forgot-password" || pathname === "/reset-password") return "recovery";
  return null;
}
