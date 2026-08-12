"use client";

import React, { useEffect, useState } from "react";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import Button from "@/components/ui/button/Button";
import {
  ArrowLeft,
  ArrowRight,
  CheckCircle2,
  Clock,
  FolderOpen,
  GraduationCap,
  Landmark,
  Pencil,
  Printer,
  Save,
  Shield,
  Sparkles,
  Trash2,
  User,
  Wallet,
  X,
} from "lucide-react";
import FormulaInfo from "../FormulaInfo";
import { formatRM } from "../rm";

type Marital = "single" | "married" | "widowed";
type Client = { name: string; age: number; marital: Marital; children: number };
type Protection = { monthly: number; asset: number };
type Asset = { type: string; value: number };
type EducationChild = { name: string; age: number; uniAge: number; target: number };
type Tap = { type: string; tap: number };
type Strategy = { allocate: number; takaful: number; taps: Tap[] };
type DameState = {
  id: string | null;
  client: Client;
  protection: Protection;
  assets: Asset[];
  education: EducationChild[];
  strategy: Strategy;
};
type SavedAnalysis = Omit<DameState, "id"> & { id: string; savedAt: number; gap: number };

const ASSET_TYPES = ["ASB", "Tabung Haji", "Simpanan Bank", "Fixed Deposit", "Unit Trust", "Hartanah", "KWSP", "Lain-lain"];
const EDU_TARGETS = [50000, 100000, 250000, 500000];
const SESSION_KEY = "nakhoda_dame_session";
const ANALYSES_KEY = "nakhoda_dame_analyses";

function freshState(): DameState {
  return {
    id: null,
    client: { name: "", age: 0, marital: "married", children: 0 },
    protection: { monthly: 0, asset: 0 },
    assets: [],
    education: [],
    strategy: { allocate: 0, takaful: 0, taps: [] },
  };
}

function totalAsset(s: DameState): number {
  return s.assets.reduce((sum, a) => sum + (a.value || 0), 0);
}
function totalEdu(s: DameState): number {
  return s.education.reduce((sum, e) => sum + (e.target || 0), 0);
}

function DameFormula() {
  return (
    <FormulaInfo title="DAME Strategy">
      <p>
        <strong>Keperluan Komitmen 12 Bulan</strong> = Komitmen Bulanan × 12
      </p>
      <p>
        <strong>Jurang Perlindungan</strong> = (Komitmen 12 Bulan + Sasaran Pendidikan) − Jumlah Aset
      </p>
      <p>
        <strong>myPusaka</strong>: aset yang dialihkan (&quot;tap&quot;) tak berkurang nilai, tapi keluarga dapat
        perlindungan tambahan tetap RM 500,000 sebaik sahaja ada sebarang jumlah dialihkan.
      </p>
    </FormulaInfo>
  );
}

// docs/adr.md ADR-046 #3/#4 — 6-step needs-analysis wizard ported verbatim
// from dame-strategy.html; "saved analyses" persist to localStorage only,
// exactly like the source (browser-local, not synced to the backend).
export default function DameStrategyCalculator() {
  const [screen, setScreen] = useState<"home" | "prev" | "wizard">("home");
  const [step, setStep] = useState(1);
  const [S, setS] = useState<DameState>(freshState());

  useEffect(() => {
    try {
      localStorage.setItem(SESSION_KEY, JSON.stringify({ S, step }));
    } catch {
      // best-effort — losing an in-progress session on a full storage quota
      // is not worth surfacing an error for.
    }
  }, [S, step]);

  function startNew() {
    setS(freshState());
    setStep(1);
    setScreen("wizard");
  }

  function saveAnalysis() {
    const id = S.id ?? Date.now().toString(36) + Math.random().toString(36).slice(2, 6);
    const gap = Math.max(0, S.protection.monthly * 12 + totalEdu(S) - (totalAsset(S) || S.protection.asset));
    const rec: SavedAnalysis = { ...S, id, savedAt: Date.now(), gap };
    try {
      const list: SavedAnalysis[] = JSON.parse(localStorage.getItem(ANALYSES_KEY) || "[]");
      const idx = list.findIndex((a) => a.id === id);
      if (idx >= 0) list[idx] = rec;
      else list.unshift(rec);
      localStorage.setItem(ANALYSES_KEY, JSON.stringify(list));
      setS({ ...S, id });
    } catch {
      // best-effort persistence, same as source.
    }
  }

  function loadAnalysis(a: SavedAnalysis) {
    setS({ id: a.id, client: a.client, protection: a.protection, assets: a.assets, education: a.education, strategy: a.strategy });
    setScreen("wizard");
    setStep(1);
  }

  function deleteAnalysis(id: string) {
    try {
      const list: SavedAnalysis[] = JSON.parse(localStorage.getItem(ANALYSES_KEY) || "[]");
      localStorage.setItem(ANALYSES_KEY, JSON.stringify(list.filter((a) => a.id !== id)));
    } catch {
      // best-effort, same as source.
    }
  }

  if (screen === "home") return <HomeScreen onStart={startNew} onPrev={() => setScreen("prev")} />;
  if (screen === "prev")
    return <PrevScreen onBack={() => setScreen("home")} onLoad={loadAnalysis} onDelete={deleteAnalysis} />;

  return (
    <WizardScreen
      S={S}
      setS={setS}
      step={step}
      setStep={setStep}
      onBack={() => (step <= 1 ? setScreen("home") : setStep(step - 1))}
      onSave={saveAnalysis}
      onReset={startNew}
    />
  );
}

