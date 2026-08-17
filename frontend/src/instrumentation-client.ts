import * as Sentry from "@sentry/nextjs";

// ADR-031 D#16 — error tracking, browser runtime. NEXT_PUBLIC_ prefix
// required since this file runs client-side (bundled into the browser).
// Empty DSN = SDK no-op, safe for local dev.
Sentry.init({
  dsn: process.env.NEXT_PUBLIC_SENTRY_DSN,
  tracesSampleRate: 1,
});

// Required by the SDK to instrument client-side route transitions.
export const onRouterTransitionStart = Sentry.captureRouterTransitionStart;
