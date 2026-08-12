"use client";
import React from "react";
import { useAuth } from "@/context/AuthContext";

const ROLE_LABELS: Record<string, string> = {
  leader: "Leader",
  agent: "Agent",
  platform_admin: "Platform Admin",
};

export default function UserInfoCard() {
  const { user } = useAuth();

  return (
    <div className="p-5 border border-gray-200 rounded-xl dark:border-gray-800 lg:p-6">
      <h4 className="text-lg font-semibold text-gray-800 dark:text-white/90 lg:mb-6">
        Account Information
      </h4>

      <div className="grid grid-cols-1 gap-4 lg:grid-cols-2 lg:gap-7 2xl:gap-x-32">
        <div>
          <p className="mb-2 text-xs leading-normal text-gray-500 dark:text-gray-400">
            Email address
          </p>
          <p className="text-sm font-medium text-gray-800 dark:text-white/90">
            {user?.email ?? "..."}
          </p>
        </div>

        <div>
          <p className="mb-2 text-xs leading-normal text-gray-500 dark:text-gray-400">
            Role
          </p>
          <p className="text-sm font-medium text-gray-800 dark:text-white/90">
            {user ? ROLE_LABELS[user.role] ?? user.role : "..."}
          </p>
        </div>

        {user?.organization && (
          <div>
            <p className="mb-2 text-xs leading-normal text-gray-500 dark:text-gray-400">
              Organization
            </p>
            <p className="text-sm font-medium text-gray-800 dark:text-white/90">
              {user.organization.display_name}
            </p>
          </div>
        )}

        <div>
          <p className="mb-2 text-xs leading-normal text-gray-500 dark:text-gray-400">
            Status
          </p>
          <p className="text-sm font-medium text-gray-800 dark:text-white/90 capitalize">
            {user?.status ?? "..."}
          </p>
        </div>
      </div>
    </div>
  );
}