function HomeScreen({ onStart, onPrev }: { onStart: () => void; onPrev: () => void }) {
  return (
    <div className="flex flex-col items-center justify-center gap-4 rounded-xl border border-gray-200 bg-white p-12 text-center dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
      <div className="flex items-center gap-2">
        <div className="text-2xl font-black text-gray-800 dark:text-obsidian-on-surface">DAME Strategy</div>
        <DameFormula />
      </div>
      <div className="text-theme-sm font-semibold uppercase tracking-wide text-gray-400 dark:text-obsidian-outline">Kenal Pasti · Lindungi · Rancang</div>
      <Button className="mt-4 w-full max-w-xs" onClick={onStart}>
        Mula Analisis
      </Button>
      <button
        onClick={onPrev}
        className="flex items-center gap-1.5 text-theme-sm font-bold text-gray-500 hover:text-gray-700 dark:text-obsidian-on-surface-variant"
      >
        <FolderOpen size={16} /> Analisis Terdahulu
      </button>
    </div>
  );
}

function PrevScreen({
  onBack,
  onLoad,
  onDelete,
}: {
  onBack: () => void;
  onLoad: (a: SavedAnalysis) => void;
  onDelete: (id: string) => void;
}) {
  const [list, setList] = useState<SavedAnalysis[]>(() => {
    try {
      return JSON.parse(localStorage.getItem(ANALYSES_KEY) || "[]");
    } catch {
      return [];
    }
  });

  return (
    <div className="rounded-xl border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
      <button onClick={onBack} className="mb-4 flex items-center gap-1 text-theme-sm font-bold text-brand-800 dark:text-brand-500">
        <ArrowLeft size={16} /> Balik
      </button>
      {list.length === 0 ? (
        <div className="py-12 text-center text-gray-400 dark:text-obsidian-outline">
          <FolderOpen size={40} className="mx-auto mb-3" />
          <div>Tiada analisis disimpan.</div>
          <div className="mt-2 text-theme-xs">Simpan analisis pertama anda dari skrin Ringkasan.</div>
        </div>
      ) : (
        <div className="space-y-3">
          {list.map((a) => (
            <div key={a.id} className="flex items-center gap-3 rounded-2xl border border-gray-100 p-4 dark:border-obsidian-outline-variant">
              <button className="flex-1 text-left" onClick={() => onLoad(a)}>
                <div className="font-bold text-gray-800 dark:text-obsidian-on-surface">{a.client?.name || "Klien"}</div>
                <div className="text-theme-xs text-gray-400 dark:text-obsidian-outline">
                  {a.client?.age ? `${a.client.age} thn · ` : ""}
                  {new Date(a.savedAt).toLocaleDateString("ms-MY", { day: "numeric", month: "short", year: "numeric" })}
                </div>
              </button>
              <div className={`text-theme-sm font-bold ${a.gap > 0 ? "text-error-600 dark:text-error-500" : "text-success-600 dark:text-success-500"}`}>
                {a.gap > 0 ? `Gap: ${formatRM(a.gap)}` : "Mencukupi"}
              </div>
              <button
                onClick={() => {
                  onDelete(a.id);
                  setList((prev) => prev.filter((x) => x.id !== a.id));
                }}
                className="p-2 text-gray-400 dark:text-obsidian-outline"
              >
                <Trash2 size={18} />
              </button>
            </div>
          ))}
        </div>
      )}
    </div>
  );
}

const PROGRESS = ["Perlindungan", "Aset", "Pendidikan", "Ringkasan"];
function progressIndexForStep(step: number): number {
  return { 2: 0, 3: 1, 4: 2, 5: 3, 6: 3 }[step] ?? -1;
}

function Bar({ label, value, ratio, tone }: { label: string; value: number; ratio: number; tone: "success" | "brand" | "error" | "warning" }) {
  const pct = Math.round(Math.min(Math.max(ratio, 0), 1) * 100);
  const toneClasses = {
    success: { text: "text-success-600 dark:text-success-500", bg: "bg-success-500" },
    brand: { text: "text-brand-800 dark:text-brand-500", bg: "bg-brand-500" },
    error: { text: "text-error-600 dark:text-error-500", bg: "bg-error-500" },
    warning: { text: "text-warning-600 dark:text-orange-400", bg: "bg-warning-500" },
  }[tone];
  return (
    <div className="mb-3">
      <div className="mb-1 flex justify-between text-theme-xs font-bold">
        <span className="text-gray-800 dark:text-obsidian-on-surface">{label}</span>
        <span className={toneClasses.text}>{formatRM(value)}</span>
      </div>
      <div className="h-2.5 rounded-full bg-gray-100 dark:bg-obsidian-surface-container-high">
        <div className={`h-full rounded-full transition-all ${toneClasses.bg}`} style={{ width: `${pct}%` }} />
      </div>
    </div>
  );
}

