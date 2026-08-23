import React, { ReactNode } from "react";
import { Button as PrimeButton } from "primereact/button";

interface ButtonProps {
  children: ReactNode; // Button text or content
  size?: "sm" | "md" | "icon-sm" | "icon-md"; // Button size
  variant?: "primary" | "outline"; // Button variant
  startIcon?: ReactNode; // Icon before the text
  endIcon?: ReactNode; // Icon after the text
  onClick?: () => void; // Click handler
  disabled?: boolean; // Disabled state
  className?: string; // Disabled state
  type?: "button" | "submit" | "reset";
  "aria-label"?: string;
}

// ADR-076: PrimeReact primitive (unstyled, root-level PrimeReactProvider) — behaviour/accessibility
// from PrimeReact, all visuals still from this file's own Tailwind classes via `pt`.
const Button: React.FC<ButtonProps> = ({
  children,
  size = "md",
  variant = "primary",
  startIcon,
  endIcon,
  onClick,
  className = "",
  disabled = false,
  type,
  "aria-label": ariaLabel,
}) => {
  // Size Classes — sm/md heights are explicit (36px/44px), md matches Input/Select's h-11
  const sizeClasses = {
    sm: "h-9 px-3.5 text-sm",
    md: "h-11 px-5 text-sm",
    "icon-sm": "h-9 w-9",
    "icon-md": "h-11 w-11",
  };

  // Variant Classes
  const variantClasses = {
    primary:
      // ADR-047: brand-500 is gold — too light for white text (1.7:1, fails AA). text-brand-950 is the required dark ink.
      "bg-brand-500 text-brand-950 shadow-theme-xs hover:bg-brand-600 disabled:bg-brand-300",
    outline:
      "bg-white text-gray-700 ring-1 ring-inset ring-gray-300 hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-400 dark:ring-gray-700 dark:hover:bg-white/[0.03] dark:hover:text-gray-300",
  };

  return (
    <PrimeButton
      type={type}
      aria-label={ariaLabel}
      onClick={onClick}
      disabled={disabled}
      pt={{
        root: {
          className: `inline-flex items-center justify-center font-medium gap-2 rounded-md transition cursor-pointer ${className} ${
            sizeClasses[size]
          } ${variantClasses[variant]} ${
            disabled ? "cursor-not-allowed opacity-50" : ""
          }`,
        },
      }}
    >
      {startIcon && <span className="flex items-center">{startIcon}</span>}
      {children}
      {endIcon && <span className="flex items-center">{endIcon}</span>}
    </PrimeButton>
  );
};

export default Button;
