"use client";

import React, { useEffect, useState } from "react";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import TextArea from "@/components/form/input/TextArea";
import Button from "@/components/ui/button/Button";
import Badge from "@/components/ui/badge/Badge";
import { ApiError, getLeaderSettings, LeaderSettings, LlmMode, updateLeaderSettings } from "@/lib/api";

const LANGUAGE_OPTIONS: { code: string; label: string }[] = [
  { code: "ms", label: "Bahasa Melayu" },
  { code: "en", label: "English" },
];

export default function SettingsManager() {
  const [settings, setSettings] = useState<LeaderSettings | null>(null);
  const [isLoading, setIsLoading] = useState(true);
  const [isSaving, setIsSaving] = useState(false);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [saveError, setSaveError] = useState<string | null>(null);
  const [savedAt, setSavedAt] = useState<number | null>(null);

  const [displayName, setDisplayName] = useState("");
  const [llmMode, setLlmMode] = useState<LlmMode>("platform");
  const [deepseekKeyInput, setDeepseekKeyInput] = useState("");
  const [openaiKeyInput, setOpenaiKeyInput] = useState("");
  const [deepinfraKeyInput, setDeepinfraKeyInput] = useState("");
  const [clearDeepseekKey, setClearDeepseekKey] = useState(false);
  const [clearOpenaiKey, setClearOpenaiKey] = useState(false);
  const [clearDeepinfraKey, setClearDeepinfraKey] = useState(false);
  const [complianceReminderText, setComplianceReminderText] = useState("");
  const [welcomeMessage, setWelcomeMessage] = useState("");
  const [fallbackMessage, setFallbackMessage] = useState("");
  const [enabledLanguages, setEnabledLanguages] = useState<string[]>([]);
  const [enableWebSearchFallback, setEnableWebSearchFallback] = useState(true);

  function applySettings(data: LeaderSettings) {
    setSettings(data);
    setDisplayName(data.organization.display_name);
    setLlmMode(data.organization.llm_mode);
    setDeepseekKeyInput("");
    setOpenaiKeyInput("");
    setDeepinfraKeyInput("");
    setClearDeepseekKey(false);
    setClearOpenaiKey(false);
    setClearDeepinfraKey(false);
    setComplianceReminderText(data.system_settings.compliance_reminder_text ?? "");
    setWelcomeMessage(data.system_settings.welcome_message ?? "");
    setFallbackMessage(data.system_settings.fallback_message ?? "");
    setEnabledLanguages(data.system_settings.enabled_languages ?? []);
    setEnableWebSearchFallback(data.system_settings.enable_web_search_fallback ?? true);
  }

  useEffect(() => {
    (async () => {
      setIsLoading(true);
      setLoadError(null);
      try {
        applySettings(await getLeaderSettings());
      } catch (err) {
        setLoadError(err instanceof ApiError ? err.message : "Unable to load settings.");
      } finally {
        setIsLoading(false);
      }
    })();
  }, []);

  async function handleSave() {
    setIsSaving(true);
    setSaveError(null);
    setSavedAt(null);

    const payload: Parameters<typeof updateLeaderSettings>[0] = {
      display_name: displayName,
      llm_mode: llmMode,
      compliance_reminder_text: complianceReminderText.trim() === "" ? null : complianceReminderText,
      welcome_message: welcomeMessage.trim() === "" ? null : welcomeMessage,
      fallback_message: fallbackMessage.trim() === "" ? null : fallbackMessage,
      enabled_languages: enabledLanguages.length === 0 ? null : enabledLanguages,
      enable_web_search_fallback: enableWebSearchFallback,
    };
    // A typed replacement key always wins over a "clear" checkbox left
    // checked by accident; omitting the field entirely (neither typed nor
    // cleared) leaves whatever key is already stored untouched.
    if (deepseekKeyInput.trim() !== "") payload.byok_deepseek_api_key = deepseekKeyInput.trim();
    else if (clearDeepseekKey) payload.byok_deepseek_api_key = null;
    if (openaiKeyInput.trim() !== "") payload.byok_openai_api_key = openaiKeyInput.trim();
    else if (clearOpenaiKey) payload.byok_openai_api_key = null;
    if (deepinfraKeyInput.trim() !== "") payload.byok_deepinfra_api_key = deepinfraKeyInput.trim();
    else if (clearDeepinfraKey) payload.byok_deepinfra_api_key = null;

    try {
      applySettings(await updateLeaderSettings(payload));
      setSavedAt(Date.now());
    } catch (err) {
      setSaveError(err instanceof ApiError ? err.message : "Unable to save settings.");
    } finally {
      setIsSaving(false);
    }
  }

  if (isLoading) {
    return <div className="h-64 animate-pulse rounded-lg bg-gray-100 dark:bg-obsidian-surface-container" />;
  }

  if (loadError || !settings) {
    return (
      <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
        {loadError ?? "Unable to load settings."}
      </div>
    );
  }

  return (
    <div className="space-y-6">
      {saveError && (
        <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
          {saveError}
        </div>
      )}
      {savedAt && (
        <div className="rounded-lg border border-success-500 bg-success-50 px-4 py-3 text-sm text-success-600 dark:border-success-500/30 dark:bg-success-500/15 dark:text-success-400">
          Settings saved.
        </div>
      )}

      <section className="rounded-lg border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container md:p-6">
        <h3 className="mb-4 text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">Organisation</h3>
        <div className="space-y-4">
          <div>
            <Label htmlFor="display-name">Display name</Label>
            <Input id="display-name" value={displayName} onChange={(e) => setDisplayName(e.target.value)} />
          </div>
        </div>
      </section>

      <section className="rounded-lg border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container md:p-6">
        <h3 className="mb-1 text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">AI cost mode (BYOK)</h3>
        <p className="mb-4 text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
          Platform mode: Nakhoda pays for chat/role-play/embedding/voice-transcription calls, bundled in your
          subscription. BYOK: every call routes through your own DeepSeek, OpenAI, and DeepInfra accounts instead — you
          pay those providers directly.
        </p>

        <div className="mb-4 flex w-fit rounded-lg border border-gray-200 p-0.5 dark:border-obsidian-outline-variant">
          {(["platform", "byok"] as LlmMode[]).map((mode) => (
            <button
              key={mode}
              onClick={() => setLlmMode(mode)}
              className={`rounded-md px-3 py-1.5 text-theme-sm font-medium transition ${
                llmMode === mode
                  ? "bg-brand-500 text-brand-950"
                  : "text-gray-500 hover:text-gray-800 dark:text-obsidian-on-surface-variant dark:hover:text-obsidian-on-surface"
              }`}
            >
              {mode === "platform" ? "Platform (default)" : "Bring your own key"}
            </button>
          ))}
        </div>

        {llmMode === "byok" && (
          <div className="space-y-4">
            <div>
              <Label htmlFor="deepseek-key">
                DeepSeek API key{" "}
                {settings.organization.byok_deepseek_key_configured ? (
                  <Badge size="sm" color="success">Configured</Badge>
                ) : (
                  <Badge size="sm" color="warning">Not set</Badge>
                )}
              </Label>
              <Input
                id="deepseek-key"
                type="password"
                placeholder={settings.organization.byok_deepseek_key_configured ? "Leave blank to keep existing key" : "sk-..."}
                value={deepseekKeyInput}
                onChange={(e) => {
                  setDeepseekKeyInput(e.target.value);
                  if (e.target.value !== "") setClearDeepseekKey(false);
                }}
              />
              {settings.organization.byok_deepseek_key_configured && deepseekKeyInput === "" && (
                <label className="mt-1.5 flex items-center gap-2 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                  <input
                    type="checkbox"
                    checked={clearDeepseekKey}
                    onChange={(e) => setClearDeepseekKey(e.target.checked)}
                  />
                  Remove stored key instead
                </label>
              )}
            </div>

            <div>
              <Label htmlFor="openai-key">
                OpenAI API key{" "}
                {settings.organization.byok_openai_key_configured ? (
                  <Badge size="sm" color="success">Configured</Badge>
                ) : (
                  <Badge size="sm" color="warning">Not set</Badge>
                )}
              </Label>
              <Input
                id="openai-key"
                type="password"
                placeholder={settings.organization.byok_openai_key_configured ? "Leave blank to keep existing key" : "sk-..."}
                value={openaiKeyInput}
                onChange={(e) => {
                  setOpenaiKeyInput(e.target.value);
                  if (e.target.value !== "") setClearOpenaiKey(false);
                }}
              />
              {settings.organization.byok_openai_key_configured && openaiKeyInput === "" && (
                <label className="mt-1.5 flex items-center gap-2 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                  <input
                    type="checkbox"
                    checked={clearOpenaiKey}
                    onChange={(e) => setClearOpenaiKey(e.target.checked)}
                  />
                  Remove stored key instead
                </label>
              )}
            </div>
            <p className="text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
              Covers embeddings and Sales Role-play too — one OpenAI key for both, unlike the platform&apos;s own
              internal cost-tracking split.
            </p>

            <div>
              <Label htmlFor="deepinfra-key">
                DeepInfra API key{" "}
                {settings.organization.byok_deepinfra_key_configured ? (
                  <Badge size="sm" color="success">Configured</Badge>
                ) : (
                  <Badge size="sm" color="warning">Not set</Badge>
                )}
              </Label>
              <Input
                id="deepinfra-key"
                type="password"
                placeholder={settings.organization.byok_deepinfra_key_configured ? "Leave blank to keep existing key" : "your DeepInfra API key"}
                value={deepinfraKeyInput}
                onChange={(e) => {
                  setDeepinfraKeyInput(e.target.value);
                  if (e.target.value !== "") setClearDeepinfraKey(false);
                }}
              />
              {settings.organization.byok_deepinfra_key_configured && deepinfraKeyInput === "" && (
                <label className="mt-1.5 flex items-center gap-2 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                  <input
                    type="checkbox"
                    checked={clearDeepinfraKey}
                    onChange={(e) => setClearDeepinfraKey(e.target.checked)}
                  />
                  Remove stored key instead
                </label>
              )}
              <p className="mt-1.5 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                Used for voice-to-text and &quot;Analyze a Recording&quot; transcription.
              </p>
            </div>
          </div>
        )}
      </section>

      <section className="rounded-lg border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container md:p-6">
        <h3 className="mb-4 text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">Agent-facing text</h3>
        <div className="space-y-4">
          <div>
            <Label htmlFor="welcome-message">Welcome message (agent home dashboard)</Label>
            <TextArea
              placeholder="Shown at the top of every agent's home dashboard. Leave blank for no custom greeting."
              rows={2}
              value={welcomeMessage}
              onChange={setWelcomeMessage}
            />
          </div>
          <div>
            <Label htmlFor="fallback-message">Fallback message (when the assistant lacks knowledge to answer)</Label>
            <TextArea
              placeholder="Shown to an agent when Knowledge Assistant has no approved knowledge to answer from. Leave blank for the platform default."
              rows={2}
              value={fallbackMessage}
              onChange={setFallbackMessage}
            />
          </div>
          <div>
            <Label htmlFor="compliance-reminder">Compliance reminder (shown near the chat input)</Label>
            <TextArea
              placeholder="Leave blank for the platform default."
              rows={2}
              value={complianceReminderText}
              onChange={setComplianceReminderText}
            />
          </div>
          <div>
            <Label>Language</Label>
            <p className="mb-2 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
              The assistant and all role-play sessions will always respond in this language
              regardless of what an agent writes. Defaults to Bahasa Melayu if unset.
            </p>
            <div className="flex gap-4">
              {LANGUAGE_OPTIONS.map((lang) => (
                <label key={lang.code} className="flex items-center gap-2 text-theme-sm text-gray-700 dark:text-obsidian-on-surface-variant">
                  <input
                    type="radio"
                    name="enabled_languages"
                    checked={enabledLanguages.includes(lang.code)}
                    onChange={() => setEnabledLanguages([lang.code])}
                  />
                  {lang.label}
                </label>
              ))}
            </div>
            <button
              type="button"
              onClick={() => setEnabledLanguages([])}
              className="mt-1 text-theme-xs text-gray-400 hover:underline"
            >
              Clear (defaults to Bahasa Melayu)
            </button>
          </div>
        </div>
      </section>

      <section className="rounded-lg border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container md:p-6">
        <h3 className="mb-1 text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">Web Search Fallback</h3>
        <p className="mb-4 text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
          Apabila carian pustaka tidak menjumpai jawapan, benarkan ejen menggunakan carian web luar (OpenAI Responses Web Search) dan simpan draf jawapan untuk semakan leader.
        </p>
        <label className="flex items-center gap-2.5 text-theme-sm text-gray-700 dark:text-obsidian-on-surface">
          <input
            type="checkbox"
            checked={enableWebSearchFallback}
            onChange={(e) => setEnableWebSearchFallback(e.target.checked)}
            className="h-4 w-4 rounded border-gray-300 text-brand-500 focus:ring-brand-400"
          />
          <span>Benarkan ejen menekan &ldquo;Cari di Web Luar&rdquo; jika maklumat tiada dalam perpustakaan</span>
        </label>
      </section>

      <div className="flex justify-end">
        <Button onClick={handleSave} disabled={isSaving}>
          {isSaving ? "Saving…" : "Save settings"}
        </Button>
      </div>
    </div>
  );
}
