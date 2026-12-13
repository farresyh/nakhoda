"use client";

import Link from "next/link";
import { X } from "lucide-react";
import { Modal } from "@/components/ui/modal";
import { getMobileLandingPath, getMobileNavCurrent, type NavItem } from "./navItems";

type MoreSheetProps = {
  id: string;
  isOpen: boolean;
  onClose: () => void;
  items: NavItem[];
  pathname: string;
  isLeader: boolean;
  enabledModules: string[];
};

/** ADR-048: keep More as a bottom sheet and reuse the shared dialog's focus lifecycle. */
export default function MoreSheet({ id, isOpen, onClose, items, pathname, isLeader, enabledModules }: MoreSheetProps) {
  const titleId = `${id}-title`;

  return (
    <Modal id={id} isOpen={isOpen} onClose={onClose} labelledBy={titleId} position="bottom" showCloseButton={false}>
      <div className="sticky top-0 z-10 flex items-center justify-between border-b border-gray-200 bg-white px-5 py-3 dark:border-obsidian-outline-variant dark:bg-obsidian-surface">
        <h2 id={titleId} className="text-theme-sm font-semibold text-gray-800 dark:text-obsidian-on-surface">More</h2>
        <button
          type="button"
          data-pc-autofocus="true"
          onClick={onClose}
          aria-label="Close More menu"
          className="flex size-11 items-center justify-center rounded-full text-gray-600 hover:bg-gray-100 focus-visible:outline-2 focus-visible:outline-brand-800 dark:text-obsidian-on-surface-variant dark:hover:bg-obsidian-surface-container dark:focus-visible:outline-brand-400"
        >
          <X size={20} aria-hidden="true" />
        </button>
      </div>
      <ul className="flex flex-col gap-1 p-3">
        {items.map((nav) => {
          const href = getMobileLandingPath(nav, isLeader, enabledModules);
          if (!href) return null;
          const current = getMobileNavCurrent(nav, pathname, isLeader, enabledModules);
          return (
            <li key={nav.name}>
              {/* PrimeReact 10's focus-cycle lookup needs explicit tabindex on links.
                  Zero leaves DOM order intact; reveal focus after a wrapped Tab. */}
              <Link
                href={href}
                tabIndex={0}
                onFocus={(event) => event.currentTarget.scrollIntoView({ block: "nearest" })}
                onNavigate={onClose}
                aria-current={current}
                className={`flex min-h-11 scroll-mt-18 items-center gap-3 rounded-lg px-3 py-3 text-theme-sm font-medium focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand-800 dark:focus-visible:outline-brand-400 ${
                  current
                    ? "bg-brand-50 text-brand-800 dark:bg-brand-500/[0.12] dark:text-brand-400"
                    : "text-gray-700 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-white/5"
                }`}
              >
                <span aria-hidden="true" className="text-gray-600 dark:text-gray-400">{nav.icon}</span>
                {nav.name}
              </Link>
            </li>
          );
        })}
      </ul>
    </Modal>
  );
}
