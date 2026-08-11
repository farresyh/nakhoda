import Link from "next/link";
import React from "react";

interface BreadcrumbProps {
  pageTitle: string;
  /** Optional one-line description under the title — replaces the title-duplicating ComponentCard wrap some pages used to add just to get a desc line. See design-system/MASTER.md §7. */
  description?: string;
}

const PageBreadcrumb: React.FC<BreadcrumbProps> = ({ pageTitle, description }) => {
  return (
    <div className="mb-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2
          className="text-xl font-semibold text-gray-800 dark:text-obsidian-on-surface"
          x-text="pageName"
        >
          {pageTitle}
        </h2>
        <nav>
        <ol className="flex items-center gap-1.5">
          <li>
            <Link
              className="inline-flex items-center gap-1.5 text-sm text-gray-500 dark:text-obsidian-on-surface-variant"
              href="/"
            >
              Home
              <svg
                className="stroke-current"
                width="17"
                height="16"
                viewBox="0 0 17 16"
                fill="none"
                xmlns="http://www.w3.org/2000/svg"
              >
                <path
                  d="M6.0765 12.667L10.2432 8.50033L6.0765 4.33366"
                  stroke=""
                  strokeWidth="1.2"
                  strokeLinecap="round"
                  strokeLinejoin="round"
                />
              </svg>
            </Link>
          </li>
          <li className="text-sm text-gray-800 dark:text-obsidian-on-surface">
            {pageTitle}
          </li>
          </ol>
        </nav>
      </div>
      {description && (
        <p className="mt-1 text-sm text-gray-500 dark:text-obsidian-on-surface-variant">{description}</p>
      )}
    </div>
  );
};

export default PageBreadcrumb;
