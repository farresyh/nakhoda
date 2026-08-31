"use client";

import React, { useEffect, useState } from "react";
import Button from "@/components/ui/button/Button";
import Badge from "@/components/ui/badge/Badge";
import { Modal } from "@/components/ui/modal";
import { useModal } from "@/hooks/useModal";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import {
  ApiError,
  LlmBalanceProvider,
  LlmProviderBalanceSummary,
  listLlmProviderBalances,
  recordLlmProviderBalance,
  refreshDeepseekBalance,
  refreshElevenlabsBalance,
} from "@/lib/api";

// docs/adr.md ADR-069 #7, ADR-086 — deepseek and elevenlabs are live-API providers;
// the other 3 stay manual-entry.
const PROVIDER_META: Record<LlmBalanceProvider, { label: string; description: string; live: boolean }> = {
  deepseek: { label: "DeepSeek", description: "Chat + coaching report", live: true },
  elevenlabs: { label: "ElevenLabs", description: "Scribe v2 transcription", live: true },
  openai_embedding: { label: "OpenAI — Embeddings", description: "Knowledge chunk embedding", live: false },
  openai_roleplay: { label: "OpenAI — Roleplay", description: "GPT-4o, separate account (ADR-027)", live: false },
  deepinfra: { label: "DeepInfra", description: "Voice transcription (fallback)", live: false },
};

const PROVIDER_ORDER: LlmBalanceProvider[] = ["deepseek", "elevenlabs", "openai_embedding", "openai_roleplay", "deepinfra"];

// Same reasoning as Usage Analytics' formatUsd — a fraction-of-a-cent
// balance shouldn't round down to "$0.00". For ElevenLabs, format as remaining credits.
function formatBalance(provider: LlmBalanceProvider, amount: string | number): string {
  const n = typeof amount === "string" ? parseFloat(amount) : amount;
  if (provider === "elevenlabs") {
    return `${Math.round(n).toLocaleString()} credits`;
  }
  return `$${n.toFixed(n < 1 ? 4 : 2)}`;
}

const STALE_AFTER_DAYS = 7;

function daysAgo(iso: string): number {
  return Math.floor((Date.now() - new Date(iso).getTime()) / (1000 * 60 * 60 * 24));
}

