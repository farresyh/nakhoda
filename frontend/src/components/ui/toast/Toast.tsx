"use client";

import React, { createContext, useCallback, useContext, useRef } from "react";
import { Toast as PrimeToast } from "primereact/toast";
import { CheckCircle2, AlertTriangle, XCircle, Info, X } from "lucide-react";

type ToastSeverity = "success" | "error" | "warning" | "info";

interface ShowToastOptions {
  summary: string;
  detail?: string;
  life?: number; // ms before auto-dismiss, defaults to 4000
}

type ShowToastInput = string | ShowToastOptions;

interface ToastContextValue {
  success: (input: ShowToastInput) => void;
  error: (input: ShowToastInput) => void;
  warning: (input: ShowToastInput) => void;
  info: (input: ShowToastInput) => void;
}

const ToastContext = createContext<ToastContextValue | null>(null);

// ADR-076: severity colors/icons reuse ui/alert/Alert.tsx's tokens, but the card itself
// is a solid surface (ComponentCard's dark:bg-obsidian-surface-container), not Alert's
// tinted-transparent `-500/15` wash — Alert sits inline in normal page flow so a wash reads
// fine, but Toast floats over arbitrary page content and a translucent card lets whatever's
// underneath bleed through and hurt legibility. A colored left-accent border carries the
// severity cue instead.
const severityIcon: Record<ToastSeverity, React.ReactNode> = {
  success: <CheckCircle2 className="h-5 w-5 text-success-500" />,
  error: <XCircle className="h-5 w-5 text-error-500" />,
  warning: <AlertTriangle className="h-5 w-5 text-warning-500" />,
  info: <Info className="h-5 w-5 text-blue-light-500" />,
};

const severityCardClasses: Record<ToastSeverity, string> = {
  success: "border-l-success-500",
  error: "border-l-error-500",
  warning: "border-l-warning-500",
  info: "border-l-blue-light-500",
};

// ADR-076: PrimeReact primitive (unstyled, root-level PrimeReactProvider) — the floating
// stack/positioning/animation/auto-dismiss comes from PrimeReact, all visuals from the
// Tailwind classes below via `pt`, matching ui/alert/Alert.tsx's existing severity language.
export function ToastProvider({ children }: { children: React.ReactNode }) {
  const toastRef = useRef<PrimeToast>(null);

  const show = useCallback((severity: ToastSeverity, input: ShowToastInput) => {
    const { summary, detail, life = 4000 } =
      typeof input === "string" ? { summary: input } : input;

    toastRef.current?.show({
      severity: severity === "warning" ? "warn" : severity,
      summary,
      detail,
      life,
      icon: severityIcon[severity],
      closeIcon: <X className="h-4 w-4" />,
      className: `rounded-lg border border-gray-200 bg-white p-4 shadow-theme-lg border-l-4 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container ${severityCardClasses[severity]}`,
    });
  }, []);

  const value: ToastContextValue = {
    success: (input) => show("success", input),
    error: (input) => show("error", input),
    warning: (input) => show("warning", input),
    info: (input) => show("info", input),
  };

  return (
    <ToastContext.Provider value={value}>
      {children}
      <PrimeToast
        ref={toastRef}
        position="top-right"
        appendTo={typeof window !== "undefined" ? document.body : undefined}
        pt={{
          root: { className: "flex flex-col gap-3 w-[min(90vw,380px)]" },
          content: { className: "flex w-full items-start gap-3" },
          icon: { className: "mt-0.5 shrink-0" },
          text: { className: "min-w-0 flex-1" },
          summary: {
            className:
              "block text-sm font-semibold text-gray-800 dark:text-white/90",
          },
          detail: {
            className: "mt-1 block text-sm text-gray-500 dark:text-gray-400",
          },
          closeButton: {
            className:
              "ml-2 shrink-0 cursor-pointer rounded-md p-1 text-gray-400 transition-colors hover:bg-black/5 hover:text-gray-600 dark:hover:bg-white/5 dark:hover:text-gray-300",
          },
        }}
      />
    </ToastContext.Provider>
  );
}

export function useToast(): ToastContextValue {
  const ctx = useContext(ToastContext);
  if (!ctx) {
    throw new Error("useToast must be used within a ToastProvider");
  }
  return ctx;
}
