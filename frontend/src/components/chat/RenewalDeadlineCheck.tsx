"use client";

import { useEffect, useState, type FormEvent } from "react";
import Button from "@/components/ui/button/Button";
import { Modal } from "@/components/ui/modal";
import { leaderFetch } from "@/lib/api/helpers";
import { ApiError } from "@/lib/api/client";

type Source = {
  id: number;
  title: string;
  version_id: number;
  version_number: number;
  minimum_days: number;
  rule_text: string;
};
type Page = { items: Source[]; next_after_id: number | null };
type Result = { source: Source; latest_receipt_on?: string | null } & (
  | { status: "timing_met" | "timing_not_met"; actual_days: number }
  | { status: "missing_dates"; missing: ("provider_received_on" | "policy_expires_on")[] }
);

const copy = {
  ms: {
    title: "Semak tarikh pembaharuan", rule: "Syarat yang diluluskan", select: "Pilih syarat", expiry: "Tarikh tamat polisi",
    received: "Tarikh penyedia menerima permohonan", hint: "Gunakan tarikh diterima, bukan tarikh dihantar. Kosongkan jika belum diketahui.",
    loading: "Memuatkan…", empty: "Belum ada syarat yang diterbitkan untuk semakan ini.",
    more: "Muat lagi", check: "Semak tarikh", missing: "Belum boleh pastikan. Sahkan:",
    met: "Syarat masa dipenuhi.", late: "Syarat masa tidak dipenuhi.",
    only: "Ini semakan masa berdasarkan tarikh yang anda masukkan, bukan pengesahan pembaharuan.",
    error: "Semakan tak dapat diselesaikan. Cuba lagi.", stale: "Syarat berubah atau ditarik balik. Buka semula untuk pilih versi terkini.",
    version: "Versi",
    cutoff: "Permohonan mesti diterima selewat-lewatnya:",
    previewError: "Tarikh akhir belum dapat dipaparkan. Tekan Semak tarikh untuk cuba lagi.",
  },
  en: {
    title: "Check renewal deadline", rule: "Approved deadline rule", select: "Choose a rule", expiry: "Policy expiry date",
    received: "Date the provider received the application", hint: "Use the date received, not the date sent. Leave it blank if unknown.",
    loading: "Loading…", empty: "No approved deadline rules have been published for this check.",
    more: "Load more", check: "Check deadline", missing: "Cannot confirm timing yet. Check:",
    met: "Timing requirement met.", late: "Timing requirement not met.",
    only: "This checks timing from the dates you entered. It does not confirm renewal.",
    error: "The check could not be completed. Try again.", stale: "The rule changed or was withdrawn. Reopen to pick the current version.",
    version: "Version",
    cutoff: "The provider must receive the application by:",
    previewError: "The last receipt date is unavailable. Select Check deadline to try again.",
  },
};
const control = "w-full rounded-lg border border-gray-300 bg-transparent px-3 py-2 dark:border-obsidian-outline-variant dark:bg-obsidian-surface";
const listPath = "/api/knowledge-deadlines";
const minimumDate = "1900-01-01";
const maximumDate = "2199-12-31";
type Copy = (typeof copy)[keyof typeof copy];

function requestCheck(id: number, versionId: number, expiry: string, received: string | null, signal?: AbortSignal) {
  return leaderFetch<Result>(`${listPath}/${id}/check`, {
    method: "POST",
    signal,
    body: JSON.stringify({ version_id: versionId, provider_received_on: received, policy_expires_on: expiry || null }),
  });
}

function ruleUnavailable(error: unknown) {
  return error instanceof ApiError && (error.status === 404 || error.status === 409);
}

function CutoffDate({ date, language, t }: { date: string; language: string; t: Copy }) {
  const formatted = new Intl.DateTimeFormat(language === "en" ? "en-MY" : "ms-MY", {
    day: "numeric", month: "long", year: "numeric", timeZone: "UTC",
  }).format(new Date(date));
  return <p>{t.cutoff} <strong><time dateTime={date}>{formatted}</time></strong></p>;
}

function CutoffPreview({ id, versionId, expiry, language, t }: {
  id: number; versionId: number; expiry: string; language: string; t: Copy;
}) {
  const [date, setDate] = useState<string | null>(null);
  const [error, setError] = useState("");

  useEffect(() => {
    const controller = new AbortController();
    // Delay while a native date field is being typed; cancel on any input change/close.
    const timer = window.setTimeout(() => {
      requestCheck(id, versionId, expiry, null, controller.signal).then((result) => {
        if (!controller.signal.aborted) setDate(result.latest_receipt_on ?? null);
      }).catch((cause) => {
        if (!controller.signal.aborted) setError(ruleUnavailable(cause) ? t.stale : t.previewError);
      });
    }, 350);
    return () => { window.clearTimeout(timer); controller.abort(); };
  }, [id, versionId, expiry, t.stale, t.previewError]);

  return <div role="status" className="text-sm">
    {date && <CutoffDate date={date} language={language} t={t} />}
    {error && <p>{error}</p>}
  </div>;
}

