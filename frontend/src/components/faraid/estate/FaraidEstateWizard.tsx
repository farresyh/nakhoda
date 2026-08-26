"use client";

import React, { useState } from "react";
import { useRouter } from "next/navigation";
import Button from "@/components/ui/button/Button";
import ComponentCard from "@/components/common/ComponentCard";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import FaraidHeirInputGrid, { emptyHeirCounts } from "@/components/faraid/FaraidHeirInputGrid";
import FaraidImpedimentDeclarations from "@/components/faraid/FaraidImpedimentDeclarations";
import FaraidNamedHeirEditor from "@/components/faraid/FaraidNamedHeirEditor";
import FaraidFamilyTree from "@/components/faraid/FaraidFamilyTree";
import FaraidResultView from "@/components/faraid/FaraidResultView";
import {
  ApiError,
  FARAID_ALIVE_AT_DEATH_LABELS,
  FARAID_HEIR_TYPES,
  FARAID_HEIR_TYPE_LABELS,
  FARAID_IMPEDIMENT_DETERMINATION_LABELS,
  FARAID_IMPEDIMENT_TYPE_LABELS,
  FARAID_LINEAGE_LABELS,
  FARAID_RELIGION_LABELS,
  FaraidAssetStatus,
  FaraidAssetType,
  FaraidCalculationResult,
  FaraidCaseHeirRow,
  FaraidConsentStatus,
  FaraidDeceasedGender,
  FaraidDraftUpdateInput,
  FaraidHartaSepencarianStatus,
  FaraidHeirImpedimentInput,
  FaraidHeirType,
  FaraidNamedHeirInput,
  FaraidObligationStatus,
  FaraidObligationType,
  FaraidWasiatValidationStatus,
  FaraidYesNoUnknown,
  createFaraidDraftCase,
  lockFaraidCase,
  updateFaraidDraftCase,
} from "@/lib/api";

const STEPS = ["Maklumat Si Mati", "Harta Pusaka", "Senarai Waris", "Semakan", "Keputusan"];

const ASSET_TYPES: FaraidAssetType[] = ["CASH", "BANK", "PROPERTY", "VEHICLE", "INVESTMENT", "KWSP", "TAKAFUL", "OTHER"];
const ASSET_STATUSES: FaraidAssetStatus[] = ["INCLUDED", "EXCLUDED", "PENDING_REVIEW"];
const ASSET_STATUS_LABELS: Record<FaraidAssetStatus, string> = {
  INCLUDED: "Disahkan (Included)",
  EXCLUDED: "Dikecualikan",
  PENDING_REVIEW: "Belum Pasti (Pending Review)",
};
const OBLIGATION_TYPES: FaraidObligationType[] = ["FUNERAL", "BANK", "PERSONAL", "ZAKAT", "NAZAR", "OTHER"];
const OBLIGATION_STATUSES: FaraidObligationStatus[] = ["CONFIRMED", "DISPUTED", "PENDING"];
const OBLIGATION_STATUS_LABELS: Record<FaraidObligationStatus, string> = {
  CONFIRMED: "Disahkan",
  DISPUTED: "Dipertikai",
  PENDING: "Belum Selesai",
};

const selectClass =
  "h-11 w-full rounded-md border border-gray-300 bg-transparent px-3 text-sm text-gray-800 shadow-theme-xs focus:border-brand-300 focus:outline-hidden focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90";

function rmToSen(rm: string): number {
  const parsed = Math.round(parseFloat(rm || "0") * 100);
  return Number.isFinite(parsed) && parsed > 0 ? parsed : 0;
}

// Row state keeps the RM amount as free-typed text (not derived from a
// sen round-trip) — a controlled input whose `value` is re-derived from an
// already-rounded number on every keystroke fights the user's cursor the
// moment they type past 2 decimal places (e.g. "500000" collapsing to
// "5.00"). Converted to sen only once, at submit time.
type AssetDraftRow = {
  type: FaraidAssetType;
  description: string;
  valueRm: string;
  estate_status: FaraidAssetStatus;
};

type ObligationDraftRow = {
  type: FaraidObligationType;
  amountRm: string;
  status: FaraidObligationStatus;
  reference: string;
};

/**
 * docs/adr.md ADR-050 #5/#11 — full 5-step wizard for Release 1B, a
 * separate route from 1A's single-scroll-form (FaraidCalculatorForm). Only
 * one PUT (the full draft-replace call, FaraidController::update()'s own
 * contract) fires — right before moving from Step 3 to Step 4 — rather than
 * saving on every step transition, since every step's state lives in this
 * component until then anyway.
 */
