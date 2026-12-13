"use client";
import React from "react";
import { Dialog } from "primereact/dialog";

interface ModalProps {
  id?: string;
  position?: "center" | "bottom";
  isOpen: boolean;
  onClose: () => void;
  className?: string;
  children: React.ReactNode;
  labelledBy?: string;
  showCloseButton?: boolean; // New prop to control close button visibility
  isFullscreen?: boolean; // Default to false for backwards compatibility
  /** Semantic width: sm=400px (confirm dialogs), md=560px (forms), lg=720px (preview/content-heavy). Ignored if className sets its own max-w-. */
  size?: "sm" | "md" | "lg";
}

const sizeClasses = {
  sm: "max-w-[400px]",
  md: "max-w-[560px]",
  lg: "max-w-[720px]",
};

// ADR-076: PrimeReact primitive (unstyled, root-level PrimeReactProvider). `showHeader={false}`
// suppresses Dialog's own header/close-button entirely (createCloseIcon() is only ever called
// from inside createHeader()) — this file renders its own close button (unchanged from before)
// so the no-header, floating-X look is preserved exactly. Leave `closable` at its default
// (true): despite the name suggesting it's just about the header close-icon, Dialog's internal
// `isCloseOnEscape` gate is `props.closable && props.closeOnEscape` — setting closable={false}
// silently disables Escape-to-close too, found live (Escape stopped working) during this
// migration's browser check. `closeOnEscape`/`blockScroll` replace two manual useEffects
// (Escape listener, body scroll lock) this file used to hand-roll; FocusTrap (PrimeReact's own,
// always on) is new — real keyboard-trap behaviour the original component never had.
export const Modal: React.FC<ModalProps> = ({
  id,
  position = "center",
  isOpen,
  onClose,
  children,
  className,
  labelledBy,
  showCloseButton = true, // Default to true for backwards compatibility
  isFullscreen = false,
  size,
}) => {
  const bottom = position === "bottom" && !isFullscreen;
  const contentClasses = isFullscreen
    ? "w-full h-full"
    : bottom
      ? "relative mt-auto flex w-full max-h-[85vh] flex-col supports-[height:1dvh]:max-h-[85dvh] overflow-hidden rounded-t-2xl bg-white shadow-theme-xl dark:bg-obsidian-surface"
      : `relative w-full rounded-xl bg-white dark:bg-gray-900 m-auto ${size ? sizeClasses[size] : ""}`;

  return (
    <Dialog
      id={id}
      position={bottom ? "bottom" : "center"}
      {...(bottom ? { draggable: false, resizable: false } : {})}
      visible={isOpen}
      onHide={onClose}
      modal={!isFullscreen}
      dismissableMask
      closeOnEscape
      blockScroll
      showHeader={false}
      appendTo={typeof window !== "undefined" ? document.body : undefined}
      className={`${contentClasses} ${className ?? ""}`}
      pt={{
        root: labelledBy ? { "aria-labelledby": labelledBy } : undefined,
        mask: {
          // Deliberately NOT `items-center justify-center`: flexbox centering
          // clips a dialog taller than the viewport — its top overflows above
          // the scroll container's reachable range, so the top is cut off and
          // unreachable by scrolling up (found live on the ADR-077 client form).
          // The dialog's own `m-auto` (contentClasses) centers it when it fits
          // and top-aligns it at the scroll start when it doesn't (auto margins
          // collapse to 0 on overflow) — the canonical "safe centering" pattern,
          // so the whole dialog stays reachable via the mask's overflow-y-auto.
          className: `fixed inset-0 z-999999 flex overflow-y-auto ${
            isFullscreen ? "" : bottom ? "bg-gray-900/50" : "bg-gray-400/50 backdrop-blur-[32px]"
          }`,
        },
        content: { className: bottom ? "min-h-0 flex-1 overflow-y-auto pb-[var(--safe-bottom)] scroll-pb-[var(--safe-bottom)]" : "" },
      }}
    >
      {showCloseButton && (
        <button
          onClick={onClose}
          className="absolute right-3 top-3 z-999 flex h-9.5 w-9.5 items-center justify-center rounded-full bg-gray-100 text-gray-400 transition-colors hover:bg-gray-200 hover:text-gray-700 dark:bg-gray-800 dark:text-gray-400 dark:hover:bg-gray-700 dark:hover:text-white sm:right-6 sm:top-6 sm:h-11 sm:w-11"
        >
          <svg
            width="24"
            height="24"
            viewBox="0 0 24 24"
            fill="none"
            xmlns="http://www.w3.org/2000/svg"
          >
            <path
              fillRule="evenodd"
              clipRule="evenodd"
              d="M6.04289 16.5413C5.65237 16.9318 5.65237 17.565 6.04289 17.9555C6.43342 18.346 7.06658 18.346 7.45711 17.9555L11.9987 13.4139L16.5408 17.956C16.9313 18.3466 17.5645 18.3466 17.955 17.956C18.3455 17.5655 18.3455 16.9323 17.955 16.5418L13.4129 11.9997L17.955 7.4576C18.3455 7.06707 18.3455 6.43391 17.955 6.04338C17.5645 5.65286 16.9313 5.65286 16.5408 6.04338L11.9987 10.5855L7.45711 6.0439C7.06658 5.65338 6.43342 5.65338 6.04289 6.0439C5.65237 6.43442 5.65237 7.06759 6.04289 7.45811L10.5845 11.9997L6.04289 16.5413Z"
              fill="currentColor"
            />
          </svg>
        </button>
      )}
      <div>{children}</div>
    </Dialog>
  );
};