function WizardScreen({
  S,
  setS,
  step,
  setStep,
  onBack,
  onSave,
  onReset,
}: {
  S: DameState;
  setS: (s: DameState) => void;
  step: number;
  setStep: (n: number) => void;
  onBack: () => void;
  onSave: () => void;
  onReset: () => void;
}) {
  const annual = S.protection.monthly * 12;
  const ta = totalAsset(S) || S.protection.asset;
  const edu = totalEdu(S);
  const need = annual + edu;
  const gap = Math.max(0, need - ta);

  return (
    <div className="space-y-5">
      <div className="rounded-xl border border-gray-200 bg-white p-4 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
        <div className="mb-3 flex items-center justify-between">
          <button onClick={onBack} className="flex items-center gap-1 text-theme-sm font-bold text-brand-800 dark:text-brand-500">
            <ArrowLeft size={16} /> Balik
          </button>
          <DameFormula />
        </div>
        <div className="flex gap-4 overflow-x-auto text-theme-xs font-bold text-gray-400 dark:text-obsidian-outline">
          {PROGRESS.map((label, i) => (
            <span
              key={label}
              className={
                i === progressIndexForStep(step)
                  ? "text-brand-800 dark:text-brand-500"
                  : i < progressIndexForStep(step)
                    ? "text-success-600 dark:text-success-500"
                    : ""
              }
            >
              {label}
              {i < PROGRESS.length - 1 ? " →" : ""}
            </span>
          ))}
        </div>
      </div>

      {step === 1 && <Step1Client S={S} setS={setS} onNext={() => setStep(2)} />}
      {step === 2 && <Step2Protection S={S} setS={setS} onBack={() => setStep(1)} onNext={() => setStep(3)} />}
      {step === 3 && <Step3Assets S={S} setS={setS} onBack={() => setStep(2)} onNext={() => setStep(4)} />}
      {step === 4 && (
        <Step4Education S={S} setS={setS} ta={ta} annual={annual} edu={edu} need={need} gap={gap} onBack={() => setStep(3)} onNext={() => setStep(5)} />
      )}
      {step === 5 && <Step5Strategy S={S} setS={setS} onBack={() => setStep(4)} onNext={() => setStep(6)} />}
      {step === 6 && (
        <Step6Summary S={S} ta={ta} annual={annual} edu={edu} need={need} gap={gap} onEdit={() => setStep(1)} onSave={onSave} onReset={onReset} />
      )}
    </div>
  );
}

function Step1Client({ S, setS, onNext }: { S: DameState; setS: (s: DameState) => void; onNext: () => void }) {
  return (
    <div className="rounded-xl border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
      <div className="mb-1 flex items-center gap-2 text-lg font-black text-gray-800 dark:text-obsidian-on-surface">
        <User size={20} /> Maklumat Klien
      </div>
      <p className="mb-5 text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">Masukkan maklumat asas klien untuk memulakan analisis kewangan.</p>
      <div className="space-y-4">
        <div>
          <Label>Nama Penuh</Label>
          <Input placeholder="Nama klien" value={S.client.name} onChange={(e) => setS({ ...S, client: { ...S.client, name: e.target.value } })} />
        </div>
        <div>
          <Label>Umur</Label>
          <Input
            type="number"
            placeholder="35"
            value={S.client.age || ""}
            onChange={(e) => setS({ ...S, client: { ...S.client, age: +e.target.value || 0 } })}
          />
        </div>
        <div>
          <Label>Status Perkahwinan</Label>
          <div className="flex flex-wrap gap-2">
            {(["single", "married", "widowed"] as Marital[]).map((m) => (
              <button
                key={m}
                type="button"
                onClick={() => setS({ ...S, client: { ...S.client, marital: m } })}
                className={`rounded-xl border-2 px-4 py-2 text-theme-sm font-bold ${
                  S.client.marital === m ? "border-brand-500 bg-brand-500 text-brand-950" : "border-gray-200 text-gray-500 dark:border-obsidian-outline-variant dark:text-obsidian-on-surface-variant"
                }`}
              >
                {m === "single" ? "Bujang" : m === "married" ? "Berkahwin" : "Balu/Duda"}
              </button>
            ))}
          </div>
        </div>
        <div>
          <Label>Bilangan Anak</Label>
          <div className="inline-flex items-center overflow-hidden rounded-xl border-2 border-gray-200 dark:border-obsidian-outline-variant">
            <button
              type="button"
              onClick={() => setS({ ...S, client: { ...S.client, children: Math.max(0, S.client.children - 1) } })}
              className="px-5 py-3 text-xl font-bold text-gray-800 dark:text-obsidian-on-surface"
            >
              −
            </button>
            <div className="px-6 py-3 text-lg font-black text-gray-800 dark:text-obsidian-on-surface">{S.client.children}</div>
            <button
              type="button"
              onClick={() => setS({ ...S, client: { ...S.client, children: S.client.children + 1 } })}
              className="px-5 py-3 text-xl font-bold text-gray-800 dark:text-obsidian-on-surface"
            >
              +
            </button>
          </div>
        </div>
      </div>
      <Button className="mt-6 flex w-full items-center justify-center gap-2" onClick={onNext}>
        Seterusnya <ArrowRight size={16} />
      </Button>
    </div>
  );
}

