"use client";

import React, { useEffect, useState } from "react";
import Badge from "@/components/ui/badge/Badge";
import ComponentCard from "@/components/common/ComponentCard";
import { ApiError, FaraidRuleProfileDetail, getFaraidProfile } from "@/lib/api";

/**
 * docs/adr.md ADR-054 #5, PRD-faraid.md §7 IA ("Rule / Source Information")
 * and §31.3. Read-only — the active profile and its governance source
 * register are server-authoritative (FaraidRuleSourceSeeder, ADR-049
 * Consequence), this page only displays them.
 */
export default function FaraidRuleSourceInfo() {
  const [profile, setProfile] = useState<FaraidRuleProfileDetail | null>(null);
  const [isLoading, setIsLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    let cancelled = false;
    (async () => {
      try {
        const data = await getFaraidProfile("MY_SELANGOR_MAIS_SYAFII_V1");
        if (!cancelled) setProfile(data);
      } catch (err) {
        if (!cancelled) setError(err instanceof ApiError ? err.message : "Tidak dapat memuatkan maklumat profil.");
      } finally {
        if (!cancelled) setIsLoading(false);
      }
    })();
    return () => {
      cancelled = true;
    };
  }, []);

  if (isLoading) {
    return (
      <div className="h-24 animate-pulse rounded-lg border border-gray-200 bg-white dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container" />
    );
  }

  if (error || !profile) {
    return (
      <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
        {error ?? "Tidak dapat memuatkan maklumat profil."}
      </div>
    );
  }

  return (
    <div className="space-y-6">
      <ComponentCard title="Profil Aktif" desc="Profil hukum yang digunakan untuk semua pengiraan Faraid dalam organisasi ini.">
        <div className="flex flex-wrap items-center gap-3">
          <span className="font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">{profile.key}</span>
          <Badge size="sm" color="light">v{profile.version}</Badge>
          <Badge size="sm" color="light">Engine v{profile.engine_version}</Badge>
          <Badge size="sm" color={profile.akdariyyah_enabled ? "success" : "warning"}>
            Akdariyyah {profile.akdariyyah_enabled ? "Diaktifkan" : "Dinyahaktifkan (menunggu pengesahan Syariah)"}
          </Badge>
        </div>
      </ComponentCard>

      <ComponentCard title="Sumber Rujukan" desc="Daftar sumber rasmi yang menyokong setiap peraturan dalam profil ini (PRD §38).">
        <div className="space-y-3">
          {profile.sources.map((source) => (
            <div key={source.id} className="rounded-lg border border-gray-200 p-3 dark:border-obsidian-outline-variant">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <span className="font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">{source.title}</span>
                <div className="flex items-center gap-2">
                  <Badge size="sm" color="light">{source.jurisdiction}</Badge>
                  <Badge size="sm" color="light">{source.source_tier}</Badge>
                </div>
              </div>
              <p className="mt-1 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">{source.authority}</p>
              {source.notes && (
                <p className="mt-2 text-theme-xs text-gray-600 dark:text-obsidian-on-surface-variant">{source.notes}</p>
              )}
            </div>
          ))}
        </div>
      </ComponentCard>
    </div>
  );
}
