import React from "react";

interface StatCardProps {
  icon: React.ReactNode;
  label: string;
  value: number | undefined;
  loading?: boolean;
}

/** Shared stat-tile used by dashboard/list-page stat rows. See design-system/MASTER.md §6. */
const StatCard: React.FC<StatCardProps> = ({ icon, label, value, loading = false }) => {
  return (
    <div className="rounded-lg border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container md:p-6">
      <div className="flex items-center justify-center w-12 h-12 bg-gray-100 rounded-md dark:bg-obsidian-surface-container-high">
        <span className="text-gray-800 dark:text-brand-400">{icon}</span>
      </div>
      <div className="mt-5">
        <span className="text-sm text-gray-500 dark:text-obsidian-on-surface-variant">{label}</span>
        <h4 className="mt-2 font-bold text-gray-800 text-title-sm dark:text-obsidian-on-surface">
          {loading ? "—" : (value ?? 0).toLocaleString()}
        </h4>
      </div>
    </div>
  );
};

export default StatCard;