function Step2Protection({
  S,
  setS,
  onBack,
  onNext,
}: {
  S: DameState;
  setS: (s: DameState) => void;
  onBack: () => void;
  onNext: () => void;
}) {
  const annual = S.protection.monthly * 12;
  const rem = S.protection.asset - annual;

  return (
    <div className="rounded-xl border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
      <div className="mb-1 flex items-center gap-2 text-lg font-black text-gray-800 dark:text-obsidian-on-surface">
        <Shield size={20} /> Perlindungan Keluarga
      </div>
      <p className="mb-4 text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">Langkah pertama — fahami komitmen kewangan semasa.</p>
      <Consult text={'"Berapakah jumlah komitmen bulanan anda dari sekarang sehingga setahun akan datang?"'} />
      <div className="mt-4">
        <Label>Komitmen Bulanan (RM)</Label>
        <Input
          type="number"
          placeholder="5,000"
          value={S.protection.monthly || ""}
          onChange={(e) => setS({ ...S, protection: { ...S.protection, monthly: parseFloat(e.target.value) || 0 } })}
        />
      </div>

      {S.protection.monthly > 0 && (
        <>
          <div className="mt-4 flex items-center justify-between rounded-2xl bg-gray-50 p-4 dark:bg-obsidian-surface-container-high">
            <div>
              <div className="text-theme-xs font-bold text-gray-500 dark:text-obsidian-on-surface-variant">Keperluan Komitmen 12 Bulan</div>
              <div className="text-theme-xs text-brand-800 dark:text-brand-500">RM {S.protection.monthly.toLocaleString("en-MY")} × 12 bulan</div>
            </div>
            <div className="text-xl font-black text-brand-800 dark:text-brand-500">{formatRM(annual)}</div>
          </div>
          <Consult text={'"Berapakah jumlah aset atau simpanan yang anda miliki sekarang?"'} className="mt-4" />
          <div className="mt-3">
            <Label>Jumlah Aset / Simpanan Semasa (RM)</Label>
            <Input
              type="number"
              placeholder="100,000"
              value={S.protection.asset || ""}
              onChange={(e) => setS({ ...S, protection: { ...S.protection, asset: parseFloat(e.target.value) || 0 } })}
            />
          </div>
        </>
      )}

      {S.protection.monthly > 0 && S.protection.asset > 0 && (
        <div className="mt-4 space-y-2">
          <Bar label="Aset Semasa" value={S.protection.asset} ratio={S.protection.asset / Math.max(S.protection.asset, annual, 1)} tone="success" />
          <Bar label="12-Bln Komitmen" value={annual} ratio={annual / Math.max(S.protection.asset, annual, 1)} tone="brand" />
          <div className="flex justify-between text-theme-sm font-bold">
            <span className="text-gray-800 dark:text-obsidian-on-surface">{rem >= 0 ? "Baki Aset" : "Defisit"}</span>
            <span className={rem >= 0 ? "text-success-600 dark:text-success-500" : "text-error-600 dark:text-error-500"}>{formatRM(rem)}</span>
          </div>
          <Consult
            text={
              '"Sekiranya berlaku sesuatu yang tidak dijangka, keluarga masih memerlukan wang tunai untuk meneruskan komitmen harian." "Persoalannya, adakah aset yang ditinggalkan boleh digunakan oleh keluarga dengan segera?"'
            }
          />
        </div>
      )}

      <StepNav onBack={onBack} onNext={onNext} nextLabel="Analisis Aset" />
    </div>
  );
}

