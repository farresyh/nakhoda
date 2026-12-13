"use client";

import { useEffect, useState } from "react";
import { ApiError } from "@/lib/api/client";
import {
  getPaidExpiryPreview,
  type ExpiryFilter,
  type ExpiryPreview,
  type ExpiryPreviewQuery,
} from "@/lib/api/platformExpiryPreview";

type Failure = "not_available" | "failed";
type Outcome = { query: ExpiryPreviewQuery; version: number } & (
  { result: ExpiryPreview; error?: never } | { result?: never; error: Failure }
);

export function usePaidExpiryPreview() {
  const [query, setQuery] = useState<ExpiryPreviewQuery>({ graceDays: 7, page: 1, filter: "all" });
  const [version, setVersion] = useState(0);
  const [outcome, setOutcome] = useState<Outcome>();

  useEffect(() => {
    const controller = new AbortController();
    getPaidExpiryPreview(query, controller.signal).then(
      (result) => {
        if (!controller.signal.aborted) setOutcome({ query, version, result });
      },
      (error: unknown) => {
        if (!controller.signal.aborted) setOutcome({
          query, version,
          error: error instanceof ApiError && error.status === 404 ? "not_available" : "failed",
        });
      },
    );
    return () => controller.abort();
  }, [query, version]);

  const current = outcome?.query === query && outcome.version === version ? outcome : undefined;
  // Counts are independent of filter and page, but cannot be carried over to
  // a different grace period or shown as current after a failed request.
  const overview = !current?.error && outcome?.query.graceDays === query.graceDays ? outcome.result : undefined;
  return {
    query,
    overview,
    result: current?.result,
    error: current?.error,
    loading: current === undefined,
    setGraceDays: (graceDays: number) => setQuery((prev) =>
      prev.graceDays === graceDays && prev.page === 1 ? prev : { ...prev, graceDays, page: 1 },
    ),
    setFilter: (filter: ExpiryFilter) => setQuery((prev) =>
      prev.filter === filter && prev.page === 1 ? prev : { ...prev, filter, page: 1 },
    ),
    setPage: (page: number) => setQuery((prev) => prev.page === page ? prev : { ...prev, page }),
    retry: () => setVersion((prev) => prev + 1),
  };
}
