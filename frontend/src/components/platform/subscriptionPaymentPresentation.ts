import type { PaymentCoverage } from "@/lib/api/platformPayments";

export const PAYMENT_TIERS = { "1": "Tier 1", "2": "Tier 2", "3": "Tier 3", custom: "Unlimited" } as const;

export const detailSelectClassName =
  "h-11 w-full rounded-md border border-gray-300 bg-white px-3 text-sm text-gray-800 shadow-theme-xs focus:border-brand-300 focus:ring-3 focus:ring-brand-500/10 disabled:opacity-60 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90";

const myDate = new Intl.DateTimeFormat("en-MY", {
  day: "numeric", month: "short", year: "numeric", timeZone: "UTC",
});

const myTime = new Intl.DateTimeFormat("en-MY", {
  dateStyle: "medium", timeStyle: "short", timeZone: "Asia/Kuala_Lumpur",
});

export function paymentDateInput(value: string): string {
  return /^\d{4}-\d{2}-\d{2}/.test(value) ? value.slice(0, 10) : "";
}

export function paymentDateLabel(value: string): string {
  const day = paymentDateInput(value);
  const date = new Date(day + "T00:00:00Z");
  return Number.isNaN(date.getTime()) ? "—" : myDate.format(date);
}

export function paymentPeriodLabel(payment: PaymentCoverage): string {
  return `${paymentDateLabel(payment.period_start)} – ${paymentDateLabel(payment.period_end)}`;
}

export function auditTimeLabel(value: string): string {
  const timestamp = new Date(value);
  return Number.isNaN(timestamp.getTime()) ? "Time unavailable" : `${myTime.format(timestamp)} MYT`;
}
