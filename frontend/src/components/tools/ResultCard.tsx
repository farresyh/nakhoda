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

  return <div className={`rounded-xl border p-5 ${toneClasses} ${className}`}>{children}</div>;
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
            : "";

  return (
    <div className="flex items-center justify-between py-2.5 text-theme-sm">
      <span className="text-gray-500 dark:text-obsidian-on-surface-variant">
        {label}
        {tag && (
          <span className="ml-1.5 rounded bg-brand-50 px-1.5 py-0.5 text-[11px] font-bold text-brand-800 dark:bg-brand-500/15 dark:text-brand-500">
            {tag}
          </span>
        )}
      </span>
      <span className={`${bold ? "font-black" : "font-medium"} ${toneClass}`}>{value}</span>
    </div>
  );
}
