"use client";
import React from "react";
import { DataTable as PrimeDataTable, DataTableProps as PrimeDataTableProps } from "primereact/datatable";
import { Column as PrimeColumn, ColumnProps } from "primereact/column";

export type DataTableProps<T extends Record<string, unknown>> = PrimeDataTableProps<T[]>;

// Base header/body cell styling — shared constants referenced by DataTable's pt.column.* below.
// Matches ui/table/index.tsx's existing TableCell convention (px-5 py-3/py-4, text-start,
// muted header) so an adopted manager looks like the app's pre-adoption tables.
export const BASE_HEADER_CELL_CLASS =
  "whitespace-nowrap px-5 py-3 text-start text-theme-xs font-medium text-gray-500 dark:text-obsidian-on-surface-variant";
export const BASE_BODY_CELL_CLASS =
  "px-5 py-4 text-theme-sm text-gray-700 dark:text-obsidian-on-surface";

// ADR-076: PrimeReact primitive (unstyled, root-level PrimeReactProvider) — the highest-risk,
// deliberately-last primitive in the foundation pass. This does NOT replace ui/table/index.tsx
// (Table/TableHeader/TableRow/TableCell) or DataTableContainer.tsx: those are hand-rolled and
// used by 21 real Manager.tsx files today (sort/expand/sticky-column state owned per-manager,
// ADR-066/067's sticky-column convention). Migrating those 21 files onto this component is
// explicitly a LATER phase per ADR-076 Decision #4 ("primitif dulu, adopt Manager lepas") — this
// file lands the reusable primitive itself, styled to match the app's existing table visual
// language (STICKY_FIRST_COL_CLASS's header-cell text style, DataTableContainer's row-divider
// convention), for whichever manager adopts it next. No real consumer yet — verified via a
// temporary debug harness reproducing a typical manager's shape, then reverted (same pattern as
// Toast/Drawer/the zero-consumer form primitives before it).
export function DataTable<T extends Record<string, unknown>>({
  children,
  ...props
}: React.PropsWithChildren<DataTableProps<T>>) {
  return (
    <PrimeDataTable
      rowHover
      paginatorTemplate="PrevPageLink PageLinks NextPageLink"
      {...props}
      pt={{
        root: { className: "w-full" },
        wrapper: { className: "max-w-full overflow-x-auto" },
        table: { className: "min-w-full" },
        tbody: { className: "divide-y divide-gray-100 dark:divide-obsidian-outline-variant" },
        bodyRow: { className: "transition-colors hover:bg-gray-50 dark:hover:bg-white/[0.02]" },
        // Base header/body cell styling lives here under `column.*`, NOT on the Column
        // component's own `pt` prop. Root-caused live in browser (2026-08-23): in PrimeReact
        // v10.9.8 + React 19, DataTable reads column styling from the React elements in its
        // children (React.Children.toArray) WITHOUT invoking the Column component, so any `pt`
        // passed on our <Column> wrapper is invisible to it — the <th>/<td> fell back to
        // browser-default (bold, centered, no padding) while the sticky-first/last classes
        // passed via headerClassName/bodyClassName still landed. `getColumnPTOptions('headerCell')`
        // internally calls ptm("column.headerCell"), which resolves against the DataTable's own
        // pt — so `column.*` here is the channel that actually reaches the cells. See
        // docs/progress.md follow-up #47.
        column: {
          headerCell: {
            className: BASE_HEADER_CELL_CLASS,
          },
          headerContent: { className: "flex items-center gap-1" },
          sortIcon: { className: "h-3.5 w-3.5" },
          bodyCell: {
            className: BASE_BODY_CELL_CLASS,
          },
        },
        // No pt.emptyMessage cell-padding/color here — PrimeReact renders that <td> from
        // getColumnPTOptions('bodyCell'), not this component's own pt, so styling it here
        // wouldn't reliably apply. Callers pass their own styled emptyMessage content instead
        // (matches DataTableContainer.tsx-era managers' own "px-5 py-6 text-center text-gray-500
        // text-theme-sm" convention, e.g. KnowledgeItemsListManager.tsx's empty row).
        paginator: {
          root: {
            className:
              "flex items-center justify-center gap-2 border-t border-gray-100 px-5 py-3 dark:border-obsidian-outline-variant",
          },
          prevPageButton: {
            className:
              "flex h-9 items-center justify-center rounded-lg border border-gray-300 px-3.5 text-theme-sm text-gray-700 hover:bg-gray-50 disabled:opacity-50 dark:border-gray-700 dark:text-gray-400 dark:hover:bg-white/[0.03]",
          },
          nextPageButton: {
            className:
              "flex h-9 items-center justify-center rounded-lg border border-gray-300 px-3.5 text-theme-sm text-gray-700 hover:bg-gray-50 disabled:opacity-50 dark:border-gray-700 dark:text-gray-400 dark:hover:bg-white/[0.03]",
          },
          pages: { className: "flex items-center gap-1" },
          pageButton: ({ context }: { context: { active: boolean } }) => ({
            className: `flex h-9 w-9 items-center justify-center rounded-lg text-theme-sm font-medium ${
              context.active
                ? "bg-brand-500 text-brand-950"
                : "text-gray-700 hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-white/[0.05]"
            }`,
          }),
        },
      }}
    >
      {children}
    </PrimeDataTable>
  );
}

// Base header/body cell styling is defined in DataTable's `pt.column.*` above (see the note
// there on why Column-level pt is dropped in v10.9.8 + React 19). The Column wrapper here is a
// thin passthrough that:
// - keeps `headerClassName`/`bodyClassName` flowing to the DataTable (this is the channel that
//   actually lands on the cell, proven by the sticky-first/last columns) so a column needing
//   the app's STICKY_FIRST_COL_CLASS / STICKY_LAST_COL_CLASS treatment still gets it, and
// - defaults `alignHeader="left"` (and body `align="left"`) so title+sort-icon sit tight on the
//   left like the app's pre-adoption hand-rolled tables — callers can still override per-column.
export function Column({ alignHeader, align, ...props }: ColumnProps) {
  return <PrimeColumn {...props} alignHeader={alignHeader ?? "left"} align={align ?? "left"} />;
}

export type { ColumnProps };
