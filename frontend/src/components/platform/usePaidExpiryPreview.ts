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
  const [query, setQuery] = useState<ExpiryPreviewQuery>({
    // Keep the request explicit: older backends default to seven days when omitted.
    graceDays: 0, page: 1, filter: "all",
  });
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
  // In this zero-grace view only the filter and page change. Both requests
  // return whole-cohort counts; a failed request must not show stale results.
  const overview = current?.error ? undefined : outcome?.result;
  return {
    query,
    overview,
    result: current?.result,
    error: current?.error,
    loading: current === undefined,
    setFilter: (filter: ExpiryFilter) => setQuery((prev) =>
      prev.filter === filter && prev.page === 1 ? prev : { ...prev, filter, page: 1 },
    ),
    setPage: (page: number) => setQuery((prev) => prev.page === page ? prev : { ...prev, page }),
    retry: () => setVersion((prev) => prev + 1),
  };
}