function Step3Assets({ S, setS, onBack, onNext }: { S: DameState; setS: (s: DameState) => void; onBack: () => void; onNext: () => void }) {
  const annual = S.protection.monthly * 12;
  const total = totalAsset(S);
  const rem = total - annual;
  const showSummary = S.assets.length > 0 && total > 0;

  function toggleType(type: string) {
    const exists = S.assets.some((a) => a.type === type);
    setS({ ...S, assets: exists ? S.assets.filter((a) => a.type !== type) : [...S.assets, { type, value: 0 }] });
  }
  function setValue(type: string, value: number) {
    setS({ ...S, assets: S.assets.map((a) => (a.type === type ? { ...a, value } : a)) });
  }

  return (
    <div className="rounded-xl border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
      <div className="mb-1 flex items-center gap-2 text-lg font-black text-gray-800 dark:text-obsidian-on-surface">
        <Wallet size={20} /> Aset & Simpanan
      </div>
      <p className="mb-4 text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">Pilih jenis aset yang dimiliki dan masukkan nilai anggaran semasa.</p>
      <div className="mb-3 text-theme-xs font-bold uppercase tracking-wide text-gray-400 dark:text-obsidian-outline">Jenis Aset</div>
      <div className="mb-4 flex flex-wrap gap-2">
        {ASSET_TYPES.map((type) => (
          <button
            key={type}
            type="button"
            onClick={() => toggleType(type)}
            className={`rounded-xl border-2 px-4 py-2 text-theme-sm font-bold ${
              S.assets.some((a) => a.type === type)
                ? "border-brand-500 bg-brand-50 text-brand-800 dark:text-brand-500 dark:bg-brand-500/10"
                : "border-gray-200 text-gray-500 dark:border-obsidian-outline-variant dark:text-obsidian-on-surface-variant"
            }`}
          >
            {type}
          </button>
        ))}
      </div>
      <div className="space-y-2">
        {S.assets.map((a) => (
          <div key={a.type} className="flex items-center justify-between gap-3 border-b border-gray-100 py-2 dark:border-obsidian-outline-variant">
            <span className="flex-1 font-bold text-theme-sm text-gray-800 dark:text-obsidian-on-surface">{a.type}</span>
            <div className="flex items-center gap-1 rounded-xl border-2 border-gray-200 px-2 dark:border-obsidian-outline-variant">
              <span className="text-theme-xs font-bold text-gray-400 dark:text-obsidian-outline">RM</span>
              <input
                type="number"
                placeholder="0"
                value={a.value || ""}
                onChange={(e) => setValue(a.type, Math.max(0, parseFloat(e.target.value) || 0))}
                className="w-28 bg-transparent py-2 text-theme-sm font-bold text-gray-800 outline-none dark:text-obsidian-on-surface"
              />
            </div>
          </div>
        ))}
      </div>

      {showSummary && (
        <div className="mt-4 rounded-2xl bg-gray-50 p-4 dark:bg-obsidian-surface-container-high">
          <Consult text={'"Tahniah! Anda telah berjaya membina aset yang bernilai:"'} />
          <div className="py-3 text-center">
            <div className="text-theme-xs font-bold text-gray-400 dark:text-obsidian-outline">Jumlah Keseluruhan Aset</div>
            <div className="text-3xl font-black text-success-600 dark:text-success-500">{formatRM(total)}</div>
          </div>
          <Bar label="Jumlah Aset" value={total} ratio={total / Math.max(total, annual, 1)} tone="success" />
          {annual > 0 && <Bar label="− 12-Bln Komitmen" value={annual} ratio={annual / Math.max(total, annual, 1)} tone="brand" />}
          <Bar
            label={rem >= 0 ? "Baki Aset" : "Defisit"}
            value={Math.abs(rem)}
            ratio={Math.max(0, rem) / Math.max(total, annual, 1)}
            tone={rem >= 0 ? "success" : "error"}
          />
          <Consult
            text={
              '"Namun, memiliki aset dan mempunyai akses segera kepada wang tunai adalah dua perkara yang berbeza." "Sekiranya berlaku kematian, sesetengah aset mungkin memerlukan proses pentadbiran pusaka sebelum dapat digunakan sepenuhnya oleh waris."'
            }
          />
        </div>
      )}

      <StepNav onBack={onBack} onNext={onNext} nextLabel="Analisis Pendidikan" />
    </div>
  );
}

