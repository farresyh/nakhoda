"use client";

import React, { useMemo, useState, useSyncExternalStore } from "react";
import { Share2, Shield, Sparkles, Wallet } from "lucide-react";
import Checkbox from "@/components/form/input/Checkbox";
import Input from "@/components/form/input/InputField";
import Label from "@/components/form/Label";
import Badge from "@/components/ui/badge/Badge";
import {
  buildLifeFirstPresets,
  calculateLifeFirstQuote,
  formatDisplayBirthDate,
  formatLifeFirstWhatsApp,
  getTodayLocalIsoDate,
  LIFE_FIRST_CUSTOM_BASE_MAX_K,
  LIFE_FIRST_CUSTOM_BASE_MIN_K,
  LIFE_FIRST_CUSTOM_HAJJ_MAX_K,
  LIFE_FIRST_CUSTOM_HAJJ_MIN_K,
  LIFE_FIRST_MAX_AGE,
  LIFE_FIRST_MIN_AGE,
  LIFE_FIRST_PRESET_HAJJ_K,
  LIFE_FIRST_RATES,
  normalizeCustomSumCovered,
  resolveLifeFirstAge,
  resolveLifeFirstBirthDate,
  type LifeFirstGender,
  type LifeFirstQuote,
  type LifeFirstRiders,
} from "@/lib/tools/lifeFirst";
import { ResultCard, ResultRow } from "../ResultCard";
import { formatRM, formatRM2 } from "../rm";
import { ToolCard } from "../ToolCard";

type AgeMode = "birthDate" | "currentAge";
type PlanMode = "presets" | "custom";

function shareWhatsApp(quote: LifeFirstQuote, birthDateDisplay?: string | null) {
  const text = formatLifeFirstWhatsApp(quote, { birthDateDisplay });
  window.open("https://wa.me/?text=" + encodeURIComponent(text), "_blank");
}

function QuoteCard({
  title,
  subtitle,
  highlighted,
  quote,
  birthDateDisplay,
}: {
  title: string;
  subtitle?: string;
  highlighted?: boolean;
  quote: LifeFirstQuote;
  birthDateDisplay?: string | null;
}) {
  return (
    <ResultCard
      className={`flex h-full flex-col justify-between ${highlighted ? "border-brand-400 ring-1 ring-brand-500/30 dark:border-brand-500/60" : ""}`}
    >
      <div>
        <div className="flex items-start justify-between gap-2">
          <div>
            <div className="text-theme-sm font-semibold text-gray-800 dark:text-obsidian-on-surface">{title}</div>
            {subtitle && (
              <div className="text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">{subtitle}</div>
            )}
          </div>
          {highlighted && <Badge color="primary">Popular</Badge>}
        </div>

        <div className="mt-4">
          <div className="flex items-center gap-1.5 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
            <Shield size={14} /> Jumlah Hibah
          </div>
          <div className="mt-0.5 text-2xl font-black text-gray-800 dark:text-obsidian-on-surface">
            {formatRM(quote.hibahTotal)}
          </div>
        </div>

        {quote.riders.hajj ? (
          <div className="mt-3 flex items-center gap-1.5 rounded-md bg-brand-50 px-3 py-2 text-theme-sm font-bold text-brand-800 dark:bg-brand-500/10 dark:text-brand-500">
            <Wallet size={15} className="shrink-0" /> Cash Benefit {formatRM(quote.bonusCashBenefit)}
          </div>
        ) : (
          <div className="mt-3 rounded-md bg-gray-50 px-3 py-2 text-theme-xs text-gray-500 dark:bg-obsidian-surface-container-high dark:text-obsidian-on-surface-variant">
            Hajj Rider dimatikan (tiada Bonus Tunai Hajj)
          </div>
        )}

        <div className="mt-4 divide-y divide-gray-100 border-t border-gray-100 dark:divide-obsidian-outline-variant dark:border-obsidian-outline-variant">
          <ResultRow
            label={`Base Plan (${formatRM(quote.baseSumCovered)})`}
            value={formatRM2(quote.basePlanMonthly)}
          />
          {quote.riders.hajj && (
            <ResultRow
              label={`Hajj Rider (${formatRM(quote.hajjSumCovered)})`}
              value={formatRM2(quote.hajjRiderMonthly)}
            />
          )}
          {quote.riders.ci && <ResultRow label="Critical Illness (CI)" value={formatRM2(quote.ciRiderMonthly)} />}
          {quote.riders.ciWaiver && <ResultRow label="CI Waiver" value={formatRM2(quote.ciWaiverMonthly)} />}
          {quote.riders.add && (
            <ResultRow label={`ADD Rider (${formatRM(quote.addSumCovered)})`} value={formatRM2(quote.addRiderMonthly)} />
          )}
        </div>
      </div>

      <div className="mt-4 border-t border-gray-100 pt-4 dark:border-obsidian-outline-variant">
        <div className="flex items-baseline justify-between gap-2">
          <span className="text-theme-xs font-medium uppercase tracking-wide text-gray-500 dark:text-obsidian-on-surface-variant">
            Jumlah Sebulan
          </span>
          <span className="text-2xl font-black text-brand-800 dark:text-brand-500">{formatRM2(quote.totalMonthly)}</span>
        </div>

        <button
          type="button"
          onClick={() => shareWhatsApp(quote, birthDateDisplay)}
          className="mt-3 flex h-11 w-full items-center justify-center gap-2 rounded-md bg-success-500 px-4 text-theme-sm font-bold text-white transition hover:bg-success-600"
        >
          <Share2 size={16} /> Share WhatsApp
        </button>
      </div>
    </ResultCard>
  );
}

