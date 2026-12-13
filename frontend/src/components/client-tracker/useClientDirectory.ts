"use client";

import { useEffect, useState } from "react";
import { ApiError } from "@/lib/api/client";
import { listClientDirectory, type ClientDirectoryPage, type ClientDirectoryQuery } from "@/lib/api/clients";

type DirectoryState = {
  query: ClientDirectoryQuery;
  revision: number;
  result?: ClientDirectoryPage;
  error?: string;
};

const initialQuery: ClientDirectoryQuery = {
  search: "", policy: "", payment: "", sort: "date", direction: "desc", page: 1, perPage: 10,
};

export function useClientDirectory() {
  const [query, setQuery] = useState(initialQuery);
  const [revision, setRevision] = useState(0);
  const [outcome, setOutcome] = useState<DirectoryState>();

  useEffect(() => {
    const controller = new AbortController();
    const timeout = setTimeout(async () => {
      try {
        const result = await listClientDirectory(query, controller.signal);
        if (controller.signal.aborted) return;
        if (query.page > result.directory.last_page) {
          // An action or another tab may remove the last row of this page.
          setQuery((current) => current === query ? { ...current, page: result.directory.last_page } : current);
          return;
        }
        setOutcome({ query, revision, result });
      } catch (error) {
        if (!controller.signal.aborted) {
          setOutcome({
            query, revision,
            error: error instanceof ApiError ? error.message : "Unable to load client records.",
          });
        }
      }
    }, query.search ? 250 : 0);
    return () => {
      clearTimeout(timeout);
      controller.abort();
    };
  }, [query, revision]);

  // During refresh (e.g. after Save), only this exact page can remain visible.
  // Never show data from a different search, sort, filter or page.
  const samePage = outcome?.query === query ? outcome : undefined;
  const current = samePage?.revision === revision ? samePage : undefined;

  return {
    query,
    result: samePage?.result,
    error: current?.error,
    pending: current === undefined,
    hasSettled: outcome !== undefined,
    changeCriteria: (criteria: Partial<Omit<ClientDirectoryQuery, "page">>) =>
      setQuery((previous) => ({ ...previous, ...criteria, page: 1 })),
    changePage: (page: number) => setQuery((previous) => previous.page === page ? previous : { ...previous, page }),
    refresh: () => setRevision((previous) => previous + 1),
  };
}
