import React from "react";
import { TableCell, TableRow } from "./index";

interface TableSkeletonRowsProps {
  rows?: number;
  columns: number;
}

/**
 * Placeholder rows shown while a list is loading, so the table body never
 * renders blank for a moment before the empty-state message appears.
 */
const TableSkeletonRows: React.FC<TableSkeletonRowsProps> = ({ rows = 5, columns }) => {
  return (
    <>
      {Array.from({ length: rows }).map((_, rowIndex) => (
        <TableRow key={rowIndex}>
          {Array.from({ length: columns }).map((__, colIndex) => (
            <TableCell key={colIndex} className="px-5 py-4">
              <div className="h-4 w-full max-w-[160px] animate-pulse rounded bg-gray-200 dark:bg-white/10" />
            </TableCell>
          ))}
        </TableRow>
      ))}
    </>
  );
};

export default TableSkeletonRows;
