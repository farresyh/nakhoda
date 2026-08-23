import React, { useId, useState } from "react";
import { MultiSelect as PrimeMultiSelect } from "primereact/multiselect";

interface Option {
  value: string;
  text: string;
  selected: boolean;
}

interface MultiSelectProps {
  label: string;
  options: Option[];
  defaultSelected?: string[];
  onChange?: (selected: string[]) => void;
  disabled?: boolean;
}

// ADR-076: PrimeReact primitive (unstyled, root-level PrimeReactProvider). Was a fully
// hand-rolled click-driven div stack before (no keyboard/ARIA support at all, no outside-click
// or Escape to close) — `display="chip"` reproduces the same removable-chip look PrimeReact's
// MultiSelect natively supports, with real listbox semantics underneath. No real call site in
// the app currently uses this component (grepped before migrating), so this is the primitive
// landing, not a pixel-for-pixel screenshot match against production usage.
const MultiSelect: React.FC<MultiSelectProps> = ({
  label,
  options,
  defaultSelected = [],
  onChange,
  disabled = false,
}) => {
  const [selectedOptions, setSelectedOptions] = useState<string[]>(defaultSelected);
  // React's own SSR-safe id — PrimeReact's own auto-id counter can desync between the server
  // and client render pass (found via a hydration-mismatch console warning on aria-controls
  // during this migration's browser check), so this is supplied explicitly rather than left
  // to PrimeReact to generate.
  const reactId = useId();

  const handleChange = (selected: string[]) => {
    setSelectedOptions(selected);
    onChange?.(selected);
  };

  return (
    <div className="w-full">
      <label className="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400">
        {label}
      </label>
      <PrimeMultiSelect
        id={reactId}
        value={selectedOptions}
        options={options}
        optionLabel="text"
        optionValue="value"
        display="chip"
        disabled={disabled}
        placeholder="Select option"
        onChange={(e) => handleChange(e.value ?? [])}
        appendTo={typeof window !== "undefined" ? document.body : undefined}
        pt={{
          root: {
            className:
              "flex min-h-11 w-full flex-wrap items-center gap-2 rounded-lg border border-gray-300 px-3 py-1.5 shadow-theme-xs outline-hidden transition focus:border-brand-300 dark:border-gray-700 dark:bg-gray-900 dark:focus:border-brand-300",
          },
          label: {
            className: "flex flex-1 flex-wrap items-center gap-2 text-sm text-gray-400",
          },
          token: {
            className:
              "flex items-center gap-1.5 rounded-full bg-gray-100 py-1 pl-2.5 pr-2 text-sm text-gray-800 dark:bg-gray-800 dark:text-white/90",
          },
          removeTokenIcon: {
            className: "h-3.5 w-3.5 cursor-pointer text-gray-500 hover:text-gray-400 dark:text-gray-400",
          },
          trigger: { className: "flex shrink-0 items-center text-gray-700 dark:text-gray-400" },
          panel: {
            className:
              "mt-1 rounded-lg border border-gray-200 bg-white shadow-theme-lg dark:border-gray-800 dark:bg-gray-900",
          },
          wrapper: { className: "max-h-60 overflow-y-auto" },
          list: { className: "py-1" },
          item: ({ context }: { context: { selected: boolean } }) => ({
            className: `flex cursor-pointer items-center gap-2 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-white/5 ${
              context.selected
                ? "bg-brand-50 font-medium text-brand-800 dark:bg-brand-500/10 dark:text-brand-200"
                : ""
            }`,
          }),
        }}
      />
    </div>
  );
};

export default MultiSelect;
