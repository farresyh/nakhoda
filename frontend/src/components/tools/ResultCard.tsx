import React from "react";

// docs/adr.md ADR-046 follow-up — shared result-card shell so all 7
// calculators render results consistently instead of each hand-rolling its
// own box (was raw TSLA hex before this pass).
export function ResultCard({
  children,
  tone = "default",
  className = "",
}: {
  children: React.ReactNode;
  tone?: "default" | "success" | "error";
  className?: string;
}) {
  const toneClasses =
    tone === "success"
      ? "border-success-200 bg-success-50 dark:border-success-500/20 dark:bg-success-500/10"
      : tone === "error"
        ? "border-error-200 bg-error-50 dark:border-error-500/20 dark:bg-error-500/10"
        : "border-gray-200 bg-white dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container";

  return <div className={`w-full min-w-0 rounded-xl border p-4 sm:p-5 ${toneClasses} ${className}`}>{children}</div>;
}

export function ResultRow({
  label,
  value,
  tag,
  bold,
  tone = "default",
}: {
  label: string;
  value: string;
  tag?: string;
  bold?: boolean;
  tone?: "default" | "success" | "error" | "warning" | "brand";
}) {
  const toneClass =
    tone === "success"
      ? "text-success-600 dark:text-success-500"
      : tone === "error"
        ? "text-error-600 dark:text-error-500"
        : tone === "warning"
          ? "text-warning-600 dark:text-orange-400"
          : tone === "brand"
            ? "text-brand-800 dark:text-brand-500"
            : "text-gray-800 dark:text-obsidian-on-surface";

  return (
    <div className="flex items-baseline justify-between gap-3 py-2.5 text-theme-sm">
      <span className="min-w-0 text-gray-500 dark:text-obsidian-on-surface-variant">
        <span>{label}</span>
        {tag && (
          <span className="ml-1.5 inline-block rounded bg-brand-50 px-1.5 py-0.5 text-[11px] font-bold text-brand-800 dark:bg-brand-500/15 dark:text-brand-500">
            {tag}
          </span>
        )}
      </span>
      <span className={`shrink-0 text-right ${bold ? "font-black" : "font-medium"} ${toneClass}`}>{value}</span>
    </div>
  );
}