export default function FaraidEstateWizard() {
  const router = useRouter();
  const [step, setStep] = useState(1);
  const [caseId, setCaseId] = useState<number | null>(null);
  const [caseNumber, setCaseNumber] = useState<string | null>(null);
  const [isSaving, setIsSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const [deceasedGender, setDeceasedGender] = useState<FaraidDeceasedGender>("MALE");
  // docs/adr.md ADR-060 #5 — input mode chosen at case creation (step 1),
  // frozen once the case is locked.
  const [mode, setMode] = useState<"quick" | "named">("quick");
  const [heirCounts, setHeirCounts] = useState<Record<FaraidHeirType, number>>(emptyHeirCounts());
  const [impedimentRows, setImpedimentRows] = useState<FaraidHeirImpedimentInput[]>([]);
  const [namedHeirs, setNamedHeirs] = useState<FaraidNamedHeirInput[]>([]);
  const [assets, setAssets] = useState<AssetDraftRow[]>([]);
  const [obligations, setObligations] = useState<ObligationDraftRow[]>([]);
  const [wasiatAmountRm, setWasiatAmountRm] = useState("");
  const [wasiatValidationStatus, setWasiatValidationStatus] = useState<FaraidWasiatValidationStatus>("NONE");
  const [wasiatBeneficiaryIsHeir, setWasiatBeneficiaryIsHeir] = useState<FaraidYesNoUnknown>("UNKNOWN");
  const [wasiatHeirsConsented, setWasiatHeirsConsented] = useState<FaraidConsentStatus>("UNKNOWN");
  const [hartaClaimStatus, setHartaClaimStatus] = useState<FaraidHartaSepencarianStatus>("NONE");
  const [hartaAmountRm, setHartaAmountRm] = useState("");
  const [hartaReference, setHartaReference] = useState("");

  const [result, setResult] = useState<FaraidCalculationResult | null>(null);
  const [netEstateStatus, setNetEstateStatus] = useState<"unresolved" | "final" | null>(null);
  // docs/adr.md ADR-063 — lock returns the persisted case with heir rows;
  // passing them to FaraidResultView splits quick-mode grouped results per
  // individual here exactly like the case-detail view does.
  const [caseHeirs, setCaseHeirs] = useState<FaraidCaseHeirRow[] | undefined>(undefined);

  function setHeirCount(type: FaraidHeirType, count: number) {
    setHeirCounts((prev) => ({ ...prev, [type]: Math.max(0, count) }));
  }

  async function goToStep2() {
    setError(null);
    if (caseId !== null) {
      setStep(2);
      return;
    }
    setIsSaving(true);
    try {
      const created = await createFaraidDraftCase(deceasedGender, mode);
      setCaseId(created.id);
      setCaseNumber(created.case_number);
      setStep(2);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Tidak dapat mencipta kes baharu.");
    } finally {
      setIsSaving(false);
    }
  }

  async function saveAndGoToStep4() {
    if (caseId === null) return;
    setError(null);

    const common = {
      deceased_gender: deceasedGender,
      assets: assets.map((a) => ({
        type: a.type,
        description: a.description,
        estimated_value_sen: rmToSen(a.valueRm),
        estate_status: a.estate_status,
      })),
      obligations: obligations.map((o) => ({
        type: o.type,
        amount_sen: rmToSen(o.amountRm),
        status: o.status,
        reference: o.reference || null,
      })),
      wasiat_amount_sen: wasiatAmountRm ? rmToSen(wasiatAmountRm) : null,
      wasiat_validation_status: wasiatValidationStatus,
      wasiat_beneficiary_is_heir: wasiatBeneficiaryIsHeir,
      wasiat_heirs_consented: wasiatHeirsConsented,
      harta_sepencarian_claim_status: hartaClaimStatus,
      harta_sepencarian_confirmed_amount_sen: hartaAmountRm ? rmToSen(hartaAmountRm) : null,
      harta_sepencarian_reference: hartaReference || null,
    };

    setIsSaving(true);
    try {
      if (mode === "named") {
        const named = namedHeirs.map((r) => ({ ...r, name: r.name?.trim() ? r.name : null }));
        if (named.length === 0) {
          setError("Tambah sekurang-kurangnya seorang waris.");
          return;
        }
        await updateFaraidDraftCase(caseId, { ...common, named_heirs: named });
      } else {
        const heirs: FaraidDraftUpdateInput["heirs"] = [
          ...FARAID_HEIR_TYPES.filter((h) => !h.onlyForDeceased || h.onlyForDeceased === deceasedGender)
            .map((h) => ({ type: h.type, count: heirCounts[h.type] }))
            .filter((h) => h.count > 0),
          ...impedimentRows,
        ];

        if (heirs.length === 0) {
          setError("Pilih sekurang-kurangnya seorang waris.");
          return;
        }
        await updateFaraidDraftCase(caseId, { ...common, heirs });
      }
      setStep(4);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Tidak dapat menyimpan kes.");
    } finally {
      setIsSaving(false);
    }
  }

  async function handleLock() {
    if (caseId === null) return;
    setError(null);
    setIsSaving(true);
    try {
      const response = await lockFaraidCase(caseId);
      setResult(response.result);
      setNetEstateStatus(response.faraid_case.net_estate_status);
      setCaseHeirs(response.faraid_case.heirs);
      setStep(5);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Tidak dapat mengunci kes ini.");
    } finally {
      setIsSaving(false);
    }
  }

  function addAsset() {
    setAssets((prev) => [...prev, { type: "CASH", description: "", valueRm: "", estate_status: "PENDING_REVIEW" }]);
  }

  function updateAsset(index: number, patch: Partial<AssetDraftRow>) {
    setAssets((prev) => prev.map((a, i) => (i === index ? { ...a, ...patch } : a)));
  }

  function removeAsset(index: number) {
    setAssets((prev) => prev.filter((_, i) => i !== index));
  }

  function addObligation() {
    setObligations((prev) => [...prev, { type: "FUNERAL", amountRm: "", status: "PENDING", reference: "" }]);
  }

  function updateObligation(index: number, patch: Partial<ObligationDraftRow>) {
    setObligations((prev) => prev.map((o, i) => (i === index ? { ...o, ...patch } : o)));
  }

  function removeObligation(index: number) {
    setObligations((prev) => prev.filter((_, i) => i !== index));
  }

  return (
    <div className="space-y-6">
      <div className="no-scrollbar flex gap-2 overflow-x-auto">
        {STEPS.map((label, i) => {
          const n = i + 1;
          const active = n === step;
          const done = n < step;
          return (
            <div
              key={label}
              className={`flex shrink-0 items-center gap-2 rounded-lg px-3 py-2 text-theme-xs font-bold ${
                active
                  ? "bg-brand-500 text-brand-950"
                  : done
                    ? "bg-success-50 text-success-700 dark:bg-success-500/10 dark:text-success-400"
                    : "bg-gray-100 text-gray-500 dark:bg-obsidian-surface-container dark:text-obsidian-on-surface-variant"
              }`}
            >
              <span>{n}.</span>
              <span className="whitespace-nowrap">{label}</span>
            </div>
          );
        })}
      </div>

      {error && (
        <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
          {error}
        </div>
      )}

      {step === 1 && (
        <ComponentCard title="Maklumat Si Mati" desc="Jantina si mati menentukan waris mana yang relevan (Suami/Isteri).">
          <div className="flex gap-4">
            {(["MALE", "FEMALE"] as const).map((gender) => (
              <label key={gender} className="flex cursor-pointer items-center gap-2">
                <input
                  type="radio"
                  name="deceased_gender"
                  checked={deceasedGender === gender}
                  onChange={() => setDeceasedGender(gender)}
                  className="h-4 w-4 accent-brand-500"
                />
                <span className="text-theme-sm text-gray-700 dark:text-obsidian-on-surface">
                  {gender === "MALE" ? "Lelaki" : "Perempuan"}
                </span>
              </label>
            ))}
          </div>

          {/* docs/adr.md ADR-060 #5 — mode chosen here, at case creation. */}
          <div className="mt-6">
            <p className="mb-2 text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">Mod Input Waris</p>
            <div className="inline-flex rounded-lg bg-gray-100 p-0.5 dark:bg-obsidian-surface-container">
              {(["quick", "named"] as const).map((m) => (
                <button
                  key={m}
                  type="button"
                  onClick={() => setMode(m)}
                  className={`rounded-md px-3 py-1.5 text-theme-xs font-bold transition-colors ${
                    mode === m
                      ? "bg-white text-brand-800 shadow-sm dark:bg-obsidian-surface-container-high dark:text-brand-400"
                      : "text-gray-500 hover:text-gray-700 dark:text-obsidian-on-surface-variant dark:hover:text-obsidian-on-surface"
                  }`}
                >
                  {m === "quick" ? "Pantas (Bilangan)" : "Bernama (Individu)"}
                </button>
              ))}
            </div>
            <p className="mt-2 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
              {mode === "quick"
                ? "Andaian lalai: waris hidup, Muslim, nasab sah, tiada halangan."
                : "Setiap waris direkod sebagai individu dengan fakta agama/nasab/hidup sendiri. Fakta dipertikaikan → kes jadi Perlu Semakan Manual."}
            </p>
          </div>

          <div className="mt-6">
            <Button onClick={goToStep2} disabled={isSaving}>
              {isSaving ? "Mencipta kes..." : "Seterusnya"}
            </Button>
          </div>
        </ComponentCard>
      )}

      {step === 2 && (
        <div className="space-y-6">
          <ComponentCard title="Aset" desc="Senaraikan aset si mati. Status 'Belum Pasti' menahan jumlah RM akhir sehingga disahkan.">
            <div className="space-y-3">
              {assets.map((asset, i) => (
                <div key={i} className="grid grid-cols-1 gap-2 rounded-lg border border-gray-200 p-3 sm:grid-cols-6 dark:border-obsidian-outline-variant">
                  <select className={selectClass} value={asset.type} onChange={(e) => updateAsset(i, { type: e.target.value as FaraidAssetType })}>
                    {ASSET_TYPES.map((t) => (
                      <option key={t} value={t}>{t}</option>
                    ))}
                  </select>
                  <input
                    className="col-span-2 h-11 rounded-md border border-gray-300 bg-transparent px-3 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white/90"
                    placeholder="Keterangan"
                    value={asset.description}
                    onChange={(e) => updateAsset(i, { description: e.target.value })}
                  />
                  <input
                    type="number"
                    min="0"
                    step={0.01}
                    className="h-11 rounded-md border border-gray-300 bg-transparent px-3 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white/90"
                    placeholder="Nilai (RM)"
                    value={asset.valueRm}
                    onChange={(e) => updateAsset(i, { valueRm: e.target.value })}
                  />
                  <select className={selectClass} value={asset.estate_status} onChange={(e) => updateAsset(i, { estate_status: e.target.value as FaraidAssetStatus })}>
                    {ASSET_STATUSES.map((s) => (
                      <option key={s} value={s}>{ASSET_STATUS_LABELS[s]}</option>
                    ))}
                  </select>
                  <button type="button" onClick={() => removeAsset(i)} className="text-theme-xs font-medium text-error-600 hover:underline dark:text-error-400">
                    Padam
                  </button>
                </div>
              ))}
              <Button type="button" variant="outline" size="sm" onClick={addAsset}>+ Tambah Aset</Button>
            </div>
          </ComponentCard>

          <ComponentCard title="Perbelanjaan Pengebumian &amp; Hutang" desc="Termasuk perbelanjaan pengebumian sebagai satu jenis 'obligation' (FUNERAL).">
            <div className="space-y-3">
              {obligations.map((obligation, i) => (
                <div key={i} className="grid grid-cols-1 gap-2 rounded-lg border border-gray-200 p-3 sm:grid-cols-5 dark:border-obsidian-outline-variant">
                  <select className={selectClass} value={obligation.type} onChange={(e) => updateObligation(i, { type: e.target.value as FaraidObligationType })}>
                    {OBLIGATION_TYPES.map((t) => (
                      <option key={t} value={t}>{t}</option>
                    ))}
                  </select>
                  <input
                    type="number"
                    min="0"
                    step={0.01}
                    className="h-11 rounded-md border border-gray-300 bg-transparent px-3 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white/90"
                    placeholder="Jumlah (RM)"
                    value={obligation.amountRm}
                    onChange={(e) => updateObligation(i, { amountRm: e.target.value })}
                  />
                  <select className={selectClass} value={obligation.status} onChange={(e) => updateObligation(i, { status: e.target.value as FaraidObligationStatus })}>
                    {OBLIGATION_STATUSES.map((s) => (
                      <option key={s} value={s}>{OBLIGATION_STATUS_LABELS[s]}</option>
                    ))}
                  </select>
                  <input
                    className="col-span-1 h-11 rounded-md border border-gray-300 bg-transparent px-3 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white/90"
                    placeholder="Rujukan (pilihan)"
                    value={obligation.reference}
                    onChange={(e) => updateObligation(i, { reference: e.target.value })}
                  />
                  <button type="button" onClick={() => removeObligation(i)} className="text-theme-xs font-medium text-error-600 hover:underline dark:text-error-400">
                    Padam
                  </button>
                </div>
              ))}
              <Button type="button" variant="outline" size="sm" onClick={addObligation}>+ Tambah Perbelanjaan/Hutang</Button>
            </div>
          </ComponentCard>

          <ComponentCard title="Harta Sepencarian (Pilihan)">
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <Label>Status Tuntutan</Label>
                <select className={selectClass} value={hartaClaimStatus} onChange={(e) => setHartaClaimStatus(e.target.value as FaraidHartaSepencarianStatus)}>
                  {(["NONE", "PENDING", "CONFIRMED", "REJECTED"] as FaraidHartaSepencarianStatus[]).map((s) => (
                    <option key={s} value={s}>{s}</option>
                  ))}
                </select>
              </div>
              <div>
                <Label htmlFor="harta_amount">Jumlah Disahkan (RM)</Label>
                <Input id="harta_amount" type="number" min="0" step={0.01} value={hartaAmountRm} onChange={(e) => setHartaAmountRm(e.target.value)} />
              </div>
              <div className="sm:col-span-2">
                <Label htmlFor="harta_reference">Rujukan (pilihan)</Label>
                <Input id="harta_reference" value={hartaReference} onChange={(e) => setHartaReference(e.target.value)} />
              </div>
            </div>
          </ComponentCard>

          <ComponentCard title="Wasiat (Pilihan)">
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <Label htmlFor="wasiat_amount">Jumlah Wasiat (RM)</Label>
                <Input id="wasiat_amount" type="number" min="0" step={0.01} value={wasiatAmountRm} onChange={(e) => setWasiatAmountRm(e.target.value)} />
              </div>
              <div>
                <Label>Status Pengesahan</Label>
                <select className={selectClass} value={wasiatValidationStatus} onChange={(e) => setWasiatValidationStatus(e.target.value as FaraidWasiatValidationStatus)}>
                  {(["NONE", "VALIDATED", "PENDING", "DISPUTED"] as FaraidWasiatValidationStatus[]).map((s) => (
                    <option key={s} value={s}>{s}</option>
                  ))}
                </select>
              </div>
              <div>
                <Label>Penerima Waris?</Label>
                <select className={selectClass} value={wasiatBeneficiaryIsHeir} onChange={(e) => setWasiatBeneficiaryIsHeir(e.target.value as FaraidYesNoUnknown)}>
                  {(["UNKNOWN", "YES", "NO"] as FaraidYesNoUnknown[]).map((s) => (
                    <option key={s} value={s}>{s}</option>
                  ))}
                </select>
              </div>
              <div>
                <Label>Waris Bersetuju?</Label>
                <select className={selectClass} value={wasiatHeirsConsented} onChange={(e) => setWasiatHeirsConsented(e.target.value as FaraidConsentStatus)}>
                  {(["UNKNOWN", "YES", "NO", "NOT_APPLICABLE"] as FaraidConsentStatus[]).map((s) => (
                    <option key={s} value={s}>{s}</option>
                  ))}
                </select>
              </div>
            </div>
          </ComponentCard>

          <div className="flex items-center gap-3">
            <Button type="button" variant="outline" onClick={() => setStep(1)}>Kembali</Button>
            <Button type="button" onClick={() => setStep(3)}>Seterusnya</Button>
          </div>
        </div>
      )}

      {step === 3 && (
        <div className="space-y-6">
          {mode === "named" ? (
            <FaraidNamedHeirEditor deceasedGender={deceasedGender} rows={namedHeirs} onChange={setNamedHeirs} />
          ) : (
            <>
              <FaraidHeirInputGrid deceasedGender={deceasedGender} heirCounts={heirCounts} onSetCount={setHeirCount} />
              <FaraidImpedimentDeclarations deceasedGender={deceasedGender} rows={impedimentRows} onChange={setImpedimentRows} />
            </>
          )}
          <div className="flex items-center gap-3">
            <Button type="button" variant="outline" onClick={() => setStep(2)}>Kembali</Button>
            <Button type="button" onClick={saveAndGoToStep4} disabled={isSaving}>
              {isSaving ? "Menyimpan..." : "Seterusnya"}
            </Button>
          </div>
        </div>
      )}

      {step === 4 && (
        <ComponentCard title="Semakan" desc="Semak semula sebelum kira & kunci — anggaran sahaja, bukan pengesahan hukum rasmi.">
          <div className="space-y-3 text-theme-sm text-gray-700 dark:text-obsidian-on-surface">
            <p>Jantina si mati: <strong>{deceasedGender === "MALE" ? "Lelaki" : "Perempuan"}</strong></p>
            <p>Mod input: <strong>{mode === "named" ? "Bernama (individu)" : "Pantas (bilangan)"}</strong></p>
            <p>Bilangan aset direkod: <strong>{assets.length}</strong></p>
            <p>Bilangan perbelanjaan/hutang direkod: <strong>{obligations.length}</strong></p>
            {obligations.some((o) => o.status !== "CONFIRMED") && (
              <p className="text-warning-700 dark:text-warning-400">
                Ada perbelanjaan/hutang belum disahkan — jumlah RM akan ditahan sehingga selesai, pecahan waris tetap dikira.
              </p>
            )}
            {assets.some((a) => a.estate_status === "PENDING_REVIEW") && (
              <p className="text-warning-700 dark:text-warning-400">
                Ada aset belum pasti — jumlah RM akan ditahan sehingga disahkan, pecahan waris tetap dikira.
              </p>
            )}
          </div>

          {/* docs/adr.md ADR-060 #14 — named mode shows the raw per-person
              facts here (before calculation), where the agent needs to see
              exactly what was declared; the result view only shows the
              resolved status badge, not every fact. */}
          {mode === "named" && namedHeirs.length > 0 && (
            <div className="mt-4 space-y-2">
              <h4 className="font-semibold text-gray-800 text-theme-sm dark:text-obsidian-on-surface">Fakta Waris</h4>
              {namedHeirs.map((h, i) => (
                <div key={i} className="flex flex-wrap items-center gap-2 text-theme-sm text-gray-700 dark:text-obsidian-on-surface">
                  <strong>{h.name || (FARAID_HEIR_TYPE_LABELS[h.type] ?? h.type)}</strong>
                  <span className="text-gray-400 dark:text-obsidian-on-surface-variant">({FARAID_HEIR_TYPE_LABELS[h.type]})</span>
                  <span>·</span>
                  <span>{FARAID_ALIVE_AT_DEATH_LABELS[h.alive_at_death_status]}</span>
                  <span>·</span>
                  <span>{FARAID_RELIGION_LABELS[h.religion_status]}</span>
                  <span>·</span>
                  <span>{FARAID_LINEAGE_LABELS[h.lineage_status]}</span>
                  {h.impediment_determination && (
                    <>
                      <span>·</span>
                      <span className="text-error-600 dark:text-error-400">
                        {FARAID_IMPEDIMENT_TYPE_LABELS[h.impediment_type ?? "DIFFERENT_RELIGION"]} ({FARAID_IMPEDIMENT_DETERMINATION_LABELS[h.impediment_determination]})
                      </span>
                    </>
                  )}
                </div>
              ))}
            </div>
          )}

          {/* docs/adr.md ADR-056 #2(a) — structure-only preview (no status
              colors, not yet calculated) so the agent confirms the heir list
              before "Kira & Kunci". */}
          <div className="mt-4 rounded-lg border border-gray-200 bg-white dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
            <FaraidFamilyTree deceasedGender={deceasedGender} heirCounts={heirCounts} impedimentRows={impedimentRows} />
          </div>
          <div className="mt-6 flex items-center gap-3">
            <Button type="button" variant="outline" onClick={() => setStep(3)}>Kembali</Button>
            <Button type="button" onClick={handleLock} disabled={isSaving}>
              {isSaving ? "Mengira..." : "Kira & Kunci"}
            </Button>
          </div>
        </ComponentCard>
      )}

      {step === 5 && result && (
        <ComponentCard
          title={`Keputusan${caseNumber ? ` — ${caseNumber}` : ""}`}
          desc={
            netEstateStatus === "unresolved"
              ? "Jumlah RM ditahan sehingga semua fakta kewangan disahkan — anda boleh kembali ke kes ini bila-bila masa untuk kunci semula."
              : "Kes ini telah dikunci dan disimpan di bawah Cases."
          }
        >
          <FaraidResultView result={result} netEstateStatus={netEstateStatus ?? undefined} deceasedGender={deceasedGender} caseHeirs={caseHeirs} mode={mode} />
          <div className="mt-4">
            <button
              type="button"
              onClick={() => router.push("/faraid/cases")}
              className="text-theme-sm font-medium text-brand-800 hover:underline dark:text-brand-500"
            >
              Lihat semua kes →
            </button>
          </div>
        </ComponentCard>
      )}
    </div>
  );
}
