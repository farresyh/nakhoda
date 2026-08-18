"use client";

import React from "react";
import Link from "next/link";

interface IconActionButtonProps {
  icon: React.ReactNode;
  label: string;
  showLabel?: boolean;
  href?: string;
  onClick?: () => void;
  disabled?: boolean;
  tone?: "default" | "danger";
  className?: string;
}

const TONE_CLASSES: Record<"default" | "danger", string> = {
  default:
    "text-gray-500 hover:text-brand-800 dark:text-obsidian-on-surface-variant dark:hover:text-brand-500",
  danger: "text-gray-500 hover:text-error-500 dark:text-obsidian-on-surface-variant",
};

/**
 * ADR-066/067: single place enforcing icon-action accessible-name + 44px tap
 * target (MASTER.md §12) instead of each manager hand-rolling `title=` only.
 */
export default function IconActionButton({
  icon,
  label,
  showLabel = false,
  href,
  onClick,
  disabled = false,
  tone = "default",
  className = "",
}: IconActionButtonProps) {
  const sizeClasses = showLabel
    ? "min-h-11 gap-1.5 px-1 text-theme-xs"
    : "min-h-11 min-w-11 justify-center";

  const classes = `inline-flex items-center rounded-md ${sizeClasses} ${TONE_CLASSES[tone]} ${
    disabled ? "cursor-not-allowed opacity-50" : ""
  } ${className}`;

  const content = (
    <>
      <span aria-hidden="true" className="flex items-center">
        {icon}
      </span>
      {showLabel && <span>{label}</span>}
    </>
  );

  if (href) {
    return (
      <Link href={href} aria-label={label} className={classes}>
        {content}
      </Link>
    );
  }

  return (
    <button
      type="button"
      aria-label={label}
      onClick={onClick}
      disabled={disabled}
      className={classes}
    >
      {content}
    </button>
  );
}