export default function PlatformBalanceProviderManager() {
  const [balances, setBalances] = useState<Record<LlmBalanceProvider, LlmProviderBalanceSummary> | null>(null);
  const [isLoading, setIsLoading] = useState(true);
  const [listError, setListError] = useState<string | null>(null);
  const [refreshingProvider, setRefreshingProvider] = useState<LlmBalanceProvider | null>(null);
  const [refreshErrors, setRefreshErrors] = useState<Record<string, string | null>>({});

  const { isOpen, openModal, closeModal } = useModal();
  const [editingProvider, setEditingProvider] = useState<LlmBalanceProvider | null>(null);
  const [amountInput, setAmountInput] = useState("");
  const [noteInput, setNoteInput] = useState("");
  const [formError, setFormError] = useState<string | null>(null);
  const [isSaving, setIsSaving] = useState(false);

  async function refresh() {
    setIsLoading(true);
    setListError(null);
    try {
      setBalances(await listLlmProviderBalances());
    } catch (err) {
      setListError(err instanceof ApiError ? err.message : "Unable to load provider balances.");
    } finally {
      setIsLoading(false);
    }
  }

  useEffect(() => {
    refresh();
  }, []);

  async function handleRefreshLive(provider: "deepseek" | "elevenlabs") {
    setRefreshErrors((prev) => ({ ...prev, [provider]: null }));
    setRefreshingProvider(provider);
    try {
      if (provider === "deepseek") {
        await refreshDeepseekBalance();
      } else if (provider === "elevenlabs") {
        await refreshElevenlabsBalance();
      }
      await refresh();
    } catch (err) {
      setRefreshErrors((prev) => ({
        ...prev,
        [provider]: err instanceof ApiError ? err.message : `Unable to refresh ${PROVIDER_META[provider].label}'s balance.`,
      }));
    } finally {
      setRefreshingProvider(null);
    }
  }

  function openUpdateModal(provider: LlmBalanceProvider) {
    setEditingProvider(provider);
    setAmountInput("");
    setNoteInput("");
    setFormError(null);
    openModal();
  }

  async function handleSave() {
    if (!editingProvider) return;
    const amount = parseFloat(amountInput);
    if (Number.isNaN(amount) || amount < 0) {
      setFormError("Enter a valid, non-negative amount.");
      return;
    }
    setFormError(null);
    setIsSaving(true);
    try {
      await recordLlmProviderBalance(editingProvider, amount, noteInput.trim() || undefined);
      closeModal();
      await refresh();
    } catch (err) {
      setFormError(err instanceof ApiError ? err.message : "Unable to save this balance.");
    } finally {
      setIsSaving(false);
    }
  }

  return (
    <div className="space-y-4">
      {listError && (
        <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
          {listError}
        </div>
      )}

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-5">
        {isLoading &&
          Array.from({ length: 5 }).map((_, i) => (
            <div key={i} className="h-40 animate-pulse rounded-lg border border-gray-200 bg-white dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container" />
          ))}

        {!isLoading &&
          balances &&
          PROVIDER_ORDER.map((provider) => {
            const meta = PROVIDER_META[provider];
            const summary = balances[provider];
            const latest = summary?.latest ?? null;
            const stale = latest ? daysAgo(latest.created_at) > STALE_AFTER_DAYS : false;
            const isRefreshing = refreshingProvider === provider;
            const error = refreshErrors[provider];

            return (
              <div key={provider} className="flex flex-col rounded-lg border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
                <div className="flex items-start justify-between gap-2">
                  <div>
                    <h4 className="font-semibold text-gray-800 dark:text-obsidian-on-surface">{meta.label}</h4>
                    <p className="text-theme-xs text-gray-400 dark:text-obsidian-outline">{meta.description}</p>
                  </div>
                  {meta.live && <Badge color="info">Live</Badge>}
                </div>

                <div className="mt-4 flex-1">
                  {latest ? (
                    <>
                      <p className="text-title-sm font-semibold text-gray-800 dark:text-obsidian-on-surface">{formatBalance(provider, latest.amount)}</p>
                      <p className={`mt-1 text-theme-xs ${stale ? "font-medium text-warning-600 dark:text-warning-400" : "text-gray-400 dark:text-obsidian-outline"}`}>
                        As of {new Date(latest.created_at).toLocaleDateString()} ({daysAgo(latest.created_at)}d ago)
                        {stale && " — stale"}
                      </p>
                    </>
                  ) : (
                    <p className="text-theme-sm text-gray-400 dark:text-obsidian-outline">Not recorded yet.</p>
                  )}
                </div>

                <div className="mt-4">
                  {meta.live ? (
                    <>
                      <Button size="sm" variant="outline" onClick={() => handleRefreshLive(provider as "deepseek" | "elevenlabs")} disabled={isRefreshing}>
                        {isRefreshing ? "Refreshing..." : "Refresh"}
                      </Button>
                      {error && <p className="mt-2 text-theme-xs text-error-600 dark:text-error-400">{error}</p>}
                    </>
                  ) : (
                    <Button size="sm" variant="outline" onClick={() => openUpdateModal(provider)}>
                      Update Balance
                    </Button>
                  )}
                </div>
              </div>
            );
          })}
      </div>

      <Modal isOpen={isOpen} onClose={closeModal} size="md" className="p-6">
        <h4 className="mb-5 text-lg font-medium text-gray-800 dark:text-white/90">
          Update Balance — {editingProvider ? PROVIDER_META[editingProvider].label : ""}
        </h4>
        <div className="space-y-5">
          {formError && (
            <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
              {formError}
            </div>
          )}
          <div>
            <Label htmlFor="balance-amount">
              Balance (USD) <span className="text-error-500">*</span>
            </Label>
            <Input id="balance-amount" type="number" value={amountInput} onChange={(e) => setAmountInput(e.target.value)} />
          </div>
          <div>
            <Label htmlFor="balance-note">Note (optional)</Label>
            <Input id="balance-note" value={noteInput} onChange={(e) => setNoteInput(e.target.value)} />
          </div>
          <div className="flex items-center justify-end gap-3">
            <Button size="sm" variant="outline" onClick={closeModal}>
              Cancel
            </Button>
            <Button size="sm" onClick={handleSave} disabled={isSaving || !amountInput}>
              {isSaving ? "Saving..." : "Save"}
            </Button>
          </div>
        </div>
      </Modal>
    </div>
  );
}