function Step4Education({
  S,
  setS,
  ta,
  annual,
  edu,
  need,
  gap,
  onBack,
  onNext,
}: {
  S: DameState;
  setS: (s: DameState) => void;
  ta: number;
  annual: number;
  edu: number;
  need: number;
  gap: number;
  onBack: () => void;
  onNext: () => void;
}) {
  const children = S.education.length ? S.education : Array.from({ length: S.client.children }, () => ({ name: "", age: 0, uniAge: 18, target: 0 }));

  function setChildren(next: EducationChild[]) {
    setS({ ...S, education: next });
  }
  function updateChild(i: number, patch: Partial<EducationChild>) {
    const next = children.map((c, idx) => (idx === i ? { ...c, ...patch } : c));
    setChildren(next);
  }

  return (
    <div className="rounded-xl border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
      <div className="mb-1 flex items-center gap-2 text-lg font-black text-gray-800 dark:text-obsidian-on-surface">
        <GraduationCap size={20} /> Perancangan Pendidikan Anak
      </div>
      <p className="mb-4 text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
        Rancang kos pendidikan setiap anak untuk memastikan masa depan mereka terjamin.
      </p>
      <Consult text={"Pengajian Dalam Negara — sasaran dari RM 50,000. Pengajian Luar Negara — potensi sehingga RM 500,000."} />

      <div className="mt-4 space-y-4">
        {children.map((c, i) => {
          const yrs = Math.max(0, (c.uniAge || 18) - (c.age || 0));
          const isCustom = ![0, ...EDU_TARGETS].includes(c.target) && c.target > 0;
          return (
            <div key={i} className="rounded-2xl border-2 border-gray-100 p-4 dark:border-obsidian-outline-variant">
              <div className="mb-3 flex items-center justify-between">
                <span className="font-bold text-gray-800 dark:text-obsidian-on-surface">Anak {i + 1}</span>
                <button className="flex items-center gap-1 text-theme-xs text-gray-400 dark:text-obsidian-outline" onClick={() => setChildren(children.filter((_, idx) => idx !== i))}>
                  <X size={14} /> Buang
                </button>
              </div>
              <div className="mb-3">
                <Label>Nama</Label>
                <Input placeholder="Nama anak" value={c.name} onChange={(e) => updateChild(i, { name: e.target.value })} />
              </div>
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <Label>Umur Sekarang</Label>
                  <Input type="number" placeholder="0" value={c.age || ""} onChange={(e) => updateChild(i, { age: +e.target.value || 0 })} />
                </div>
                <div>
                  <Label>Umur Ke Universiti</Label>
                  <Input type="number" placeholder="18" value={c.uniAge || 18} onChange={(e) => updateChild(i, { uniAge: +e.target.value || 18 })} />
                </div>
              </div>
              {yrs > 0 && (
                <div className="mt-2 inline-flex items-center gap-1 rounded-full bg-brand-50 px-3 py-1 text-theme-xs font-bold text-brand-800 dark:text-brand-500 dark:bg-brand-500/10">
                  <Clock size={12} /> {yrs} tahun lagi
                </div>
              )}
              <Label className="mt-3">Sasaran Kos Pendidikan</Label>
              <div className="flex flex-wrap gap-2">
                {EDU_TARGETS.map((t) => (
                  <button
                    key={t}
                    type="button"
                    onClick={() => updateChild(i, { target: t })}
                    className={`rounded-xl border-2 px-3 py-2 text-theme-xs font-bold ${
                      c.target === t
                        ? "border-brand-500 bg-brand-50 text-brand-800 dark:text-brand-500 dark:bg-brand-500/10"
                        : "border-gray-200 text-gray-500 dark:border-obsidian-outline-variant"
                    }`}
                  >
                    {t >= 1000000 ? `${t / 1000000}jt` : `RM ${t / 1000}k`}
                  </button>
                ))}
                <button
                  type="button"
                  onClick={() => updateChild(i, { target: 0 })}
                  className={`rounded-xl border-2 px-3 py-2 text-theme-xs font-bold ${
                    isCustom ? "border-brand-500 bg-brand-50 text-brand-800 dark:text-brand-500 dark:bg-brand-500/10" : "border-gray-200 text-gray-500 dark:border-obsidian-outline-variant"
                  }`}
                >
                  Lain
                </button>
              </div>
              {isCustom && (
                <div className="mt-2">
                  <Input type="number" placeholder="Jumlah lain" value={c.target || ""} onChange={(e) => updateChild(i, { target: Math.max(0, +e.target.value || 0) })} />
                </div>
              )}
              {c.target > 0 && <div className="mt-2 text-theme-sm font-black text-brand-800 dark:text-brand-500">Sasaran: {formatRM(c.target)}</div>}
            </div>
          );
        })}
      </div>

      {children.length < 8 && (
        <button className="mt-3 w-full rounded-2xl border-2 border-gray-200 py-3 text-theme-sm font-bold text-gray-600 dark:border-obsidian-outline-variant dark:text-obsidian-on-surface-variant" onClick={() => setChildren([...children, { name: "", age: 0, uniAge: 18, target: 0 }])}>
          + Tambah Anak
        </button>
      )}

      {need > 0 && (
        <div className="mt-5 rounded-2xl bg-gray-50 p-4 dark:bg-obsidian-surface-container-high">
          <div className="mb-3 text-theme-xs font-bold uppercase tracking-wide text-gray-400 dark:text-obsidian-outline">Jumlah Keperluan Kewangan</div>
          <Bar label="Jumlah Aset" value={ta} ratio={ta / Math.max(ta, need, 1)} tone="success" />
          {annual > 0 && <Bar label="− Komitmen 12 Bulan" value={annual} ratio={annual / Math.max(ta, need, 1)} tone="brand" />}
          {edu > 0 && <Bar label="− Sasaran Pendidikan" value={edu} ratio={edu / Math.max(ta, need, 1)} tone="warning" />}
          <div className="mt-3 rounded-2xl bg-error-50 p-5 text-center dark:bg-error-500/10">
            <div className="text-theme-xs font-bold uppercase tracking-wide text-gray-500 dark:text-obsidian-on-surface-variant">Jurang Perlindungan</div>
            <div className="text-4xl font-black text-error-600 dark:text-error-500">{formatRM(gap)}</div>
            <div className="mt-1 flex items-center justify-center gap-1 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
              {gap <= 0 && <CheckCircle2 size={14} className="text-success-500" />}
              {gap <= 0 ? "Aset anda mencukupi!" : "Jumlah tambahan perlindungan yang diperlukan"}
            </div>
          </div>
          <div className="mt-3 space-y-2">
            <CalcRow label="Komitmen 12 Bulan" value={annual} tone="brand" />
            {edu > 0 && <CalcRow label="Sasaran Pendidikan" value={edu} tone="warning" />}
            <CalcRow label="Jumlah Keperluan" value={need} tone="error" />
            <CalcRow label="Aset Semasa" value={ta} tone="success" prefix="−" />
          </div>
        </div>
      )}

      <StepNav onBack={onBack} onNext={onNext} nextLabel="Lihat Strategi" />
    </div>
  );
}

