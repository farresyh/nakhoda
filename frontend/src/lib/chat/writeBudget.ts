/**
 * ADR-098 — the write that makes a turn's fate durable is NOT part of the
 * request budget.
 *
 * The request budget bounds preparation and generation (ADR-092). If the same
 * signal also bounded the persistence write, a turn whose text finished at
 * 239 s could never be saved: the budget would abort mid-save, all retries
 * would abort instantly, and the sweep would record a completed answer as a
 * failure. Persistence therefore gets its own fixed clock, deliberately
 * ignoring the caller's budget.
 *
 * One owner: both the answered save and the failure marker use this.
 */
export const WRITE_TIMEOUT_MS = 10_000;

export function persistenceSignal(): AbortSignal {
  return AbortSignal.timeout(WRITE_TIMEOUT_MS);
}
