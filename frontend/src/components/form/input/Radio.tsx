import React from "react";
import { RadioButton } from "primereact/radiobutton";

interface RadioProps {
  id: string; // Unique ID for the radio button
  name: string; // Radio group name
  value: string; // Value of the radio button
  checked: boolean; // Whether the radio button is checked
  label: string; // Label for the radio button
  onChange: (value: string) => void; // Handler for value change
  className?: string; // Optional additional classes
  disabled?: boolean; // Optional disabled state for the radio button
}

// ADR-076: PrimeReact primitive (unstyled, root-level PrimeReactProvider). PrimeReact's own
// box/icon (dot) slots have no built-in checked-state class of their own to hook into (unlike
// Checkbox's `data-p-highlight`) — box/icon visibility here is computed directly from the
// `checked`/`disabled` props, same as this file did before migration.
const Radio: React.FC<RadioProps> = ({
  id,
  name,
  value,
  checked,
  label,
  onChange,
  className = "",
  disabled = false,
}) => {
  return (
    <label
      htmlFor={id}
      className={`relative flex cursor-pointer  select-none items-center gap-3 text-sm font-medium ${
        disabled
          ? "text-gray-300 dark:text-gray-600 cursor-not-allowed"
          : "text-gray-700 dark:text-gray-400"
      } ${className}`}
    >
      <RadioButton
        inputId={id}
        name={name}
        value={value}
        checked={checked}
        onChange={() => !disabled && onChange(value)}
        disabled={disabled}
        pt={{
          input: { className: "sr-only" },
          box: {
            className: `flex h-5 w-5 items-center justify-center rounded-full border-[1.25px] ${
              checked
                ? "border-brand-500 bg-brand-500"
                : "bg-transparent border-gray-300 dark:border-gray-700"
            } ${
              disabled
                ? "bg-gray-100 dark:bg-gray-700 border-gray-200 dark:border-gray-700"
                : ""
            }`,
          },
          icon: {
            className: `h-2 w-2 rounded-full bg-brand-950 ${
              checked ? "block" : "hidden"
            }`,
          },
        }}
      />
      {label}
    </label>
  );
};

export default Radio;
