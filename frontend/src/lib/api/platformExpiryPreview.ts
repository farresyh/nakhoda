import { z } from "zod";
import { leaderFetch } from "./helpers";

export const EXPIRY_STATUSES = [
  "candidate", "review", "already_suspended", "in_grace", "covered", "not_applicable",
] as const;
export const EXPIRY_PAGE_SIZE = 25;

export type ExpiryStatus = (typeof EXPIRY_STATUSES)[number];
export type ExpiryFilter = ExpiryStatus | "all";
export type ExpiryPreviewQuery = { graceDays: number; page: number; filter: ExpiryFilter };

const date = z.iso.date();
const positive = z.number().int().positive();
const nonnegative = z.number().int().nonnegative();
const item = z.object({
  id: positive,
  name: z.string(),
  code: z.string(),
  status: z.enum(EXPIRY_STATUSES),
  reason: z.string().min(1).max(100),
  paid_through: date.nullable(),
  next_period_start: date.nullable(),
});
const preview = z.object({
  as_of: date,
  grace_days: z.number().int().min(0).max(30),
  counts: z.record(z.enum(EXPIRY_STATUSES), nonnegative),
  page: positive,
  last_page: positive,
  total: nonnegative,
  items: z.array(item).max(EXPIRY_PAGE_SIZE),
});

export type ExpiryPreview = z.infer<typeof preview>;
export type ExpiryPreviewItem = z.infer<typeof item>;

export async function getPaidExpiryPreview(query: ExpiryPreviewQuery, signal?: AbortSignal): Promise<ExpiryPreview> {
  const params = new URLSearchParams({
    grace_days: String(query.graceDays), page: String(query.page), filter: query.filter,
  });
  const result = preview.safeParse(await leaderFetch<unknown>(
    `/api/platform/subscription-expiry-preview?${params}`,
    { method: "GET", cache: "no-store", signal },
  ));
  // An invalid/mixed response is not evidence that zero organizations need review.
  if (
    !result.success ||
    result.data.grace_days !== query.graceDays ||
    (query.graceDays === 0 && (
      result.data.counts.in_grace !== 0 || result.data.items.some((item) => item.status === "in_grace")
    ))
  ) {
    throw new Error("Invalid expiry preview response.");
  }
  return result.data;
}
