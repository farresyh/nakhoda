import React from "react";
import FormulaInfo from "./FormulaInfo";

/**
 * Shared input/form card container for calculators under `/tools`, matching
 * `ResultCard`'s surface spacing and `design-system/MASTER.md`'s `rounded-lg` scale.
 */
export function ToolCard({
  title,
  description,
  formulaTitle,
  formulaContent,
  badge,
  children,
  className = "",
}: {
  title: string;
  description?: string;
  formulaTitle?: string;
  formulaContent?: React.ReactNode;
  badge?: React.ReactNode;
  children: React.ReactNode;
  className?: string;
}) {
  return (
    <div
      className={`w-full min-w-0 rounded-lg border border-gray-200 bg-white p-4 sm:p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container ${className}`}
    >
      <div className="mb-1 flex items-center justify-between gap-2">
        <div className="flex flex-wrap items-center gap-2">
          <h4 className="text-base sm:text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">{title}</h4>
          {badge}
        </div>
        {formulaContent && <FormulaInfo title={formulaTitle ?? title}>{formulaContent}</FormulaInfo>}
      </div>
      {description && (
        <p className="mb-4 text-theme-xs sm:text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
          {description}
        </p>
      )}
      {children}
    </div>
  );
}
