import type { AuthUser } from "@/lib/api/auth";

export const MAJESTIC_ACP_MODULE = { key: "majestic_acp", label: "Jadual Anggaran ACP — FWD Majestic (requires JW calculators)" } as const;

/** UI entitlement against the signed-in profile; the brochure's schedule is public. */
export function canUseMajesticAcp(user: AuthUser | null): boolean {
  if (
    !user ||
    user.status !== "active" ||
    user.organization_id === null ||
    user.must_change_password ||
    (user.role !== "agent" && user.role !== "leader")
  ) return false;

  if (!user.organization) return false;
  // Older API versions know only organization-level enrollment.
  if (user.capabilities !== undefined) return user.capabilities?.majestic_acp === true;
  const modules = user.organization.enabled_modules;
  return Array.isArray(modules) && modules.includes("jw_calculators") && modules.includes(MAJESTIC_ACP_MODULE.key);
}

/** A denied ACP bookmark must not silently fall through to an unrelated calculator. */
export function calculatorView(user: AuthUser | null, requested: string | null) {
  if (!user) return "checking";
  if (!canUseMajesticAcp(user)) return requested === MAJESTIC_ACP_MODULE.key ? "acp-unavailable" : "legacy";
  return user.organization?.enabled_modules?.includes("jw_calculators") ? "suite-acp" : "acp-only";
}
