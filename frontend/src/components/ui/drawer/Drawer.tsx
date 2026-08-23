"use client";
import React from "react";
import { Sidebar } from "primereact/sidebar";

interface DrawerProps {
  isOpen: boolean;
  onClose: () => void;
  title?: string;
  children: React.ReactNode;
  /** "right"/"left" for a desktop side-panel, "bottom" for a mobile-style sheet. */
  position?: "right" | "left" | "bottom";
  className?: string;
}

const positionClasses = {
  right: "h-full w-full max-w-sm",
  left: "h-full w-full max-w-sm",
  bottom: "w-full max-h-[85vh] rounded-t-2xl",
};

// ADR-076: PrimeReact primitive (unstyled, root-level PrimeReactProvider) — the mobile
// side-panel half of ADR-076 Decision #4's "Modal (Dialog + Drawer)" pairing. A genuinely new
// capability, not a swap: nothing in the app used a general-purpose drawer/sheet before this
// (src/layout/MoreSheet.tsx is a bespoke, one-off bottom sheet for mobile nav specifically, not
// this reusable primitive). No real call site yet — landed per the ADR's explicit list, same as
// Toast/MultiSelect/Radio/Switch/DatePicker were.
export function Drawer({ isOpen, onClose, title, children, position = "right", className = "" }: DrawerProps) {
  return (
    <Sidebar
      visible={isOpen}
      onHide={onClose}
      position={position}
      dismissable
      closeOnEscape
      blockScroll
      header={
        title ? (
          <span className="text-theme-sm font-semibold text-gray-800 dark:text-white/90">{title}</span>
        ) : undefined
      }
      appendTo={typeof window !== "undefined" ? document.body : undefined}
      pt={{
        mask: { className: "fixed inset-0 z-999999 bg-gray-400/50 backdrop-blur-[32px]" },
        root: {
          className: `flex flex-col bg-white shadow-theme-xl dark:bg-gray-900 ${positionClasses[position]} ${className}`,
        },
        header: {
          className:
            "flex items-center justify-between border-b border-gray-200 px-5 py-4 dark:border-gray-800",
        },
        icons: { className: "flex items-center" },
        closeButton: {
          className:
            "flex h-9 w-9 items-center justify-center rounded-full text-gray-500 transition-colors hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-white/5",
        },
        closeIcon: { className: "h-5 w-5" },
        content: { className: "flex-1 overflow-y-auto p-5" },
      }}
    >
      {children}
    </Sidebar>
  );
}
