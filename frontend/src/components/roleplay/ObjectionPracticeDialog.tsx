"use client";

import { useEffect, useRef, useState, type FormEvent } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import Button from "@/components/ui/button/Button";
import { Modal } from "@/components/ui/modal";
import { ApiError } from "@/lib/api/client";
import { listRoleplayPracticePresets, startRoleplayPractice, type RoleplayPracticePreset } from "@/lib/api/roleplayPractice";
import { PRACTICE_DIFFICULTIES, type PracticeDifficulty } from "@/lib/roleplay/practice";

const selectClass = "h-11 w-full min-w-0 rounded-md border border-gray-300 bg-white px-3 text-sm text-gray-800 focus-visible:outline-2 focus-visible:outline-brand-600 dark:border-obsidian-outline-variant dark:bg-obsidian-surface dark:text-obsidian-on-surface";

export default function ObjectionPracticeDialog({ open, onClose }: { open: boolean; onClose: () => void }) {
  const lockedRef = useRef(false);
  return (
    <Modal
      className="max-w-[min(560px,calc(100vw-2rem))]"
      labelledBy="objection-practice-title"
      isOpen={open}
      onClose={() => { if (!lockedRef.current) onClose(); }}
      showCloseButton={false}
    >
      {open && <PracticeForm lockedRef={lockedRef} onClose={onClose} />}
    </Modal>
  );
}

function PracticeForm({ lockedRef, onClose }: { lockedRef: { current: boolean }; onClose: () => void }) {
  const router = useRouter();
  const [loadAttempt, setLoadAttempt] = useState(0);
  const [catalogue, setCatalogue] = useState<RoleplayPracticePreset[] | null>(null);
  const [loadFailed, setLoadFailed] = useState(false);
  const [selected, setSelected] = useState("");
  const [difficulty, setDifficulty] = useState<PracticeDifficulty>("medium");
  const [starting, setStarting] = useState(false);
  const [startError, setStartError] = useState<string | null>(null);
  const [unknownOutcome, setUnknownOutcome] = useState(false);

  useEffect(() => {
    const controller = new AbortController();
    listRoleplayPracticePresets(controller.signal).then((presets) => {
      if (controller.signal.aborted) return;
      setCatalogue(presets);
      setSelected(presets[0]?.key ?? "");
    }).catch(() => {
      if (!controller.signal.aborted) setLoadFailed(true);
    });
    return () => controller.abort();
  }, [loadAttempt]);

  const preset = catalogue?.find(({ key }) => key === selected);

  async function start(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!preset || lockedRef.current || unknownOutcome) return;
    lockedRef.current = true;
    setStarting(true);
    setStartError(null);
    try {
      const session = await startRoleplayPractice(preset.key, difficulty);
      lockedRef.current = false;
      onClose();
      router.push("/roleplay/" + session.id);
    } catch (error) {
      const certainRejection = error instanceof ApiError && [401, 403, 404, 419, 422, 429].includes(error.status);
      setUnknownOutcome(!certainRejection);
      setStartError(certainRejection
        ? error.message
        : "Tak dapat pastikan latihan sudah dicipta. Semak sejarah Roleplay sebelum cuba lagi.");
      lockedRef.current = false;
      setStarting(false);
    }
  }

  return (
    <form className="space-y-4 p-5 sm:p-6" onSubmit={start} aria-busy={starting}>
      <div>
        <h2 id="objection-practice-title" className="text-lg font-semibold text-gray-900 dark:text-obsidian-on-surface">Latih situasi ini</h2>
        <p className="mt-1 text-sm text-gray-600 dark:text-obsidian-on-surface-variant">
          Pilih situasi rekaan yang paling dekat dengan bantahan tadi. Nama pelanggan, rakaman dan transkrip tidak disalin.
        </p>
      </div>

      {loadFailed ? (
        <div className="space-y-2">
          <p role="alert" className="text-sm text-gray-700 dark:text-obsidian-on-surface-variant">Senarai latihan tak dapat dimuat. Cuba lagi.</p>
          <Button variant="outline" type="button" onClick={() => { setLoadFailed(false); setLoadAttempt((attempt) => attempt + 1); }}>Muat semula</Button>
        </div>
      ) : catalogue === null ? (
        <p role="status" className="text-sm text-gray-600 dark:text-obsidian-on-surface-variant">Memuatkan situasi latihan…</p>
      ) : preset ? (
        <>
          <label className="block space-y-1.5 text-sm font-medium text-gray-800 dark:text-obsidian-on-surface">
            <span>Bantahan latihan</span>
            <select className={selectClass} disabled={starting || unknownOutcome} value={selected} onChange={(event) => setSelected(event.target.value)}>
              {catalogue.map(({ key, title }) => <option key={key} value={key}>{title}</option>)}
            </select>
          </label>
          <label className="block space-y-1.5 text-sm font-medium text-gray-800 dark:text-obsidian-on-surface">
            <span>Tahap kesukaran</span>
            <select className={selectClass} disabled={starting || unknownOutcome} value={difficulty}
              onChange={(event) => setDifficulty(event.target.value as PracticeDifficulty)}>
              {PRACTICE_DIFFICULTIES.map(({ value, label }) => <option key={value} value={value}>{label}</option>)}
            </select>
          </label>
          <div className="rounded-lg border border-gray-200 bg-gray-50 p-3 text-sm dark:border-obsidian-outline-variant dark:bg-obsidian-surface">
            <p className="text-gray-600 dark:text-obsidian-on-surface-variant">{preset.brief}</p>
            <p className="mt-2 font-medium text-gray-800 dark:text-obsidian-on-surface">Ayat pembuka pelanggan rekaan</p>
            <blockquote className="mt-1 text-gray-700 dark:text-obsidian-on-surface-variant">{preset.opening}</blockquote>
          </div>
        </>
      ) : <p role="status" className="text-sm">Tiada situasi latihan tersedia.</p>}

      {startError && <p role="alert" className="text-sm text-error-700 dark:text-error-400">{startError}</p>}
      {unknownOutcome && <Link href="/roleplay/history" className="inline-flex min-h-11 items-center text-sm font-medium text-brand-800 underline dark:text-brand-400">Buka sejarah Roleplay</Link>}
      <div className="flex flex-wrap justify-end gap-2 border-t border-gray-100 pt-3 dark:border-obsidian-outline-variant">
        <Button variant="outline" type="button" disabled={starting} onClick={onClose}>Batal</Button>
        <Button type="submit" disabled={!preset || starting || unknownOutcome}>
          {starting ? "Sedang membuka…" : "Mula Roleplay"}
        </Button>
      </div>
    </form>
  );
}
