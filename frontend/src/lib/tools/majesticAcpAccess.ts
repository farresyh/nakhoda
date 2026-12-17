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

  const modules = user.organization?.enabled_modules;
  return Array.isArray(modules) && modules.includes("jw_calculators") && modules.includes(MAJESTIC_ACP_MODULE.key);
}
