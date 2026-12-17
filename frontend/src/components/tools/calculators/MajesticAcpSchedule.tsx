"use client";

import { useEffect, useRef, useState } from "react";
import Label from "@/components/form/Label";
import Button from "@/components/ui/button/Button";
import { estimateMajesticAcp, majesticBaseInputLimit, MAJESTIC_BROCHURE, MAJESTIC_TERMS, type MajesticBaseFrequency } from "@/lib/tools/majesticAcp";
import { ResultCard } from "../ResultCard";
import { ToolCard } from "../ToolCard";
import { formatRM2 } from "../rm";

const fieldClass = "w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-on-surface";
const hintClass = "text-sm text-gray-600 dark:text-obsidian-on-surface-variant";
const errorClass = "mt-1 text-sm font-medium text-error-700 dark:text-error-400";

export default function MajesticAcpSchedule() {
  const [summaryOnly, setSummaryOnly] = useState(false);
  const [plan, setPlan] = useState("");
  const [base, setBase] = useState("");
  const [frequency, setFrequency] = useState<MajesticBaseFrequency>("annual");
  const [estimate, setEstimate] = useState<ReturnType<typeof estimateMajesticAcp> | null>(null);
  const result = estimate?.result;
  const title = useRef<HTMLHeadingElement>(null);
  useEffect(() => { if (result) title.current?.focus(); }, [result]);

  return (
    <section aria-label="Jadual Bayaran Tunai Tahunan FWD Majestic" className="min-w-0 space-y-4">
      {result && (
        <ResultCard>
          <div className="flex flex-wrap items-start justify-between gap-3">
            <div>
              <p className={hintClass}>FWD Majestic · {result.plan} · Pratonton dalaman</p>
              <h3 ref={title} tabIndex={-1} className="mt-1 text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">Anggaran Bayaran Tunai Tahunan (ACP)</h3>
              <p className={hintClass + " mt-1"}>Sumbangan asas tahunan yang digunakan: <strong data-testid="majestic-acp-annual-base">{formatRM2(result.annualBase)}</strong></p>
              {result.frequency === "monthly" && <p className={hintClass}>Input: {formatRM2(result.enteredBase)} sebulan × 12.</p>}
              <p className={hintClass + " mt-1"}>Tempoh caruman: {result.payYears} tahun. Tempoh sijil: {result.years} tahun.</p>
            </div>
            <Button variant="outline" size="sm" type="button" onClick={() => setSummaryOnly(!summaryOnly)}>
              {summaryOnly ? "Kembali ke input" : "Paparan ringkas"}
            </Button>
          </div>

          <aside aria-label="Syarat Bayaran Tunai Tahunan" className="mt-4 rounded-lg border border-brand-200 bg-brand-50 p-3 text-sm text-gray-800 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container-high dark:text-obsidian-on-surface">
            <p><strong>ACP tidak dijamin.</strong> Bayaran sebenar tertakluk kepada nilai akaun yang mencukupi dalam Dana Peserta (PF) dan semua caruman dibayar penuh dalam tempoh ihsan.</p>
            <p className="mt-1">Ini anggaran mengikut jadual, bukan ilustrasi rasmi FWD. Rujuk ilustrasi rasmi dan sijil FWD untuk butiran manfaat.</p>
          </aside>

          <h4 className="mt-4 font-semibold text-gray-800 dark:text-obsidian-on-surface">Jadual sepanjang {result.years} tahun</h4>
          <p className={hintClass + " mt-1"}>Tiada ACP pada tahun pertama. Mengikut jadual, ACP bermula pada awal tahun kedua hingga tahun {result.years} sijil, termasuk selepas tamat tempoh caruman, tertakluk kepada syarat di atas.</p>
          <div className="mt-3 overflow-hidden rounded-lg border border-gray-200 dark:border-obsidian-outline-variant">
            <table className="w-full text-sm text-gray-800 dark:text-obsidian-on-surface">
              <caption className="sr-only">Anggaran Bayaran Tunai Tahunan mengikut tahun sijil untuk {result.plan}</caption>
              <thead className="bg-gray-50 dark:bg-obsidian-surface-container-high">
                <tr>
                  <th scope="col" className="px-2 py-2 text-left sm:px-3">Tahun sijil</th>
                  <th scope="col" className="px-2 py-2 text-right sm:px-3">% asas</th>
                  <th scope="col" className="px-2 py-2 text-right sm:px-3">Anggaran setahun</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-gray-100 dark:divide-obsidian-outline-variant">
                {result.bands.map(band => (
                  <tr key={band.from}>
                    <th scope="row" className="px-2 py-2 text-left font-medium tabular-nums sm:px-3">{band.from === band.to ? band.from : `${band.from}–${band.to}`}</th>
                    <td className="px-2 py-2 text-right tabular-nums sm:px-3">{band.percent}%</td>
                    <td className="px-2 py-2 text-right font-medium tabular-nums sm:px-3">{band.percent === 0 ? "Tiada ACP" : formatRM2(band.annualRounded)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <div className="mt-4 flex flex-wrap items-baseline justify-between gap-2 rounded-lg bg-gray-50 p-3 dark:bg-obsidian-surface-container-high">
            <div>
              <p className="text-sm font-semibold text-gray-800 dark:text-obsidian-on-surface">Anggaran jumlah ACP</p>
              <p className={hintClass}>Jumlah sepanjang tempoh sijil jika semua ACP dibayar mengikut jadual. Bukannya bayaran sekali gus.</p>
            </div>
            <p data-testid="majestic-acp-total" className="font-bold text-brand-800 tabular-nums dark:text-brand-400">{formatRM2(result.totalRounded)}</p>
          </div>
          <p className={hintClass + " mt-3"}>Jumlah dikira sebelum pembundaran, jadi hasil tambah amaun yang dipaparkan mungkin berbeza sedikit. <a className="underline" href={MAJESTIC_BROCHURE} target="_blank" rel="noreferrer">Rujukan jadual: brosur FWD Majestic, halaman 5.</a></p>
        </ResultCard>
      )}

      {!summaryOnly && (
        <ToolCard title="Jadual Anggaran ACP" description="Semak jadual Bayaran Tunai Tahunan untuk FWD Majestic, bukan Majestic+. Untuk semakan dalaman, bukan ilustrasi rasmi atau nilai manfaat matang.">
          <form noValidate className="space-y-4" onSubmit={event => {
            event.preventDefault();
            setEstimate(estimateMajesticAcp(plan, base, frequency));
          }}>
            <div className="grid gap-4 md:grid-cols-2">
              <div>
                <Label htmlFor="maj-acp-plan">Tempoh pelan</Label>
                <select id="maj-acp-plan" className={fieldClass} required value={plan}
                  aria-invalid={estimate?.error === "plan"} aria-describedby={estimate?.error === "plan" ? "maj-acp-plan-error" : undefined}
                  onChange={event => { setPlan(event.target.value); setEstimate(null); }}>
                  <option value="">Pilih tempoh pelan</option>
                  {Object.entries(MAJESTIC_TERMS).map(([key, term]) => (
                    <option key={key} value={key}>{term.label}</option>
                  ))}
                </select>
                {estimate?.error === "plan" && <p role="alert" id="maj-acp-plan-error" className={errorClass}>Pilih tempoh pelan untuk melihat jadual ACP.</p>}
              </div>
              <div>
                <Label htmlFor="maj-acp-frequency">Kekerapan sumbangan asas dalam ilustrasi</Label>
                <select id="maj-acp-frequency" className={fieldClass} value={frequency} aria-describedby="maj-acp-frequency-hint" onChange={event => {
                  const next = event.target.value === "monthly" ? "monthly" : "annual";
                  if (next === frequency) return;
                  setFrequency(next);
                  setBase("");
                  setEstimate(null);
                }}>
                  <option value="annual">Tahunan</option>
                  <option value="monthly">Bulanan</option>
                </select>
                <p id="maj-acp-frequency-hint" className={hintClass + " mt-1"}>Ini kekerapan input sahaja; ACP tetap tahunan. Menukar pilihan ini mengosongkan amaun dan hasil.</p>
              </div>
              <div className="min-w-0 md:col-span-2">
                <Label htmlFor="maj-acp-base">Sumbangan asas {frequency === "monthly" ? "bulanan" : "tahunan"} (RM)</Label>
                <input id="maj-acp-base" className={fieldClass + " max-w-xs"} required type="text" inputMode="decimal" autoComplete="off" maxLength={12}
                  value={base} aria-invalid={estimate?.error === "annualBase"}
                  aria-describedby={estimate?.error === "annualBase" ? "maj-acp-base-hint maj-acp-base-error" : "maj-acp-base-hint"}
                  onChange={event => { setBase(event.target.value); setEstimate(null); }} />
                <p id="maj-acp-base-hint" className={hintClass + " mt-1"}>
                  Dalam ilustrasi rasmi FWD, cari <strong>Base contribution</strong> dalam ringkasan caruman (contohnya <strong>B. Your Contribution</strong>). Jangan gunakan jumlah caruman atau amaun i-Max. Masukkan tanpa koma.
                  {frequency === "monthly" && " Kami darabkan angka bulanan dengan 12. Jika ilustrasi rasmi menyatakan asas tahunan yang berbeza, pilih Tahunan dan gunakan angka rasmi itu."}
                </p>
                {estimate?.error === "annualBase" && <p role="alert" id="maj-acp-base-error" className={errorClass}>Masukkan amaun melebihi RM 0 hingga {formatRM2(majesticBaseInputLimit(frequency))} {frequency === "monthly" ? "sebulan" : "setahun"} (maksimum 2 tempat perpuluhan). Ini had alat, bukan had pelan.</p>}
              </div>
            </div>
            <Button type="submit">Lihat jadual ACP</Button>
          </form>
        </ToolCard>
      )}
    </section>
  );
}
