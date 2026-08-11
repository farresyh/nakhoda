"use client";

import React, { useEffect, useRef, useState } from "react";

interface DataTableContainerProps {
  children: React.ReactNode;
  className?: string;
  /** Set false when the table already sits inside a card that owns its own border/radius (avoids double-bordering). Default true. */
  bordered?: boolean;
}

/**
 * Shared table-scroll wrapper (replaces the `<div overflow-hidden rounded-xl border>` +
 * `<div max-w-full overflow-x-auto>` pattern previously copy-pasted per manager, see
 * design-system/MASTER.md §6/§9). Adds a right-edge fade while the table has more
 * columns off-screen, so horizontal scrollability is discoverable on touch devices.
 */
const DataTableContainer: React.FC<DataTableContainerProps> = ({
  children,
  className = "",
  bordered = true,
}) => {
  const scrollRef = useRef<HTMLDivElement>(null);
  const [canScrollRight, setCanScrollRight] = useState(false);

  useEffect(() => {
    const el = scrollRef.current;
    if (!el) return;

    const updateScrollState = () => {
      setCanScrollRight(el.scrollWidth - el.clientWidth - el.scrollLeft > 4);
    };

    updateScrollState();
    el.addEventListener("scroll", updateScrollState);
    const resizeObserver = new ResizeObserver(updateScrollState);
    resizeObserver.observe(el);

    return () => {
      el.removeEventListener("scroll", updateScrollState);
      resizeObserver.disconnect();
    };
  }, []);

  return (
    <div
      className={`relative ${
        bordered
          ? "overflow-hidden rounded-lg border border-gray-200 bg-white dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container"
          : ""
      } ${className}`}
    >
      <div ref={scrollRef} className="max-w-full overflow-x-auto">
        {children}
      </div>
      {canScrollRight && (
        <div
          className="pointer-events-none absolute inset-y-0 right-0 w-8 bg-gradient-to-l from-white to-transparent dark:from-obsidian-surface-container"
          aria-hidden="true"
        />
      )}
    </div>
  );
};

export default DataTableContainer;
