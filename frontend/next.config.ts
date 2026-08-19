import type { NextConfig } from "next";
import { withSentryConfig } from "@sentry/nextjs";

// ADR-003: Sanctum SPA cookie auth requires every browser call to Laravel to be
// same-origin from the browser's point of view. This rewrite makes Next.js act
// as a transparent proxy — Set-Cookie from Laravel passes through untouched,
// so the browser only ever "sees" this app's own origin. Never call the
// backend URL directly from client-side code; always go through /api or
// /sanctum relative paths so this proxy applies.
const BACKEND_URL = process.env.BACKEND_URL ?? "http://localhost:8000";

const nextConfig: NextConfig = {
  /* config options here */
  // Next.js 16.3.0 turned this on by default for `next build` (see
  // node_modules/next/dist/docs/.../turbopackFileSystemCache.md's version
  // history) — Vercel restoring that persistent Turbopack cache between
  // deployments hit a real bug twice this session (`__turbopack_context__.a
  // is not a function` while evaluating postcss.config.js), always on the
  // "Restored build cache from previous deployment" builds specifically —
  // local `npm run build` and GitHub CI (no persisted cross-build cache)
  // never reproduced it. Disabling this trades a bit of build speed for not
  // hitting this on a production deploy again; revisit once this Turbopack
  // feature has matured past its first-release rough edges.
  experimental: {
    turbopackFileSystemCacheForBuild: false,
  },
  async rewrites() {
    return [
      { source: "/api/:path*", destination: `${BACKEND_URL}/api/:path*` },
      { source: "/sanctum/:path*", destination: `${BACKEND_URL}/sanctum/:path*` },
    ];
  },
  webpack(config) {
    config.module.rules.push({
      test: /\.svg$/,
      use: ["@svgr/webpack"],
    });
    return config;
  },
    
    turbopack: {
      rules: {
        '*.svg': {
          loaders: ['@svgr/webpack'],
          as: '*.js',
        },
      },
    },
  
};

// ADR-031 D#16 — error tracking. Source-map upload (needs SENTRY_AUTH_TOKEN/
// SENTRY_ORG/SENTRY_PROJECT) is left unset for now — silentlySkip avoids
// failing the build until those are provisioned at deploy time.
export default withSentryConfig(nextConfig, {
  org: "jw-brothers",
  project: "nakhoda-frontend",
  silent: true,
  widenClientFileUpload: true,
  webpack: {
    treeshake: { removeDebugLogging: true },
    automaticVercelMonitors: true,
  },
});
