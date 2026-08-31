"use client";

import React, { useState } from "react";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import Badge from "@/components/ui/badge/Badge";
import { Modal } from "@/components/ui/modal";
import {
  Building,
  ChevronDown,
  ChevronUp,
  FileText,
  Gavel,
  HelpCircle,
  Landmark,
  ShieldAlert,
  Sparkles,
  TrendingDown,
  X,
} from "lucide-react";
import CalculatorGrid from "../CalculatorGrid";
import FormulaInfo from "../FormulaInfo";
import { ResultCard, ResultRow } from "../ResultCard";
import { formatRM } from "../rm";

// Skala ARB mengikut Akta Pemegang Amanah Raya:
// RM 25k pertama = 5%, RM 225k seterusnya = 4%, RM 250k seterusnya = 3%, baki = 2%
function calculateARBScale(value: number): number {
  let fee = 0;
  let rem = value;

  if (rem > 0) {
    const chunk = Math.min(rem, 25000);
    fee += chunk * 0.05;
    rem -= chunk;
  }
  if (rem > 0) {
    const chunk = Math.min(rem, 225000);
    fee += chunk * 0.04;
    rem -= chunk;
  }
  if (rem > 0) {
    const chunk = Math.min(rem, 250000);
    fee += chunk * 0.03;
    rem -= chunk;
  }
  if (rem > 0) {
    fee += rem * 0.02;
  }

  return fee;
}

