import type React from "react";
import { Checkbox as PrimeCheckbox } from "primereact/checkbox";

interface CheckboxProps {
  label?: string;
  checked: boolean;
  className?: string;
  id?: string;
  onChange: (checked: boolean) => void;
  disabled?: boolean;
}

const checkIcon = (
  <svg
    className="pointer-events-none"
    xmlns="http://www.w3.org/2000/svg"
    width="14"
    height="14"
    viewBox="0 0 14 14"
    fill="none"
  >
    <path
      d="M11.6666 3.5L5.24992 9.91667L2.33325 7"
      stroke="#412d00"
      strokeWidth="1.94437"
      strokeLinecap="round"
      strokeLinejoin="round"
    />
  </svg>
);

// ADR-076: PrimeReact primitive (unstyled, root-level PrimeReactProvider). PrimeReact's
// Checkbox separates a visually-hidden native input (pt.input, kept for a11y/keyboard/focus)
// from a visible "box" div (pt.box) it renders the icon into — different architecture from
// this file's previous single appearance-none <input>, so styling is split across both slots
// to reproduce the exact same look.
const Checkbox: React.FC<CheckboxProps> = ({
  label,
  checked,
  id,
  onChange,
  className = "",
  disabled = false,
}) => {
  return (
    <label
      className={`flex items-center space-x-3 group cursor-pointer ${
        disabled ? "cursor-not-allowed opacity-60" : ""
      }`}
    >
      <div className="relative h-5 w-5">
        <PrimeCheckbox
          inputId={id}
          checked={checked}
          onChange={(e) => onChange(!!e.checked)}
          disabled={disabled}
          icon={checkIcon}
          pt={{
            root: { className: "h-5 w-5" },
            input: { className: "absolute inset-0 h-5 w-5 cursor-pointer opacity-0" },
            box: {
              className: `flex h-5 w-5 items-center justify-center rounded-md border border-gray-300 dark:border-gray-700 data-[p-highlight=true]:border-transparent data-[p-highlight=true]:bg-brand-500 data-[p-disabled=true]:opacity-60 ${className}`,
            },
          }}
        />
        {/* Preserves a pre-existing quirk from the original component: an unchecked
            disabled checkbox also shows this (grey) checkmark. Not this migration's call
            to fix — flagged in docs/progress.md, same visual result as before. */}
        {disabled && (
          <svg
            className="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 pointer-events-none"
            xmlns="http://www.w3.org/2000/svg"
            width="14"
            height="14"
            viewBox="0 0 14 14"
            fill="none"
          >
            <path
              d="M11.6666 3.5L5.24992 9.91667L2.33325 7"
              stroke="#E4E7EC"
              strokeWidth="2.33333"
              strokeLinecap="round"
              strokeLinejoin="round"
            />
          </svg>
        )}
      </div>
      {label && (
        <span className="text-sm font-medium text-gray-800 dark:text-gray-200">
          {label}
        </span>
      )}
    </label>
  );
};

export default Checkbox;