function Step5Strategy({ S, setS, onBack, onNext }: { S: DameState; setS: (s: DameState) => void; onBack: () => void; onNext: () => void }) {
  const assets = S.assets.length ? S.assets : S.protection.asset ? [{ type: "Simpanan", value: S.protection.asset }] : [];

  function setTap(type: string, value: number, maxVal: number) {
    const v = Math.min(Math.max(0, value), maxVal);
    const taps = S.strategy.taps.filter((t) => t.type !== type);
    if (v > 0) taps.push({ type, tap: v });
    const allocate = taps.reduce((s, t) => s + t.tap, 0);
    setS({ ...S, strategy: { taps, allocate, takaful: allocate > 0 ? 500000 : 0 } });
  }

  const total = S.strategy.taps.reduce((s, t) => s + t.tap, 0);

  return (
    <div className="rounded-xl border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
      <div className="mb-1 flex items-center gap-2 text-lg font-black text-gray-800 dark:text-obsidian-on-surface">
        <Sparkles size={20} /> Strategi myPusaka
      </div>
      <p className="mb-4 text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
        Pilih aset yang ingin dialihkan ke akaun myPusaka untuk mendapatkan perlindungan RM 500,000.
      </p>
      <Consult text={'"Bagaimana jika wang simpanan anda boleh bekerja dengan lebih keras — memberikan perlindungan RM 500,000 kepada keluarga tanpa nilai aset berkurangan?"'} />

      {assets.length === 0 ? (
        <p className="mt-4 text-theme-sm text-gray-400 dark:text-obsidian-outline">Tiada aset dimasukkan. Kembali ke Langkah 3 untuk tambah aset.</p>
      ) : (
        <div className="mt-4 space-y-2">
          {assets.map((a) => {
            const tap = S.strategy.taps.find((t) => t.type === a.type)?.tap ?? 0;
            return (
              <div key={a.type} className="flex items-center justify-between gap-3 border-b border-gray-100 py-2 dark:border-obsidian-outline-variant">
                <div className="flex-1">
                  <div className="font-bold text-theme-sm text-gray-800 dark:text-obsidian-on-surface">{a.type}</div>
                  <div className="text-theme-xs text-gray-400 dark:text-obsidian-outline">{formatRM(a.value)}</div>
                </div>
                <div className="flex items-center gap-1 rounded-xl border-2 border-gray-200 px-2 dark:border-obsidian-outline-variant">
                  <span className="text-theme-xs font-bold text-gray-400 dark:text-obsidian-outline">RM</span>
                  <input
                    type="number"
                    placeholder="0"
                    value={tap || ""}
                    onChange={(e) => setTap(a.type, parseFloat(e.target.value) || 0, a.value)}
                    className="w-24 bg-transparent py-2 text-theme-sm font-bold text-gray-800 outline-none dark:text-obsidian-on-surface"
                  />
                </div>
              </div>
            );
          })}
        </div>
      )}

      {total > 0 && (
        <div className="mt-5 rounded-2xl border-2 border-success-200 bg-success-50 p-5 dark:border-success-500/20 dark:bg-success-500/10">
          <div className="mb-3 flex items-center gap-1.5 text-theme-xs font-bold uppercase tracking-wide text-success-600 dark:text-success-500">
            <Landmark size={14} /> Akaun myPusaka
          </div>
          {S.strategy.taps.map((t) => (
            <div key={t.type} className="flex justify-between border-b border-success-500/15 py-1 text-theme-sm">
              <span className="font-bold text-gray-800 dark:text-obsidian-on-surface">{t.type}</span>
              <span className="font-bold text-success-600 dark:text-success-500">{formatRM(t.tap)}</span>
            </div>
          ))}
          <div className="mt-2 flex justify-between border-t-2 border-success-500/20 pt-2 font-black">
            <span className="text-gray-800 dark:text-obsidian-on-surface">Jumlah Dialihkan</span>
            <span className="text-success-600 dark:text-success-500">{formatRM(total)}</span>
          </div>
          <div className="mt-4 rounded-2xl bg-success-500 p-5 text-center">
            <div className="text-theme-xs font-bold uppercase tracking-wide text-white/80">Perlindungan myPusaka</div>
            <div className="text-4xl font-black text-white">RM 500,000</div>
          </div>
          <p className="mt-4 text-center text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
            &quot;Nilai aset tidak berkurangan — ia hanya berpindah ke akaun myPusaka yang memberikan perlindungan RM 500,000 kepada keluarga
            anda.&quot;
          </p>
        </div>
      )}

      <StepNav onBack={onBack} onNext={onNext} nextLabel="Lihat Ringkasan" />
    </div>
  );
}

