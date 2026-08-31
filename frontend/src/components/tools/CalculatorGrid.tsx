import React from "react";

// docs/adr.md ADR-046 follow-up — Input | Result side-by-side from tablet
// width up, single column below it. Cuts the scroll depth that stacking
// always caused on iPad/phone (agents' primary devices).
export default function CalculatorGrid({ children }: { children: React.ReactNode }) {
  return <div className="grid w-full min-w-0 gap-5 lg:grid-cols-2 lg:items-start">{children}</div>;
}