export default function EstateCostCalculator() {
  const [estateValue, setEstateValue] = useState("1500000");
  const [hasImmovable, setHasImmovable] = useState(true);
  const [hasDispute, setHasDispute] = useState(false);
  const [showPhaseDetails, setShowPhaseDetails] = useState(true);
  const [showPhaseInfoModal, setShowPhaseInfoModal] = useState(false);

  const val = parseFloat(estateValue) || 0;

  // --- 1. KIRAAN JKPTG (Pejabat Pembahagian Pusaka Kecil) ---
  const jkptgNormal = val > 0 ? Math.max(300, val * 0.003 + 100) : 0;
  const jkptgWorst = val > 0 ? Math.max(5000, jkptgNormal + 8000) : 0;

  let jkptgStatus: { label: string; tone: "success" | "error" | "warning" } = {
    label: "Layak (≤ RM 5J & Ada Hartanah)",
    tone: "success",
  };
  if (!hasImmovable) {
    jkptgStatus = { label: "Tidak Layak (Tiada Hartanah)", tone: "error" };
  } else if (val > 5000000) {
    jkptgStatus = { label: "Tidak Layak (> RM 5 Juta)", tone: "error" };
  } else if (hasDispute) {
    jkptgStatus = { label: "Beresiko (Ada Pertikaian)", tone: "warning" };
  }

  // --- 2. KIRAAN AMANAH RAYA BERHAD (ARB) ---
  const arbScale = calculateARBScale(val);
  const arbNormal = val > 0 ? arbScale + 100 : 0;
  const arbWorst = val > 0 ? Math.max(val > 100000 ? 10000 : 0, arbScale + 12000) : 0;

  let arbStatus: { label: string; tone: "success" | "warning" | "error" } = {
    label: "Terhad / Wasiat ARB Sahaja",
    tone: "warning",
  };
  if (val <= 600000 && !hasImmovable) {
    arbStatus = { label: "Layak Penuh (Harta Alih ≤ RM 600k)", tone: "success" };
  } else if (val <= 600000) {
    arbStatus = { label: "Pilihan (Harta Alih Sahaja)", tone: "warning" };
  }

  // --- 3. KIRAAN MAHKAMAH TINGGI SIVIL ---
  const hcNormal = val > 0 ? Math.max(3000, val * 0.015) : 0;
  const valuationFee = val * 0.0035;
  const hcWorst = val > 0 ? Math.max(30000, hcNormal + valuationFee + 35000) : 0;

  let hcStatus: { label: string; tone: "success" | "warning" } = {
    label: "Pilihan / Peguam Sivil",
    tone: "warning",
  };
  if (val > 5000000 || hasDispute) {
    hcStatus = { label: "Saluran Wajib (> RM 5J / Pertikaian)", tone: "success" };
  }

  // Saluran yang disyorkan
  const recommendedChannel =
    val > 5000000 || hasDispute
      ? "Mahkamah Tinggi Sivil"
      : hasImmovable && val <= 5000000
        ? "JKPTG (Pusaka Kecil)"
        : "Amanah Raya Berhad (ARB)";

  const recommendedWorstCost =
    recommendedChannel === "Mahkamah Tinggi Sivil"
      ? hcWorst
      : recommendedChannel === "JKPTG (Pusaka Kecil)"
        ? jkptgWorst
        : arbWorst;

  return (
    <CalculatorGrid>
      {/* Input Form Column */}
      <div className="w-full min-w-0 rounded-xl border border-gray-200 bg-white p-4 sm:p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
        <div className="mb-1 flex items-center justify-between gap-2">
          <h4 className="text-base sm:text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">
            Kalkulator Kos Pengurusan Pusaka
          </h4>
          <FormulaInfo title="Panduan Kos & Saluran Pentadbiran Pusaka">
            <p>
              <strong>1. JKPTG (Pusaka Kecil):</strong> Mengendalikan harta pusaka yang mempunyai sekurang-kurangnya{" "}
              <strong>satu harta tak alih (hartanah/tanah)</strong> dengan jumlah nilai kasar tidak melebihi{" "}
              <strong>RM 5,000,000</strong>.
            </p>
            <p>
              <strong>2. Amanah Raya Berhad (ARB):</strong> Menguruskan <strong>harta alih sahaja</strong> (akaun bank, tunai, kenderaan) tidak melebihi{" "}
              <strong>RM 600,000</strong> secara terus melalui Surat Akuan Pentadbiran ARB.
            </p>
            <p>
              <strong>3. Mahkamah Tinggi Sivil:</strong> Saluran wajib bagi harta pusaka bernilai melebihi{" "}
              <strong>RM 5,000,000</strong>, kes berwasiat kompleks, atau jika wujud pertikaian tegar antara waris yang memerlukan peguam sivil.
            </p>
            <p className="text-theme-xs text-gray-400 dark:text-obsidian-outline">
              *Anggaran kos senario terburuk merangkumi kos luar jangka seperti cukai tertunggak, ukur tanah, bon penjamin, fi penilai, dan kos guaman pertikaian.
            </p>
          </FormulaInfo>
        </div>
        <p className="mb-4 text-theme-xs sm:text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
          Kira anggaran kos pentadbiran, fi guaman, dan risiko senario terburuk mengikut saluran rasmi di Malaysia.
        </p>

        <div className="space-y-4">
          {/* Input Nilai Harta */}
          <div>
            <div className="mb-1 flex flex-wrap items-center justify-between gap-1">
              <Label htmlFor="estate-value" className="!mb-0">
                Anggaran Jumlah Nilai Harta Pusaka (RM)
              </Label>
              <span className="rounded bg-gray-100 px-1.5 py-0.5 text-[11px] font-medium text-gray-600 dark:bg-obsidian-surface-container-high dark:text-obsidian-on-surface-variant">
                Hartanah + Tunai + Saham
              </span>
            </div>
            <Input
              id="estate-value"
              type="number"
              placeholder="cth: 1500000"
              value={estateValue}
              onChange={(e) => setEstateValue(e.target.value)}
            />
            <div className="mt-1 flex flex-wrap gap-1.5">
              {[300000, 750000, 1500000, 3000000, 6000000].map((preset) => (
                <button
                  key={preset}
                  type="button"
                  onClick={() => setEstateValue(String(preset))}
                  className="rounded-md bg-gray-100 px-2 py-0.5 text-[11px] font-medium text-gray-600 hover:bg-gray-200 dark:bg-obsidian-surface-container-high dark:text-obsidian-on-surface-variant dark:hover:bg-white/10"
                >
                  {formatRM(preset)}
                </button>
              ))}
            </div>
          </div>

          {/* Toggles Komposisi & Situasi */}
          <div className="rounded-xl border border-gray-100 bg-gray-50/70 p-3.5 space-y-3 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container-high/50">
            <div className="text-theme-xs font-bold uppercase tracking-wider text-gray-500 dark:text-obsidian-on-surface-variant">
              Komposisi Harta & Situasi Waris
            </div>

            {/* Toggle Hartanah */}
            <label className="flex items-center justify-between gap-3 cursor-pointer">
              <span className="text-theme-xs sm:text-theme-sm text-gray-700 dark:text-obsidian-on-surface">
                Ada Harta Tak Alih (Rumah / Tanah / Bangunan)
              </span>
              <input
                type="checkbox"
                checked={hasImmovable}
                onChange={(e) => setHasImmovable(e.target.checked)}
                className="h-4 w-4 rounded border-gray-300 text-brand-600 focus:ring-brand-500 dark:border-gray-600 dark:bg-obsidian-surface-container"
              />
            </label>

            {/* Toggle Pertikaian */}
            <label className="flex items-center justify-between gap-3 cursor-pointer">
              <span className="text-theme-xs sm:text-theme-sm text-gray-700 dark:text-obsidian-on-surface">
                Ada Pertikaian Waris / Isu Nasab / Saman
              </span>
              <input
                type="checkbox"
                checked={hasDispute}
                onChange={(e) => setHasDispute(e.target.checked)}
                className="h-4 w-4 rounded border-gray-300 text-brand-600 focus:ring-brand-500 dark:border-gray-600 dark:bg-obsidian-surface-container"
              />
            </label>
          </div>

          {/* Saluran Disyorkan Notice */}
          <div className="rounded-xl border border-brand-200 bg-brand-50/50 p-3.5 dark:border-brand-500/20 dark:bg-brand-500/10">
            <div className="flex items-center gap-1.5 font-bold text-brand-900 dark:text-brand-400 text-theme-xs sm:text-theme-sm">
              <Sparkles size={15} className="shrink-0 text-brand-600 dark:text-brand-400" />
              <span>Saluran Pentadbiran Utama: <strong>{recommendedChannel}</strong></span>
            </div>
            <p className="mt-1 text-[11px] sm:text-theme-xs text-brand-800 dark:text-brand-300/90 leading-relaxed">
              Berdasarkan nilai harta {formatRM(val)} {hasImmovable ? "berserta pemilikan hartanah" : "tanpa hartanah"} {hasDispute ? "dan status pertikaian waris" : ""}, saluran ini adalah laluan pentadbiran yang paling sesuai.
            </p>
          </div>

          {/* Bahagian Pecahan 6 Fasa Kos Tunai */}
          <div className="space-y-2">
            <div className="flex items-center justify-between gap-2">
              <button
                type="button"
                onClick={() => setShowPhaseDetails(!showPhaseDetails)}
                className="flex flex-1 items-center justify-between rounded-lg border border-gray-200 bg-white p-3 text-left text-theme-xs font-semibold text-gray-700 hover:bg-gray-50 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-on-surface"
              >
                <span className="flex items-center gap-1.5">
                  <FileText size={15} className="text-brand-600 dark:text-brand-400" />
                  <span>Pecahan 6 Fasa Kos Tunai Pusaka</span>
                </span>
                {showPhaseDetails ? <ChevronUp size={16} /> : <ChevronDown size={16} />}
              </button>

              <button
                type="button"
                onClick={() => setShowPhaseInfoModal(true)}
                className="inline-flex items-center gap-1 rounded-lg border border-brand-200 bg-brand-50 px-2.5 py-3 text-theme-xs font-bold text-brand-800 hover:bg-brand-100 dark:border-brand-500/30 dark:bg-brand-500/15 dark:text-brand-300"
                title="Kenapa 6 Fasa ini ditunjukkan?"
              >
                <HelpCircle size={14} className="text-brand-600 dark:text-brand-400" />
                <span className="hidden sm:inline">Panduan Ejen</span>
                <span className="sm:hidden">Info</span>
              </button>
            </div>

            {/* Accordion 6 Fasa Kos Pusaka */}
            {showPhaseDetails && (
              <div className="rounded-xl border border-gray-200 bg-gray-50/70 p-3.5 space-y-3 text-[11px] sm:text-theme-xs dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container-high/30">
                {/* Notice Box */}
                <div className="rounded-lg bg-brand-50 p-2.5 text-brand-900 dark:bg-brand-500/10 dark:text-brand-300">
                  💡 <strong>Fakta Penting Ejen:</strong> Semua akaun bank si mati dibekukan serta-merta. Kos 6 fasa di bawah adalah <strong>kos tunai (*cash-out*)</strong> yang wajib didahulukan menggunakan duit poket waris sendiri.
                </div>

                <div className="space-y-2.5 text-gray-600 dark:text-obsidian-on-surface-variant">
                  <div className="border-l-2 border-brand-500 pl-2.5">
                    <div className="font-bold text-gray-800 dark:text-obsidian-on-surface">
                      Fasa 1 — Jenazah & Hospital: <span className="text-brand-600 dark:text-brand-400">RM 3,000 – RM 15,000+</span>
                    </div>
                    <div className="mt-0.5 text-gray-500 dark:text-obsidian-on-surface-variant">
                      Meliputi kos bil hospital/ICU terakhir, pengurusan jenazah, kos pengebumian, tanah kubur, dan pengangkutan.
                    </div>
                  </div>

                  <div className="border-l-2 border-brand-500 pl-2.5">
                    <div className="font-bold text-gray-800 dark:text-obsidian-on-surface">
                      Fasa 2 — Pengesahan Waris & Mahkamah Syariah: <span className="text-brand-600 dark:text-brand-400">RM 100 – RM 10,000</span>
                    </div>
                    <div className="mt-0.5 text-gray-500 dark:text-obsidian-on-surface-variant">
                      Fi Sijil Faraid rasmi (RM100–RM300) dan kos Peguam Syarie (RM3k–RM10k) sekiranya terdapat pertikaian nasab, status perkahwinan, atau anak angkat.
                    </div>
                  </div>

                  <div className="border-l-2 border-brand-500 pl-2.5">
                    <div className="font-bold text-gray-800 dark:text-obsidian-on-surface">
                      Fasa 3 — Mahkamah Tinggi Sivil (LA & Penjamin): <span className="text-brand-600 dark:text-brand-400">RM 13,000 – RM 76,000+</span>
                    </div>
                    <div className="mt-0.5 text-gray-500 dark:text-obsidian-on-surface-variant">
                      Fi Peguam Surat Kuasa Pentadbir / LA (RM10k–RM50k), kos bon pengecualian 2 orang penjamin (RM3k–RM8k), dan fi penilai hartanah bertauliah (0.25%–0.5%).
                    </div>
                  </div>

                  <div className="border-l-2 border-brand-500 pl-2.5">
                    <div className="font-bold text-gray-800 dark:text-obsidian-on-surface">
                      Fasa 4 — Pelunasan Cukai LHDN & Hutang Bank: <span className="text-warning-600 dark:text-orange-400">Wajib Dilunaskan</span>
                    </div>
                    <div className="mt-0.5 text-gray-500 dark:text-obsidian-on-surface-variant">
                      Taksiran tunggakan cukai pendapatan si mati dan baki pinjaman rumah/peribadi tanpa perlindungan MRTT/MLTT wajib diselesaikan sebelum pelepasan surat kuasa dikeluarkan.
                    </div>
                  </div>

                  <div className="border-l-2 border-brand-500 pl-2.5">
                    <div className="font-bold text-gray-800 dark:text-obsidian-on-surface">
                      Fasa 5 — Pindah Milik Aset Kepada Waris: <span className="text-brand-600 dark:text-brand-400">RM 5,000 – RM 17,000</span>
                    </div>
                    <div className="mt-0.5 text-gray-500 dark:text-obsidian-on-surface-variant">
                      Duti setem pindah milik kasih sayang di Pejabat Tanah (RM3k–RM10k/unit), fi CoSec & SSM saham Sdn Bhd (RM1.5k–RM5k), pemindahan akaun CDS saham (RM200–RM1k), dan tukar nama JPJ kenderaan.
                    </div>
                  </div>

                  <div className="border-l-2 border-brand-500 pl-2.5">
                    <div className="font-bold text-gray-800 dark:text-obsidian-on-surface">
                      Fasa 6 — Luar Jangka & Risiko Litigasi: <span className="text-error-600 dark:text-error-400">RM 35,000 – RM 120,000+</span>
                    </div>
                    <div className="mt-0.5 text-gray-500 dark:text-obsidian-on-surface-variant">
                      Kos penyelenggaraan & cukai pintu harta terbiar bertahun-tahun (RM5k–RM20k) dan kos peguam litigasi jika waris saling menyaman atas dakwaan salah guna kuasa pentadbir (RM30k–RM100k+).
                    </div>
                  </div>
                </div>
              </div>
            )}
          </div>
        </div>
      </div>

      {/* Modal Penerangan Objektif 6 Fasa Untuk Ejen */}
      <Modal
        isOpen={showPhaseInfoModal}
        onClose={() => setShowPhaseInfoModal(false)}
        size="md"
        showCloseButton={false}
      >
        <div className="p-6">
          <div className="mb-4 flex items-center justify-between">
            <div className="flex items-center gap-2">
              <div className="flex h-9 w-9 items-center justify-center rounded-lg bg-brand-50 text-brand-600 dark:bg-brand-500/15 dark:text-brand-400">
                <FileText size={20} />
              </div>
              <h4 className="text-lg font-bold text-gray-800 dark:text-obsidian-on-surface">
                Panduan Ejen: Kenapa Tunjuk 6 Fasa?
              </h4>
            </div>
            <button
              onClick={() => setShowPhaseInfoModal(false)}
              className="rounded-full p-1 text-gray-400 hover:bg-gray-100 dark:text-obsidian-on-surface-variant dark:hover:bg-obsidian-surface-container-high"
            >
              <X size={18} />
            </button>
          </div>

          <div className="space-y-3.5 text-theme-sm text-gray-600 dark:text-obsidian-on-surface-variant leading-relaxed">
            <div className="rounded-xl border border-warning-200 bg-warning-50/70 p-3.5 text-warning-900 dark:border-warning-500/20 dark:bg-warning-500/10 dark:text-warning-300">
              <strong className="block text-theme-sm font-bold">1. Menghapuskan Salah Faham Pelanggan</strong>
              <p className="mt-1 text-theme-xs">
                Ramai pelanggan sangka waris boleh terus gunakan duit dalam akaun bank si mati untuk urus pusaka. Realitinya, <strong>semua akaun dibekukan serta-merta</strong>. Waris wajib bayar fasa 1 hingga 6 menggunakan duit poket mereka sendiri dahulu.
              </p>
            </div>

            <div className="rounded-xl border border-brand-200 bg-brand-50/70 p-3.5 text-brand-900 dark:border-brand-500/20 dark:bg-brand-500/10 dark:text-brand-300">
              <strong className="block text-theme-sm font-bold">2. Justifikasi Kenapa Kos Boleh Mencecah Puluhan Ribu Ringgit</strong>
              <p className="mt-1 text-theme-xs">
                Bila kalkulator memaparkan kos terburuk puluhan ribu, 6 fasa ini memberi bukti telus di mana wang tunai dihabiskan — fi peguam sivil, bon 2 penjamin bernilai sama dengan harta, duti pejabat tanah, dan carian rasmi.
              </p>
            </div>

            <div className="rounded-xl border border-success-200 bg-success-50/70 p-3.5 text-success-900 dark:border-success-500/20 dark:bg-success-500/10 dark:text-success-300">
              <strong className="block text-theme-sm font-bold">3. Closing Hook: Peranan Hibah Takaful Sebagai Pelincir</strong>
              <p className="mt-1 text-theme-xs">
                Di bawah Akta IFSA 2013, <strong>pampasan Hibah Takaful tidak dibekukan & tidak masuk pusaka</strong>. Duit pampasan yang cair dalam 7–14 hari terus ke akaun penama inilah yang dijadikan <strong>Dana Tunai Segera</strong> untuk melunaskan kos 6 fasa ini tanpa waris perlu berhutang.
              </p>
            </div>
          </div>
        </div>
      </Modal>

      {/* Result Column */}
      <div className="w-full min-w-0 space-y-4">
        {/* Pitching Hero Card */}
        <ResultCard tone="default" className="!p-4 sm:!p-5">
          <div className="mb-3 flex items-center justify-between gap-2">
            <span className="text-theme-xs sm:text-theme-sm font-semibold text-gray-800 dark:text-obsidian-on-surface">
              Analisis Kos Tunai Pusaka (Cash-Out Buffer)
            </span>
            <Badge color="warning">Worst-Case Scenario</Badge>
          </div>

          {/* Big Hero Number */}
          <div className="mb-4 rounded-xl sm:rounded-2xl bg-brand-50 p-4 sm:p-5 text-center dark:bg-brand-500/10">
            <div className="text-[11px] sm:text-theme-xs font-medium uppercase tracking-wider text-gray-500 dark:text-obsidian-on-surface-variant">
              Rizab Tunai Diperlukan Waris (Senario Terburuk)
            </div>
            <div className="mt-1 text-2xl sm:text-3xl lg:text-4xl font-black text-brand-800 dark:text-brand-500">
              {formatRM(recommendedWorstCost)}
            </div>
            <div className="mt-2 inline-flex flex-wrap items-center justify-center gap-1 rounded-full bg-white/80 px-2.5 py-1 text-theme-xs sm:text-theme-sm font-semibold text-brand-700 shadow-sm dark:bg-obsidian-surface-container dark:text-brand-400">
              <ShieldAlert size={13} className="shrink-0" />
              <span>Saluran Disyorkan: <strong>{recommendedChannel}</strong></span>
            </div>
          </div>

          {/* Pitching Insight Box */}
          <div className="mb-4 rounded-xl border border-warning-200 bg-warning-50/50 p-3.5 sm:p-4 dark:border-warning-500/20 dark:bg-warning-500/10">
            <div className="flex items-center gap-1.5 font-bold text-warning-900 dark:text-warning-300 text-theme-xs sm:text-theme-sm">
              <TrendingDown size={15} className="shrink-0 text-warning-700 dark:text-warning-400" />
              <span>Kenapa Hibah Takaful Tunai Segera Diperlukan?</span>
            </div>
            <p className="mt-2 text-[11px] sm:text-theme-xs leading-relaxed text-warning-800 dark:text-warning-300/90">
              💡 <strong>Harta Bernilai {formatRM(val)} Akan Dibekukan:</strong> Sebelum akaun bank dan hartanah si mati boleh dicairkan, waris memerlukan anggaran tunai <strong>{formatRM(recommendedWorstCost)}</strong> bagi membayar peguam, duti pejabat tanah, bon penjamin, dan kos pentadbiran. Tanpa dana Hibah Takaful segera, urusan pusaka berisiko tergantung bertahun-tahun.
            </p>
          </div>

          <div className="divide-y divide-gray-100 text-theme-xs sm:text-theme-sm dark:divide-obsidian-outline-variant">
            <ResultRow label="Jumlah Nilai Harta Pusaka" value={formatRM(val)} bold />
            <ResultRow label="Saluran Pentadbiran Utama" value={recommendedChannel} bold tone="brand" />
            <ResultRow
              label="Anggaran Kos Pentadbiran Biasa"
              value={
                recommendedChannel === "JKPTG (Pusaka Kecil)"
                  ? formatRM(jkptgNormal)
                  : recommendedChannel === "Mahkamah Tinggi Sivil"
                    ? formatRM(hcNormal)
                    : formatRM(arbNormal)
              }
            />
            <ResultRow
              label="Anggaran Kos Senario Terburuk"
              value={formatRM(recommendedWorstCost)}
              bold
              tone="error"
            />
          </div>
        </ResultCard>

        {/* 3 Channels Comparison Grid */}
        <div className="space-y-3">
          <div className="text-theme-xs font-bold uppercase tracking-wider text-gray-500 dark:text-obsidian-on-surface-variant">
            Perbandingan 3 Saluran Pentadbiran Pusaka di Malaysia
          </div>

          {/* 1. JKPTG Card */}
          <div className="w-full min-w-0 rounded-xl border border-gray-200 bg-white p-3.5 sm:p-4 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
            <div className="flex flex-wrap items-center justify-between gap-2 mb-2">
              <div className="flex items-center gap-1.5 font-bold text-gray-800 dark:text-obsidian-on-surface text-theme-xs sm:text-theme-sm">
                <Landmark size={15} className="text-brand-600 dark:text-brand-400" />
                <span>1. JKPTG (Pusaka Kecil)</span>
              </div>
              <Badge color={jkptgStatus.tone === "success" ? "success" : jkptgStatus.tone === "warning" ? "warning" : "error"}>
                {jkptgStatus.label}
              </Badge>
            </div>
            <div className="grid grid-cols-2 gap-2 text-center text-[11px] sm:text-theme-xs mb-2.5">
              <div className="rounded-lg bg-gray-50 p-2 dark:bg-obsidian-surface-container-high">
                <div className="text-gray-500 dark:text-obsidian-on-surface-variant">Kos Biasa</div>
                <div className="mt-0.5 font-bold text-gray-800 dark:text-obsidian-on-surface">{formatRM(jkptgNormal)}</div>
              </div>
              <div className="rounded-lg bg-error-50 p-2 dark:bg-error-500/10">
                <div className="text-error-700 dark:text-error-400">Kos Terburuk</div>
                <div className="mt-0.5 font-black text-error-700 dark:text-error-400">{formatRM(jkptgWorst)}</div>
              </div>
            </div>
            <div className="text-[11px] text-gray-500 dark:text-obsidian-on-surface-variant">
              <strong>Risiko Luar Jangka:</strong> Cukai tanah/pintu tunggakan (RM1k–5k), ukur halus pecah sempadan (RM3k–10k), mati berlapis.
            </div>
          </div>

          {/* 2. ARB Card */}
          <div className="w-full min-w-0 rounded-xl border border-gray-200 bg-white p-3.5 sm:p-4 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
            <div className="flex flex-wrap items-center justify-between gap-2 mb-2">
              <div className="flex items-center gap-1.5 font-bold text-gray-800 dark:text-obsidian-on-surface text-theme-xs sm:text-theme-sm">
                <Building size={15} className="text-brand-600 dark:text-brand-400" />
                <span>2. Amanah Raya Berhad (ARB)</span>
              </div>
              <Badge color={arbStatus.tone === "success" ? "success" : "warning"}>
                {arbStatus.label}
              </Badge>
            </div>
            <div className="grid grid-cols-2 gap-2 text-center text-[11px] sm:text-theme-xs mb-2.5">
              <div className="rounded-lg bg-gray-50 p-2 dark:bg-obsidian-surface-container-high">
                <div className="text-gray-500 dark:text-obsidian-on-surface-variant">Kos Biasa (Skala ARB)</div>
                <div className="mt-0.5 font-bold text-gray-800 dark:text-obsidian-on-surface">{formatRM(arbNormal)}</div>
              </div>
              <div className="rounded-lg bg-error-50 p-2 dark:bg-error-500/10">
                <div className="text-error-700 dark:text-error-400">Kos Terburuk</div>
                <div className="mt-0.5 font-black text-error-700 dark:text-error-400">{formatRM(arbWorst)}</div>
              </div>
            </div>
            <div className="text-[11px] text-gray-500 dark:text-obsidian-on-surface-variant">
              <strong>Risiko Luar Jangka:</strong> Caj skala nilai kasar (2%–5%), fi carian bank & institusi (RM500–2k), rujukan mahkamah jika bantahan (RM3k–10k).
            </div>
          </div>

          {/* 3. Mahkamah Tinggi Sivil Card */}
          <div className="w-full min-w-0 rounded-xl border border-gray-200 bg-white p-3.5 sm:p-4 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
            <div className="flex flex-wrap items-center justify-between gap-2 mb-2">
              <div className="flex items-center gap-1.5 font-bold text-gray-800 dark:text-obsidian-on-surface text-theme-xs sm:text-theme-sm">
                <Gavel size={15} className="text-brand-600 dark:text-brand-400" />
                <span>3. Mahkamah Tinggi Sivil</span>
              </div>
              <Badge color={hcStatus.tone === "success" ? "success" : "warning"}>
                {hcStatus.label}
              </Badge>
            </div>
            <div className="grid grid-cols-2 gap-2 text-center text-[11px] sm:text-theme-xs mb-2.5">
              <div className="rounded-lg bg-gray-50 p-2 dark:bg-obsidian-surface-container-high">
                <div className="text-gray-500 dark:text-obsidian-on-surface-variant">Kos Biasa (Peguam Sivil)</div>
                <div className="mt-0.5 font-bold text-gray-800 dark:text-obsidian-on-surface">{formatRM(hcNormal)}</div>
              </div>
              <div className="rounded-lg bg-error-50 p-2 dark:bg-error-500/10">
                <div className="text-error-700 dark:text-error-400">Kos Terburuk</div>
                <div className="mt-0.5 font-black text-error-700 dark:text-error-400">{formatRM(hcWorst)}</div>
              </div>
            </div>
            <div className="text-[11px] text-gray-500 dark:text-obsidian-on-surface-variant">
              <strong>Risiko Luar Jangka:</strong> Fi Peguam LA (RM10k–50k+), pengecualian 2 orang penjamin (RM3k–8k), fi penilai bertauliah (0.35%), kos saman/litigasi (RM30k–100k+).
            </div>
          </div>
        </div>
      </div>
    </CalculatorGrid>
  );
}
