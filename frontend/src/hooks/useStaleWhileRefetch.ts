"use client";

import { DependencyList, useEffect, useRef, useState } from "react";

interface UseStaleWhileRefetchResult<T> {
  data: T;
  isLoading: boolean; // true only until the first load (ever) settles
  isRefetching: boolean; // true while a later fetch (search/filter change) is in flight
  error: string | null;
  refetch: () => void;
}

/**
 * ADR-066: keeps the previous `data` mounted (caller dims it via `isRefetching`)
 * instead of unmounting to a loading state on every dependency change —
 * `isLoading` only ever fires once, before the first fetch settles.
 */
export default function useStaleWhileRefetch<T>(
  fetcher: () => Promise<T>,
  deps: DependencyList,
  initialData: T,
  getErrorMessage: (err: unknown) => string,
  debounceMs = 250
): UseStaleWhileRefetchResult<T> {
  const [data, setData] = useState<T>(initialData);
  const [isLoading, setIsLoading] = useState(true);
  const [isRefetching, setIsRefetching] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const hasLoadedOnce = useRef(false);
  const [refetchToken, setRefetchToken] = useState(0);

  useEffect(() => {
    let cancelled = false;
    const timeout = setTimeout(async () => {
      if (hasLoadedOnce.current) {
        setIsRefetching(true);
      } else {
        setIsLoading(true);
      }
      setError(null);
      try {
        const result = await fetcher();
        if (cancelled) return;
        setData(result);
      } catch (err) {
        if (cancelled) return;
        setError(getErrorMessage(err));
      } finally {
        if (cancelled) return;
        hasLoadedOnce.current = true;
        setIsLoading(false);
        setIsRefetching(false);
      }
    }, debounceMs);

    return () => {
      cancelled = true;
      clearTimeout(timeout);
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [...deps, refetchToken]);

  return {
    data,
    isLoading,
    isRefetching,
    error,
    refetch: () => setRefetchToken((t) => t + 1),
  };
}