function Step6Summary({
  S,
  ta,
  annual,
  edu,
  need,
  gap,
  onEdit,
  onSave,
  onReset,
}: {
  S: DameState;
  ta: number;
  annual: number;
  edu: number;
  need: number;
  gap: number;
  onEdit: () => void;
  onSave: () => void;
  onReset: () => void;
}) {
  return (
    <div className="rounded-xl border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
      <div className="mb-1 flex items-center gap-2 text-lg font-black text-gray-800 dark:text-obsidian-on-surface">
        Ringkasan — {S.client.name || "Klien"}
      </div>
      <p className="mb-4 text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
        {new Date().toLocaleDateString("ms-MY", { day: "numeric", month: "long", year: "numeric" })}
      </p>

      <div className="grid grid-cols-2 gap-3">
        <SumCard label="Jurang Perlindungan" value={formatRM(gap)} tone="error" full note={gap === 0 ? "Aset mencukupi" : "Jumlah perlindungan tambahan yang diperlukan"} />
        <SumCard label="Jumlah Aset" value={formatRM(ta)} tone="success" />
        <SumCard label="Komitmen Bulanan" value={formatRM(S.protection.monthly)} />
        <SumCard label="Komitmen 12 Bulan" value={formatRM(annual)} />
        <SumCard label="Sasaran Pendidikan" value={formatRM(edu)} tone="warning" />
        <SumCard label="Jumlah Keperluan Kewangan" value={formatRM(need)} tone="brand" full />
        {S.strategy.takaful > 0 && <SumCard label="myPusaka — Perlindungan" value={formatRM(S.strategy.takaful)} tone="success" full />}
      </div>

      <p className="my-6 text-center text-theme-sm italic text-gray-500 dark:text-obsidian-on-surface-variant">
        &quot;Matlamat perancangan bukan sekadar mengumpul aset.&quot;
        <br />
        &quot;Ia adalah memastikan keluarga mempunyai perlindungan dan sumber kewangan apabila mereka paling memerlukannya.&quot;
      </p>

      <div className="space-y-2">
        <button className="flex w-full items-center justify-center gap-2 rounded-xl border-2 border-gray-200 py-3 font-bold text-gray-700 dark:border-obsidian-outline-variant dark:text-obsidian-on-surface-variant" onClick={onEdit}>
          <Pencil size={16} /> Ubah Analisis
        </button>
        <Button className="flex w-full items-center justify-center gap-2" onClick={onSave}>
          <Save size={16} /> Simpan Analisis
        </Button>
        <button className="flex w-full items-center justify-center gap-2 rounded-xl border-2 border-gray-200 py-3 font-bold text-gray-700 dark:border-obsidian-outline-variant dark:text-obsidian-on-surface-variant" onClick={() => window.print()}>
          <Printer size={16} /> Generate PDF Report
        </button>
        <button className="w-full rounded-xl bg-error-50 py-3 font-bold text-error-600 dark:bg-error-500/10 dark:text-error-500" onClick={onReset}>
          + Mulakan Client Baru
        </button>
      </div>
    </div>
  );
}

const SUM_CARD_TONE = {
  success: "text-success-600 dark:text-success-500",
  error: "text-error-600 dark:text-error-500",
  warning: "text-warning-600 dark:text-orange-400",
  brand: "text-brand-800 dark:text-brand-500",
};

function SumCard({
  label,
  value,
  tone,
  full,
  note,
}: {
  label: string;
  value: string;
  tone?: keyof typeof SUM_CARD_TONE;
  full?: boolean;
  note?: string;
}) {
  return (
    <div className={`rounded-2xl bg-gray-50 p-4 dark:bg-obsidian-surface-container-high ${full ? "col-span-2" : ""}`}>
      <div className="text-theme-xs font-bold uppercase tracking-wide text-gray-400 dark:text-obsidian-outline">{label}</div>
      <div className={`text-xl font-black ${tone ? SUM_CARD_TONE[tone] : "text-gray-800 dark:text-obsidian-on-surface"}`}>{value}</div>
      {note && <div className="mt-1 text-theme-xs text-gray-400 dark:text-obsidian-outline">{note}</div>}
    </div>
  );
}

function CalcRow({ label, value, tone, prefix }: { label: string; value: number; tone: keyof typeof SUM_CARD_TONE; prefix?: string }) {
  return (
    <div className="flex items-center justify-between rounded-xl bg-white px-4 py-2.5 text-theme-sm dark:bg-obsidian-surface-container-high">
      <span className="font-bold text-gray-500 dark:text-obsidian-on-surface-variant">{prefix ? `${prefix} ${label}` : label}</span>
      <span className={`font-black ${SUM_CARD_TONE[tone]}`}>{formatRM(value)}</span>
    </div>
  );
}

function Consult({ text, className = "" }: { text: string; className?: string }) {
  return (
    <div className={`rounded-r-2xl border-l-4 border-brand-500 bg-brand-50 px-4 py-3 text-theme-sm leading-relaxed text-gray-800 dark:bg-brand-500/10 dark:text-obsidian-on-surface ${className}`}>
      {text}
    </div>
  );
}

function StepNav({ onBack, onNext, nextLabel }: { onBack: () => void; onNext: () => void; nextLabel: string }) {
  return (
    <div className="mt-5 flex gap-3">
      <button className="flex items-center gap-1.5 rounded-xl border-2 border-gray-200 px-5 py-3 font-bold text-gray-600 dark:border-obsidian-outline-variant dark:text-obsidian-on-surface-variant" onClick={onBack}>
        <ArrowLeft size={16} /> Balik
      </button>
      <Button className="flex flex-1 items-center justify-center gap-2" onClick={onNext}>
        {nextLabel} <ArrowRight size={16} />
      </Button>
    </div>
  );
}