function DeadlineForm({ language }: { language: string }) {
  const t = language === "en" ? copy.en : copy.ms;
  const [items, setItems] = useState<Source[]>([]);
  const [next, setNext] = useState<number | null>(null);
  const [selectedId, setSelectedId] = useState("");
  const [received, setReceived] = useState("");
  const [expiry, setExpiry] = useState("");
  const [result, setResult] = useState<Result | null>(null);
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(true);
  const [checking, setChecking] = useState(false);
  const selected = items.find((item) => String(item.id) === selectedId);

  useEffect(() => {
    const controller = new AbortController();
    leaderFetch<Page>(listPath, { signal: controller.signal }).then((data) => {
      setItems(data.items);
      setNext(data.next_after_id);
    }).catch(() => {
      if (!controller.signal.aborted) setError(t.error);
    }).finally(() => {
      if (!controller.signal.aborted) setLoading(false);
    });
    return () => controller.abort();
  }, [t.error]);

  async function loadMore() {
    if (next === null || loading) return;
    setLoading(true);
    setError("");
    try {
      const page = await leaderFetch<Page>(`${listPath}?after_id=${next}`);
      setItems((current) => [...current, ...page.items]);
      setNext(page.next_after_id);
    } catch {
      setError(t.error);
    } finally {
      setLoading(false);
    }
  }

  async function check(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!selected || checking) return;
    setResult(null);
    setError("");
    setChecking(true);
    try {
      setResult(await requestCheck(selected.id, selected.version_id, expiry, received || null));
    } catch (err) {
      setError(ruleUnavailable(err) ? t.stale : t.error);
    } finally {
      setChecking(false);
    }
  }

  return (
    <div className="space-y-4 p-5 pt-12 sm:p-6 sm:pt-14">
      <h2 id="renewal-deadline-title" className="text-lg font-semibold">{t.title}</h2>
      {error && <p role="alert" className="text-sm text-error-600 dark:text-error-400">{error}</p>}
      {items.length === 0 && <p role="status" className="text-sm">{loading ? t.loading : !error ? t.empty : ""}</p>}
      {items.length > 0 && (
        <form onSubmit={check} className="space-y-4">
          <fieldset className="min-w-0 space-y-4" disabled={checking}>
            <label className="block space-y-1 text-sm">
              <span>{t.rule}</span>
              <select className={control} value={selectedId} onChange={(e) => {
                setSelectedId(e.target.value); setResult(null); setError(""); setReceived(""); setExpiry("");
              }}>
                <option value="">{t.select}</option>
                {items.map((item) => <option key={item.id} value={item.id}>{item.title} ({t.version} {item.version_number})</option>)}
              </select>
            </label>
            {next !== null && <Button type="button" variant="outline" size="sm" disabled={loading} onClick={loadMore}>{t.more}</Button>}
            {selected && <>
              <p className="break-words text-sm">{selected.rule_text}</p>
              <label className="block space-y-1 text-sm">
                <span>{t.expiry}</span>
                <input className={control} type="date" min={minimumDate} max={maximumDate} value={expiry} onChange={(e) => { setExpiry(e.target.value); setResult(null); setError(""); }} />
              </label>
              {!error && expiry.length === 10 && expiry >= minimumDate && expiry <= maximumDate && (
                <div hidden={Boolean(result)}>
                  <CutoffPreview key={`${selected.id}:${selected.version_id}:${expiry}`} id={selected.id}
                    versionId={selected.version_id} expiry={expiry} language={language} t={t} />
                </div>
              )}
              <label className="block space-y-1 text-sm">
                <span>{t.received}</span>
                <input className={control} type="date" min={minimumDate} max={maximumDate} value={received} onChange={(e) => { setReceived(e.target.value); setResult(null); setError(""); }} />
              </label>
              <p className="text-xs">{t.hint}</p>
              <Button type="submit" size="sm">{checking ? t.loading : t.check}</Button>
            </>}
          </fieldset>
        </form>
      )}
      {result && (
        <section role="status" className="space-y-2 rounded-lg border border-gray-300 p-3 text-sm dark:border-obsidian-outline-variant">
          <p className="font-medium">{result.status === "missing_dates"
            ? `${t.missing} ${result.missing.map((date) => date === "provider_received_on" ? t.received : t.expiry).join("; ")}`
            : result.status === "timing_met" ? t.met : t.late}</p>
          {result.latest_receipt_on && <CutoffDate date={result.latest_receipt_on} language={language} t={t} />}
          <p>{t.only}</p>
          <p className="break-words">{result.source.title} · {t.version} {result.source.version_number}</p>
        </section>
      )}
    </div>
  );
}

export default function RenewalDeadlineCheck({ language }: { language: string }) {
  const [open, setOpen] = useState(false);
  return <>
    <Button size="sm" variant="outline" onClick={() => setOpen(true)}>{language === "en" ? copy.en.title : copy.ms.title}</Button>
    <Modal isOpen={open} onClose={() => setOpen(false)} size="md" labelledBy="renewal-deadline-title">
      {open && <DeadlineForm language={language} />}
    </Modal>
  </>;
}
