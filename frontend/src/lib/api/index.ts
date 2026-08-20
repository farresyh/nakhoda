/**
 * Barrel re-export for existing call sites (`@/lib/api`) that use functions
 * from multiple feature modules — this file itself is never imported from
 * AuthContext, root layout, or any pre-auth page (docs/adr.md ADR-072).
 * Those import directly from ./auth + ./client instead.
 */

export * from "./client";
export * from "./auth";
export * from "./rest";
