/**
 * Feature-module API client barrel (leader/roleplay/faraid/platform/support) —
 * docs/adr.md ADR-072. NEVER import this file (or any domain sibling) from
 * AuthContext, root layout.tsx, or any component reachable from a pre-auth page
 * (/signin, /forgot-password, /reset-password) — it carries the full
 * endpoint surface of every feature module and must stay out of the
 * public pre-auth bundle. Auth-only code lives in ./auth + ./client.
 */

export * from "./helpers";
export * from "./knowledge";
export * from "./chat";
export * from "./roleplay";
export * from "./agents";
export * from "./platform";
export * from "./faraid";
export * from "./support";
export * from "./clients";
