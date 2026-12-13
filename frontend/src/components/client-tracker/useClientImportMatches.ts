"use client";

import { useEffect, useState } from "react";
import { findClientImportMatches, type ClientImportIdentity } from "@/lib/api/clients";

type MatchOutcome = {
  identifiers: string[];
  callerId: number;
  revision: number;
  matches?: ClientImportIdentity[];
  error?: string;
};

const NO_MATCHES: ClientImportIdentity[] = [];

export function useClientImportMatches(enabled: boolean, identifiers: string[], callerId: number) {
  const [revision, setRevision] = useState(0);
  const [outcome, setOutcome] = useState<MatchOutcome>();

  useEffect(() => {
    if (!enabled || identifiers.length === 0) return;
    const controller = new AbortController();
    findClientImportMatches(identifiers, callerId, controller.signal).then(
      (matches) => {
        if (!controller.signal.aborted) setOutcome({ identifiers, callerId, revision, matches });
      },
      () => {
        if (!controller.signal.aborted) {
          setOutcome({ identifiers, callerId, revision, error: "Could not check for existing records. Retry the duplicate check before importing." });
        }
      },
    );
    return () => controller.abort();
  }, [enabled, identifiers, callerId, revision]);

  const needsCheck = enabled && identifiers.length > 0;
  const current = needsCheck && outcome?.identifiers === identifiers &&
    outcome.callerId === callerId && outcome.revision === revision ? outcome : undefined;

  return {
    matches: needsCheck ? current?.matches ?? null : NO_MATCHES,
    error: current?.error,
    pending: needsCheck && current === undefined,
    retry: () => setRevision((previous) => previous + 1),
  };
}
