"use client";
import React, { useState } from "react";
import { InputSwitch } from "primereact/inputswitch";

interface SwitchProps {
  label: string;
  defaultChecked?: boolean;
  disabled?: boolean;
  onChange?: (checked: boolean) => void;
  color?: "blue" | "gray"; // Added prop to toggle color theme
}

// ADR-076: PrimeReact primitive (unstyled, root-level PrimeReactProvider). Uncontrolled API
// (defaultChecked, not checked) preserved exactly — this file still owns the checked state,
// InputSwitch is just fed it. Previously this was two plain <div>s with a manual onClick on
// the label (no real input, no keyboard/ARIA support at all) — InputSwitch's real native
// checkbox input fixes that for free; the knob is InputSwitch's `slider` span with a Tailwind
// `before:` pseudo-element (PrimeReact's own default theme draws the knob the same way, via
// CSS we don't get in unstyled mode).
const Switch: React.FC<SwitchProps> = ({
  label,
  defaultChecked = false,
  disabled = false,
  onChange,
  color = "blue", // Default to blue color
}) => {
  const [isChecked, setIsChecked] = useState(defaultChecked);

  const handleChange = (checked: boolean) => {
    if (disabled) return;
    setIsChecked(checked);
    onChange?.(checked);
  };

  const switchColors =
    color === "blue"
      ? {
          background: isChecked
            ? "bg-brand-500 "
            : "bg-gray-200 dark:bg-white/10", // Blue version
        }
      : {
          background: isChecked
            ? "bg-gray-800 dark:bg-white/10"
            : "bg-gray-200 dark:bg-white/10", // Gray version
        };

  return (
    <label
      className={`flex cursor-pointer select-none items-center gap-3 text-sm font-medium ${
        disabled ? "text-gray-400" : "text-gray-700 dark:text-gray-400"
      }`}
    >
      <InputSwitch
        checked={isChecked}
        disabled={disabled}
        onChange={(e) => handleChange(!!e.value)}
        pt={{
          input: { className: "sr-only" },
          slider: {
            className: `relative block h-6 w-11 rounded-full transition duration-150 ease-linear cursor-pointer before:content-[''] before:absolute before:left-0.5 before:top-0.5 before:h-5 before:w-5 before:rounded-full before:bg-white before:shadow-theme-sm before:transition-transform before:duration-150 before:ease-linear ${
              isChecked ? "before:translate-x-full" : "before:translate-x-0"
            } ${
              disabled
                ? "bg-gray-100 pointer-events-none dark:bg-gray-800"
                : switchColors.background
            }`,
          },
        }}
      />
      {label}
    </label>
  );
};

export default Switch;
