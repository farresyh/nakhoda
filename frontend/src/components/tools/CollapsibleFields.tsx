"use client";

import React, { useState } from "react";
import { ChevronDown } from "lucide-react";

// docs/adr.md ADR-046 follow-up — hides rarely-filled fields (e.g. PTPTN,
// personal loan) behind a toggle so the default form is shorter to scroll
// through on iPad/phone. Nothing is removed — just collapsed by default.
export default function CollapsibleFields({ label, children }: { label: string; children: React.ReactNode }) {
  const [open, setOpen] = useState(false);

  return (
    <div className="mt-2">
      <button
        type="button"
        onClick={() => setOpen(!open)}
        className="flex items-center gap-1.5 text-theme-sm font-bold text-brand-800 dark:text-brand-500"
      >
        <ChevronDown size={16} className={`transition-transform ${open ? "rotate-180" : ""}`} />
        {label}
      </button>
      {open && <div className="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">{children}</div>}
    </div>
  );
}
