"use client";

import { useEffect, useState } from "react";
import { ApiError } from "@/lib/api/client";
import {
  listPlatformOrganizationDirectory,
  type OrganizationDirectory,
  type OrganizationDirectoryQuery,
} from "@/lib/api/platformDirectory";

const defaults: OrganizationDirectoryQuery = {
  search: "", coverage: "all", sort: "name", direction: "asc", page: 1, perPage: 10,
};

type Outcome = {
  query: OrganizationDirectoryQuery;
  revision: number;
  result?: OrganizationDirectory;
  error?: string;
};

export function useOrganizationDirectory() {
  const [query, setQuery] = useState(defaults);
  const [revision, setRevision] = useState(0);
  const [outcome, setOutcome] = useState<Outcome>();

  useEffect(() => {
    const controller = new AbortController();
    listPlatformOrganizationDirectory(query, controller.signal).then(
      (result) => {
        if (!controller.signal.aborted) setOutcome({ query, revision, result });
      },
      (error: unknown) => {
        if (!controller.signal.aborted) {
          setOutcome({ query, revision, error: error instanceof ApiError ? error.message : "Unable to load organizations." });
        }
      },
    );
    return () => controller.abort();
  }, [query, revision]);

  const current = outcome?.query === query && outcome.revision === revision ? outcome : undefined;
  // Facets for the same search can stay visible when only the page or filter
  // changes. Never show counts from a different search.
  const facets = outcome?.query.search === query.search ? outcome.result?.directory : undefined;

  return {
    query,
    result: current?.result,
    facets,
    error: current?.error,
    loading: current === undefined,
    changeCriteria: (changes: Partial<Omit<OrganizationDirectoryQuery, "page">>) =>
      setQuery((previous) => {
        const next = { ...previous, ...changes, page: 1 };
        return (Object.keys(next) as Array<keyof OrganizationDirectoryQuery>).every((key) => next[key] === previous[key])
          ? previous
          : next;
      }),
    changePage: (page: number) => setQuery((previous) => previous.page === page ? previous : { ...previous, page }),
    refresh: () => setRevision((previous) => previous + 1),
  };
}
