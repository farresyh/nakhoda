import * as Sentry from "@sentry/nextjs";

// ADR-031 D#16 — error tracking, Edge runtime (middleware/proxy.ts if it ever
// runs on the edge). Empty DSN = SDK no-op, safe for local dev.
Sentry.init({
  dsn: process.env.SENTRY_DSN,
  tracesSampleRate: 1,
});
