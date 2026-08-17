"use client";

import * as Sentry from "@sentry/nextjs";
import NextError from "next/error";
import { useEffect } from "react";

// ADR-031 D#16 — catches render errors that escape every route's own
// error.tsx (there isn't one yet). Required by Sentry to see top-level
// App Router crashes, not just server/API errors.
export default function GlobalError({ error }: { error: Error & { digest?: string } }) {
  useEffect(() => {
    Sentry.captureException(error);
  }, [error]);

  return (
    <html>
      <body>
        <NextError statusCode={0} />
      </body>
    </html>
  );
}