const emptySubscribe = () => () => {};

function useTodayLocalIsoDate(): string | null {
  return useSyncExternalStore(
    emptySubscribe,
    () => getTodayLocalIsoDate(),
    () => null
  );
}

export default function LifeFirstCalculator() {
  const todayIso = useTodayLocalIsoDate();

  const [gender, setGender] = useState<LifeFirstGender>("female");
  const [ageMode, setAgeMode] = useState<AgeMode>("birthDate");
  const [birthDateInput, setBirthDateInput] = useState("1992-01-01");
  const [currentAgeInput, setCurrentAgeInput] = useState("34");
  const [birthdayPassedThisYear, setBirthdayPassedThisYear] = useState(true);
  const [planMode, setPlanMode] = useState<PlanMode>("presets");
  const [customBaseK, setCustomBaseK] = useState("110");
  const [customHajjK, setCustomHajjK] = useState("70");
  const [riders, setRiders] = useState<LifeFirstRiders>({
    hajj: true,
    ci: true,
    ciWaiver: true,
    add: true,
  });

  const birthDateDetails = useMemo(() => {
    if (ageMode !== "birthDate" || !todayIso || birthDateInput.trim() === "") return null;
    return resolveLifeFirstBirthDate(birthDateInput, todayIso);
  }, [ageMode, birthDateInput, todayIso]);

  const resolvedAge = useMemo(() => {
    if (ageMode === "birthDate") {
      if (!todayIso || birthDateInput.trim() === "") return { age: null, error: null };
      return {
        age: birthDateDetails?.anb ?? null,
        error: birthDateDetails?.error ?? null,
      };
    }
    if (currentAgeInput.trim() === "") return { age: null, error: null };
    return resolveLifeFirstAge({
      mode: "currentAge",
      age: Number(currentAgeInput),
      birthdayPassedThisYear,
    });
  }, [ageMode, birthDateInput, todayIso, birthDateDetails, currentAgeInput, birthdayPassedThisYear]);

  const birthDateForDisplay = useMemo(() => {
    if (ageMode !== "birthDate" || resolvedAge.age === null) return null;
    return formatDisplayBirthDate(birthDateInput);
  }, [ageMode, birthDateInput, resolvedAge.age]);

  const presetPlans = useMemo(() => {
    if (resolvedAge.age === null) return null;
    return buildLifeFirstPresets(gender, resolvedAge.age, riders);
  }, [gender, resolvedAge.age, riders]);

  const customQuote = useMemo(() => {
    if (resolvedAge.age === null || planMode !== "custom") return null;
    const { baseK, hajjK } = normalizeCustomSumCovered(Number(customBaseK), Number(customHajjK));
    return calculateLifeFirstQuote({
      gender,
      age: resolvedAge.age,
      baseSumCoveredK: baseK,
      hajjSumCoveredK: hajjK,
      riders,
    });
  }, [gender, resolvedAge.age, planMode, customBaseK, customHajjK, riders]);

  function handleAgeModeChange(next: AgeMode) {
    if (next === ageMode) return;
    setAgeMode(next);
    if (next === "currentAge" && birthDateDetails?.currentAge !== null && birthDateDetails?.currentAge !== undefined) {
      setCurrentAgeInput(String(birthDateDetails.currentAge));
      setBirthdayPassedThisYear(birthDateDetails.birthdayPassedThisYear);
    } else if (next === "birthDate" && resolvedAge.age !== null && todayIso) {
      const existing = resolveLifeFirstBirthDate(birthDateInput, todayIso);
      if (existing.anb !== resolvedAge.age) {
        const refYear = Number(todayIso.slice(0, 4));
        const nextBirthDate =
          todayIso.slice(5) === "12-31"
            ? `${refYear - resolvedAge.age + 1}-01-01`
            : `${refYear - resolvedAge.age}-12-31`;
        setBirthDateInput(nextBirthDate);
      }
    }
  }

  function handlePlanModeChange(next: PlanMode) {
    setPlanMode(next);
    if (next === "custom" && resolvedAge.age !== null) {
      const defaults = LIFE_FIRST_RATES[gender][resolvedAge.age];
      setCustomBaseK(String(defaults.presetBaseK[0]));
    }
  }

  function toggleRider(key: keyof LifeFirstRiders, checked: boolean) {
    setRiders((prev) => ({ ...prev, [key]: checked }));
  }

  return (
    <div className="space-y-6">
      <ToolCard
        title="FWD Life First (Plan Asas)"
        badge={<Badge color="primary">Male &amp; Female · ANB 17–60</Badge>}
        description="Sebut harga rasmi mengikut jantina, tarikh lahir atau umur (ANB automatik), perlindungan asas, serta pilihan rider."
        formulaTitle="FWD Life First"
        formulaContent={
          <>
            <p>
              <strong>Umur Kiraan FWD (ANB — Age Next Birthday):</strong> Jika hari jadi tahun ini sudah lepas atau hari ini, umur kiraan ialah{" "}
              <strong>umur semasa + 1</strong>. Jika belum lepas, guna umur hari jadi akan datang.
            </p>
            <p>
              <strong>Jumlah Hibah</strong> = Base Plan + Hajj Rider (jika aktif) + ADD Rider (RM 50,000 jika aktif).
            </p>
            <p>
              <strong>Cash Benefit (Bonus Hajj)</strong> = 3% × Jumlah Perlindungan Hajj Rider (cth. RM 50,000 → RM 1,500).
            </p>
            <p>
              <strong>Base Plan &amp; Hajj Rider</strong> = (Kadar Tahunan per RM 1,000 × Jumlah Perlindungan dalam ribuan) ÷ 12.
            </p>
            <p>
              <strong>CI Waiver</strong> = Kadar Waiver[jantina, umur] × (Base Plan + Hajj Rider + ADD Rider). Tidak meliputi CI Rider sendiri.
            </p>
            <p className="text-theme-xs text-gray-400 dark:text-obsidian-outline">
              Julat umur disokong: {LIFE_FIRST_MIN_AGE}–{LIFE_FIRST_MAX_AGE} tahun (ANB). ADD Rider RM 50k mengikut 6 julat umur rasmi.
            </p>
          </>
        }
      >
        <div className="space-y-5">
          {/* Gender & Age Mode Row */}
          <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
            <div>
              <Label>Jantina</Label>
              <div className="grid grid-cols-2 gap-2">
                {(
                  [
                    { key: "female", label: "Wanita (Female)" },
                    { key: "male", label: "Lelaki (Male)" },
                  ] as const
                ).map((opt) => (
                  <button
                    key={opt.key}
                    type="button"
                    onClick={() => setGender(opt.key)}
                    className={`h-11 rounded-md border px-3 text-theme-sm font-semibold transition ${
                      gender === opt.key
                        ? "border-brand-500 bg-brand-500 text-brand-950"
                        : "border-gray-300 bg-transparent text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-obsidian-on-surface-variant dark:hover:bg-obsidian-surface-container-high"
                    }`}
                  >
                    {opt.label}
                  </button>
                ))}
              </div>
            </div>

            <div>
              <div className="mb-1.5 flex items-center justify-between gap-2">
                <Label htmlFor="lf-age-or-dob" className="!mb-0">
                  {ageMode === "birthDate" ? "Tarikh Lahir" : "Umur Sekarang (Tahun)"}
                </Label>
                <div className="inline-flex rounded-md border border-gray-200 p-0.5 text-theme-xs dark:border-obsidian-outline-variant">
                  <button
                    type="button"
                    onClick={() => handleAgeModeChange("birthDate")}
                    className={`rounded px-2 py-0.5 font-medium transition ${
                      ageMode === "birthDate"
                        ? "bg-brand-500 text-brand-950"
                        : "text-gray-500 hover:text-gray-800 dark:text-obsidian-on-surface-variant"
                    }`}
                  >
                    Tarikh Lahir
                  </button>
                  <button
                    type="button"
                    onClick={() => handleAgeModeChange("currentAge")}
                    className={`rounded px-2 py-0.5 font-medium transition ${
                      ageMode === "currentAge"
                        ? "bg-brand-500 text-brand-950"
                        : "text-gray-500 hover:text-gray-800 dark:text-obsidian-on-surface-variant"
                    }`}
                  >
                    Umur
                  </button>
                </div>
              </div>

              {ageMode === "birthDate" ? (
                <>
                  <Input
                    id="lf-age-or-dob"
                    type="date"
                    max={todayIso ?? undefined}
                    value={birthDateInput}
                    onChange={(e) => setBirthDateInput(e.target.value)}
                    error={Boolean(resolvedAge.error)}
                  />
                  {birthDateDetails && !birthDateDetails.error && (
                    <div className="mt-1.5 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                      Kiraan FWD (ANB):{" "}
                      <span className="font-bold text-gray-800 dark:text-obsidian-on-surface">
                        {birthDateDetails.anb} tahun
                      </span>{" "}
                      · {birthDateDetails.birthdayPassedThisYear ? "Hari jadi tahun ini sudah lepas" : "Hari jadi tahun ini belum lepas"}
                    </div>
                  )}
                </>
              ) : (
                <>
                  <Input
                    id="lf-age-or-dob"
                    type="number"
                    min="16"
                    max={String(LIFE_FIRST_MAX_AGE)}
                    placeholder="cth. 34"
                    value={currentAgeInput}
                    onChange={(e) => setCurrentAgeInput(e.target.value)}
                    error={Boolean(resolvedAge.error)}
                  />
                  <div className="mt-2 flex flex-wrap items-center gap-1.5">
                    <span className="text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">Hari jadi tahun ini:</span>
                    <button
                      type="button"
                      onClick={() => setBirthdayPassedThisYear(false)}
                      className={`rounded-md border px-2 py-0.5 text-theme-xs font-semibold transition ${
                        !birthdayPassedThisYear
                          ? "border-brand-500 bg-brand-500 text-brand-950"
                          : "border-gray-200 text-gray-600 hover:bg-gray-50 dark:border-obsidian-outline-variant dark:text-obsidian-on-surface-variant"
                      }`}
                    >
                      Belum lepas
                    </button>
                    <button
                      type="button"
                      onClick={() => setBirthdayPassedThisYear(true)}
                      className={`rounded-md border px-2 py-0.5 text-theme-xs font-semibold transition ${
                        birthdayPassedThisYear
                          ? "border-brand-500 bg-brand-500 text-brand-950"
                          : "border-gray-200 text-gray-600 hover:bg-gray-50 dark:border-obsidian-outline-variant dark:text-obsidian-on-surface-variant"
                      }`}
                    >
                      Sudah lepas (+1)
                    </button>
                  </div>
                  {resolvedAge.age !== null && (
                    <div className="mt-1 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                      Kiraan FWD (ANB):{" "}
                      <span className="font-bold text-gray-800 dark:text-obsidian-on-surface">
                        {resolvedAge.age} tahun
                      </span>
                    </div>
                  )}
                </>
              )}
            </div>

            <div>
              <Label>Mod Sebut Harga</Label>
              <div className="grid grid-cols-2 gap-2">
                <button
                  type="button"
                  onClick={() => handlePlanModeChange("presets")}
                  className={`h-11 rounded-md border px-3 text-theme-sm font-semibold transition ${
                    planMode === "presets"
                      ? "border-brand-500 bg-brand-500 text-brand-950"
                      : "border-gray-300 bg-transparent text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-obsidian-on-surface-variant dark:hover:bg-obsidian-surface-container-high"
                  }`}
                >
                  3 Pakej Jadual
                </button>
                <button
                  type="button"
                  onClick={() => handlePlanModeChange("custom")}
                  className={`h-11 rounded-md border px-3 text-theme-sm font-semibold transition ${
                    planMode === "custom"
                      ? "border-brand-500 bg-brand-500 text-brand-950"
                      : "border-gray-300 bg-transparent text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-obsidian-on-surface-variant dark:hover:bg-obsidian-surface-container-high"
                  }`}
                >
                  Custom Sum
                </button>
              </div>
            </div>
          </div>

          {/* Custom Sum Covered controls */}
          {planMode === "custom" && (
            <div className="grid grid-cols-1 gap-4 rounded-lg border border-gray-200 bg-gray-50 p-4 md:grid-cols-2 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container-high">
              <div>
                <Label htmlFor="lf-custom-base">
                  Base Plan Sum Covered (RM ribu · {LIFE_FIRST_CUSTOM_BASE_MIN_K}k–{LIFE_FIRST_CUSTOM_BASE_MAX_K}k)
                </Label>
                <Input
                  id="lf-custom-base"
                  type="number"
                  min={String(LIFE_FIRST_CUSTOM_BASE_MIN_K)}
                  max={String(LIFE_FIRST_CUSTOM_BASE_MAX_K)}
                  step={10}
                  value={customBaseK}
                  onChange={(e) => setCustomBaseK(e.target.value)}
                />
                <div className="mt-1.5 flex flex-wrap gap-1.5">
                  {[100, 150, 200, 300, 500].map((preset) => (
                    <button
                      key={preset}
                      type="button"
                      onClick={() => setCustomBaseK(String(preset))}
                      className="rounded-md bg-white px-2.5 py-1 text-theme-xs font-medium text-gray-700 shadow-xs hover:bg-gray-100 dark:bg-obsidian-surface-container dark:text-obsidian-on-surface-variant dark:hover:bg-white/10"
                    >
                      RM {preset}k
                    </button>
                  ))}
                </div>
              </div>

              <div>
                <Label htmlFor="lf-custom-hajj">
                  Hajj Rider Sum Covered (RM ribu · {LIFE_FIRST_CUSTOM_HAJJ_MIN_K}k–{LIFE_FIRST_CUSTOM_HAJJ_MAX_K}k)
                </Label>
                <Input
                  id="lf-custom-hajj"
                  type="number"
                  min={String(LIFE_FIRST_CUSTOM_HAJJ_MIN_K)}
                  max={String(LIFE_FIRST_CUSTOM_HAJJ_MAX_K)}
                  step={10}
                  disabled={!riders.hajj}
                  value={customHajjK}
                  onChange={(e) => setCustomHajjK(e.target.value)}
                />
                <div className="mt-1.5 flex flex-wrap gap-1.5">
                  {LIFE_FIRST_PRESET_HAJJ_K.map((preset) => (
                    <button
                      key={preset}
                      type="button"
                      disabled={!riders.hajj}
                      onClick={() => setCustomHajjK(String(preset))}
                      className="rounded-md bg-white px-2.5 py-1 text-theme-xs font-medium text-gray-700 shadow-xs hover:bg-gray-100 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-obsidian-surface-container dark:text-obsidian-on-surface-variant dark:hover:bg-white/10"
                    >
                      RM {preset}k (Bonus {formatRM(preset * 30)})
                    </button>
                  ))}
                </div>
              </div>
            </div>
          )}

          {/* Rider Toggles */}
          <div>
            <div className="mb-2 text-theme-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-obsidian-on-surface-variant">
              Rider Pilihan
            </div>
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
              <div className="rounded-md border border-gray-200 px-3 py-2.5 dark:border-obsidian-outline-variant">
                <Checkbox
                  id="lf-rider-hajj"
                  label="Hajj Rider (Bonus 3%)"
                  checked={riders.hajj}
                  onChange={(checked) => toggleRider("hajj", checked)}
                />
              </div>
              <div className="rounded-md border border-gray-200 px-3 py-2.5 dark:border-obsidian-outline-variant">
                <Checkbox
                  id="lf-rider-ci"
                  label="Critical Illness (CI)"
                  checked={riders.ci}
                  onChange={(checked) => toggleRider("ci", checked)}
                />
              </div>
              <div className="rounded-md border border-gray-200 px-3 py-2.5 dark:border-obsidian-outline-variant">
                <Checkbox
                  id="lf-rider-waiver"
                  label="CI Waiver"
                  checked={riders.ciWaiver}
                  onChange={(checked) => toggleRider("ciWaiver", checked)}
                />
              </div>
              <div className="rounded-md border border-gray-200 px-3 py-2.5 dark:border-obsidian-outline-variant">
                <Checkbox
                  id="lf-rider-add"
                  label="ADD Rider (+RM 50k)"
                  checked={riders.add}
                  onChange={(checked) => toggleRider("add", checked)}
                />
              </div>
            </div>
          </div>
        </div>
      </ToolCard>

      {/* Validation / Empty State vs Results */}
      {resolvedAge.error ? (
        <div className="rounded-lg border border-error-200 bg-error-50 p-6 text-center text-theme-sm font-medium text-error-700 dark:border-error-500/30 dark:bg-error-500/10 dark:text-error-400">
          {resolvedAge.error}
        </div>
      ) : resolvedAge.age === null ? (
        <div className="rounded-lg border border-gray-200 bg-white p-8 text-center text-theme-sm text-gray-400 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-outline">
          Masukkan tarikh lahir atau umur (kiraan ANB 17–60 tahun) untuk melihat sebut harga Life First.
        </div>
      ) : (
        <>
          <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-gray-200 bg-white px-4 py-3 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
            <div className="flex items-center gap-2 text-theme-sm font-bold text-gray-800 dark:text-obsidian-on-surface">
              <Sparkles size={16} className="text-brand-600 dark:text-brand-500" />
              <span>
                Umur {resolvedAge.age} tahun (ANB) · {gender === "female" ? "Wanita (Female)" : "Lelaki (Male)"}
                {birthDateForDisplay ? ` · Lahir ${birthDateForDisplay}` : ""}
              </span>
            </div>
            <div className="text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
              {planMode === "presets"
                ? "3 Pakej Jadual Rasmi"
                : `Mod Custom · Base ${formatRM((customQuote?.baseSumCovered ?? 0))}`}
            </div>
          </div>

          {planMode === "presets" && presetPlans && (
            <div className="grid grid-cols-1 gap-4 lg:grid-cols-3">
              {presetPlans.map((plan, idx) => (
                <QuoteCard
                  key={plan.id}
                  title={plan.tierLabel}
                  subtitle={
                    plan.quote.riders.hajj
                      ? `Hajj ${formatRM(plan.quote.hajjSumCovered)}`
                      : `Base ${formatRM(plan.quote.baseSumCovered)}`
                  }
                  highlighted={idx === 1}
                  quote={plan.quote}
                  birthDateDisplay={birthDateForDisplay}
                />
              ))}
            </div>
          )}

          {planMode === "custom" && customQuote && (
            <div className="max-w-lg">
              <QuoteCard
                title="Sebut Harga Custom"
                subtitle={`Base ${formatRM(customQuote.baseSumCovered)}${customQuote.riders.hajj ? ` + Hajj ${formatRM(customQuote.hajjSumCovered)}` : ""}`}
                highlighted
                quote={customQuote}
                birthDateDisplay={birthDateForDisplay}
              />
            </div>
          )}
        </>
      )}
    </div>
  );
}
