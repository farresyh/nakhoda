import React, { useState } from "react";
import { Dropdown } from "primereact/dropdown";

interface Option {
  value: string;
  label: string;
}

interface SelectProps {
  options: Option[];
  placeholder?: string;
  onChange: (value: string) => void;
  className?: string;
  defaultValue?: string;
  disabled?: boolean;
}

// ADR-076: PrimeReact primitive (unstyled, root-level PrimeReactProvider). Was a native
// <select> before — Dropdown is a custom overlay-panel component instead, so the box/label/
// trigger/panel/item slots are styled individually via `pt` to reproduce the same look.
const Select: React.FC<SelectProps> = ({
  options,
  placeholder = "Select an option",
  onChange,
  className = "",
  defaultValue = "",
  disabled = false,
}) => {
  // Manage the selected value
  const [selectedValue, setSelectedValue] = useState<string>(defaultValue);

  const handleChange = (value: string) => {
    setSelectedValue(value);
    onChange(value); // Trigger parent handler
  };

  return (
    <Dropdown
      value={selectedValue || null}
      options={options}
      optionLabel="label"
      optionValue="value"
      placeholder={placeholder}
      disabled={disabled}
      onChange={(e) => handleChange(e.value)}
      appendTo={typeof window !== "undefined" ? document.body : undefined}
      pt={{
        root: {
          className: `relative flex h-11 w-full min-w-0 max-w-full cursor-pointer items-center justify-between gap-2 rounded-lg border border-gray-300 px-4 py-2.5 text-sm shadow-theme-xs focus:border-brand-300 focus:outline-hidden focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:focus:border-brand-800 ${className} ${
            disabled ? "cursor-not-allowed bg-gray-50 opacity-70 dark:bg-gray-800" : ""
          }`,
        },
        input: {
          className: `flex-1 min-w-0 truncate ${
            selectedValue
              ? "text-gray-800 dark:text-white/90"
              : "text-gray-400 dark:text-gray-400"
          }`,
        },
        trigger: { className: "flex shrink-0 items-center text-gray-500 dark:text-gray-400" },
        panel: {
          className:
            "mt-1 rounded-lg border border-gray-200 bg-white shadow-theme-lg dark:border-gray-800 dark:bg-gray-900",
        },
        wrapper: { className: "max-h-60 overflow-y-auto" },
        list: { className: "py-1" },
        item: ({ context }: { context: { selected: boolean } }) => ({
          className: `cursor-pointer px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-white/5 ${
            context.selected
              ? "bg-brand-50 font-medium text-brand-800 dark:bg-brand-500/10 dark:text-brand-200"
              : ""
          }`,
        }),
      }}
    />
  );
};

export default Select;
