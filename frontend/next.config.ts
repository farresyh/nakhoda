import type { NextConfig } from "next";

// ADR-003: Sanctum SPA cookie auth requires every browser call to Laravel to be
// same-origin from the browser's point of view. This rewrite makes Next.js act
// as a transparent proxy — Set-Cookie from Laravel passes through untouched,
// so the browser only ever "sees" this app's own origin. Never call the
// backend URL directly from client-side code; always go through /api or
// /sanctum relative paths so this proxy applies.
const BACKEND_URL = process.env.BACKEND_URL ?? "http://localhost:8000";

const nextConfig: NextConfig = {
  /* config options here */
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

export default nextConfig;
