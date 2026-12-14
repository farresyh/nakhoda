"use client";

import React, { useCallback, useEffect, useRef, useState } from "react";
import Link from "next/link";
import Badge from "@/components/ui/badge/Badge";
import Button from "@/components/ui/button/Button";
import ObjectionPracticeDialog from "./ObjectionPracticeDialog";
import { isObjectionPillar } from "@/lib/roleplay/practice";
import TextArea from "@/components/form/input/TextArea";
import { runReviewedAnalysis, RecordingAnalysisError } from "@/lib/roleplay/recordingAnalysisAttempt";
import {
  ApiError,
  ParsedAnalysisSummary,
  RecordingAnalysis,
  getRecordingAnalysis,
  runRecordingAnalysis,
  updateRecordingTranscript,
} from "@/lib/api";

function parseAnalysisSummary(raw: string | null): ParsedAnalysisSummary | null {
  if (!raw) return null;
  try {
    const parsed = JSON.parse(raw);
    if (typeof parsed === "object" && parsed !== null) {
      return parsed as ParsedAnalysisSummary;
    }
  } catch {}
  return null;
}

function getScoreColor(score: number): {
  bg: string;
  text: string;
  border: string;
  darkBg: string;
  darkText: string;
  darkBorder: string;
} {
  if (score >= 80) {
    return {
      bg: "bg-emerald-50",
      text: "text-emerald-700",
      border: "border-emerald-200",
      darkBg: "dark:bg-emerald-500/10",
      darkText: "dark:text-emerald-400",
      darkBorder: "dark:border-emerald-500/30",
    };
  }
  if (score >= 50) {
    return {
      bg: "bg-amber-50",
      text: "text-amber-700",
      border: "border-amber-200",
      darkBg: "dark:bg-amber-500/10",
      darkText: "dark:text-amber-400",
      darkBorder: "dark:border-amber-500/30",
    };
  }
  return {
    bg: "bg-rose-50",
    text: "text-rose-700",
    border: "border-rose-200",
    darkBg: "dark:bg-rose-500/10",
    darkText: "dark:text-rose-400",
    darkBorder: "dark:border-rose-500/30",
  };
}

export default function RecordingAnalysisDetailClient({ recordingId }: { recordingId: number }) {
  const [recording, setRecording] = useState<RecordingAnalysis | null>(null);
  const [isLoading, setIsLoading] = useState(true);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [transcriptDraft, setTranscriptDraft] = useState("");
  const draftInitialized = useRef(false);
  const actionInFlight = useRef(false);
  const [isSavingTranscript, setIsSavingTranscript] = useState(false);
  const [isRunningAnalysis, setIsRunningAnalysis] = useState(false);
  const [actionError, setActionError] = useState<string | null>(null);
  const [copiedIndex, setCopiedIndex] = useState<number | null>(null);
  const [practiceOpen, setPracticeOpen] = useState(false);

  const refresh = useCallback(async () => {
    try {
      const data = await getRecordingAnalysis(recordingId);
      setRecording(data);
      setLoadError(null);
    } catch (err) {
      setLoadError(err instanceof ApiError ? err.message : "Unable to load this recording.");
    } finally {
      setIsLoading(false);
    }
  }, [recordingId]);

  useEffect(() => {
    refresh();
  }, [refresh]);

  useEffect(() => {
    if (recording?.status === "ready_for_review" && recording.transcript !== null && !draftInitialized.current) {
      setTranscriptDraft(recording.transcript);
      draftInitialized.current = true;
    }
  }, [recording]);

  useEffect(() => {
    if (!recording) return;
    if (!["uploaded", "transcribing", "analyzing"].includes(recording.status)) return;
    const interval = setInterval(refresh, 3000);
    return () => clearInterval(interval);
  }, [recording, refresh]);

  async function handleSaveTranscript() {
    if (!recording || actionInFlight.current) return;
    actionInFlight.current = true;
    setIsSavingTranscript(true);
    setActionError(null);
    try {
      const updated = await updateRecordingTranscript(recording.id, transcriptDraft);
      setRecording(updated);
    } catch (err) {
      setActionError(err instanceof ApiError ? err.message : "Unable to save changes.");
      await refresh();
    } finally {
      actionInFlight.current = false;
      setIsSavingTranscript(false);
    }
  }

  async function handleRunAnalysis() {
    if (!recording || actionInFlight.current) return;
    actionInFlight.current = true;
    setIsRunningAnalysis(true);
    setActionError(null);
    try {
      await runReviewedAnalysis(recording, transcriptDraft, {
        uuid: () => crypto.randomUUID(),
        save: updateRecordingTranscript,
        run: runRecordingAnalysis,
      });
    } catch (err) {
      setActionError(err instanceof ApiError || err instanceof RecordingAnalysisError ? err.message : "Unable to run analysis right now. Its outcome may be unknown; check the refreshed status before trying again.");
    } finally {
      await refresh();
      actionInFlight.current = false;
      setIsRunningAnalysis(false);
    }
  }

  function handleCopyScript(text: string, index: number) {
    if (!navigator?.clipboard) return;
    navigator.clipboard.writeText(text);
    setCopiedIndex(index);
    setTimeout(() => setCopiedIndex(null), 2500);
  }

  if (isLoading) {
    return <div className="h-64 animate-pulse rounded-xl bg-gray-100 dark:bg-obsidian-surface-container" />;
  }

  if (loadError || !recording) {
    return (
      <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
        {loadError ?? "This recording could not be found."}
      </div>
    );
  }

  const parsedSummary = parseAnalysisSummary(recording.analysis_summary);
  const clientProfile = parsedSummary?.client_profile;
  const pillarScores = parsedSummary?.pillar_scores;
  const overallScore = parsedSummary?.overall_score;
  const executiveSummary = parsedSummary?.executive_summary ?? recording.analysis_summary;
  const warning = actionError ?? (recording.status === "ready_for_review" ? recording.error_message : null);

  return (
    <div className="space-y-6">
      {/* Header Bar */}
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex items-center gap-3">
          <Badge
            size="sm"
            color={
              recording.status === "completed"
                ? "success"
                : recording.status === "failed"
                  ? "error"
                  : "warning"
            }
          >
            {recording.status === "uploaded" && "Queued"}
            {recording.status === "transcribing" && "Transcribing…"}
            {recording.status === "ready_for_review" && "Ready to review"}
            {recording.status === "analyzing" && "Analyzing…"}
            {recording.status === "completed" && "Completed"}
            {recording.status === "failed" && "Failed"}
          </Badge>
          {recording.label && (
            <span className="text-theme-sm font-medium text-gray-800 dark:text-obsidian-on-surface">
              {recording.label}
            </span>
          )}
        </div>
        <Link
          href="/roleplay/recording-analysis"
          className="text-theme-xs font-medium text-brand-800 dark:text-brand-400 hover:underline"
        >
          &larr; Back to history
        </Link>
      </div>

      {warning && (
        <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
          {warning}
        </div>
      )}

      {/* In-Flight States */}
      {(recording.status === "uploaded" || recording.status === "transcribing") && (
        <div className="rounded-xl border border-gray-200 bg-white p-8 text-center dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
          <div className="mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-full bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-400">
            <svg className="h-6 w-6 animate-spin" fill="none" viewBox="0 0 24 24">
              <circle className="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="4" />
              <path className="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z" />
            </svg>
          </div>
          <h3 className="text-theme-base font-semibold text-gray-800 dark:text-obsidian-on-surface">
            Sedang mentranskrip rakaman audio...
          </h3>
          <p className="mt-1.5 text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
            Proses ini mungkin mengambil masa beberapa minit untuk rakaman berdurasi panjang. Sila tunggu.
          </p>
        </div>
      )}

      {recording.status === "failed" && (
        <div className="rounded-xl border border-error-500 bg-error-50 p-5 dark:border-error-500/30 dark:bg-error-500/15">
          <p className="text-theme-sm font-medium text-error-700 dark:text-error-400">
            {recording.error_message ?? "Proses transkripsi gagal secara luar jangka."}
          </p>
          <p className="mt-2 text-theme-xs text-error-600 dark:text-error-400/80">
            Padam rakaman ini daripada senarai sejarah dan cuba muat naik semula.
          </p>
        </div>
      )}

      {/* Ready for Review State */}
      {(recording.status === "ready_for_review" || recording.status === "analyzing") && (
        <div className="space-y-4 rounded-xl border border-gray-200 bg-white p-5 sm:p-6 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
          <div>
            <h3 className="text-theme-base font-semibold text-gray-800 dark:text-obsidian-on-surface">
              Semak & Kemas Kini Transkrip
            </h3>
            <p className="mt-1 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
              Anda boleh membetulkan sebarang kesilapan nama atau perkataan sebelum menekan butang <strong>Mula Analisis</strong>.
            </p>
          </div>
          <TextArea
            rows={14}
            value={transcriptDraft}
            onChange={setTranscriptDraft}
            disabled={isSavingTranscript || isRunningAnalysis || recording.status === "analyzing"}
            placeholder="Transkrip perbualan..."
          />
          <div className="flex flex-wrap items-center gap-3 pt-1">
            <Button
              variant="outline"
              size="sm"
              onClick={handleSaveTranscript}
              disabled={isSavingTranscript || isRunningAnalysis || recording.status === "analyzing" || transcriptDraft === recording.transcript}
            >
              {isSavingTranscript ? "Menyimpan…" : "Simpan Perubahan"}
            </Button>
            <Button
              size="sm"
              onClick={handleRunAnalysis}
              disabled={isSavingTranscript || isRunningAnalysis || recording.status === "analyzing" || !transcriptDraft.trim()}
            >
              {isRunningAnalysis || recording.status === "analyzing" ? (
                <span className="flex items-center gap-2">
                  <svg className="h-4 w-4 animate-spin" fill="none" viewBox="0 0 24 24">
                    <circle className="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="4" />
                    <path className="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z" />
                  </svg>
                  Menganalisis Perbualan…
                </span>
              ) : (
                "Mula Analisis Jualan"
              )}
            </Button>
          </div>
        </div>
      )}

      {/* Completed State */}
      {recording.status === "completed" && (
        <div className="space-y-6">
          {/* Executive Overview & Performance Pillars */}
          {pillarScores && (
            <div className="rounded-xl border border-gray-200 bg-white p-5 sm:p-6 shadow-sm dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
              <div className="flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
                <div>
                  <h3 className="text-theme-base font-semibold text-gray-800 dark:text-obsidian-on-surface">
                    Prestasi Jualan Konsultatif
                  </h3>
                  <p className="mt-0.5 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                    Penilaian terhadap 4 fasa metodologi jualan konsultatif.
                  </p>
                </div>
                {typeof overallScore === "number" && (
                  <div className="flex items-center gap-3">
                    <div className="text-right">
                      <div className="text-theme-xs font-medium text-gray-500 dark:text-obsidian-on-surface-variant">
                        Skor Keseluruhan
                      </div>
                      <div className="text-xs text-gray-400 dark:text-obsidian-on-surface-variant/80">
                        {overallScore >= 80 ? "Cemerlang" : overallScore >= 60 ? "Sederhana" : "Perlu Bimbingan"}
                      </div>
                    </div>
                    {(() => {
                      const colors = getScoreColor(overallScore);
                      return (
                        <div
                          className={`flex h-14 w-14 items-center justify-center rounded-2xl border ${colors.border} ${colors.bg} ${colors.text} ${colors.darkBg} ${colors.darkText} ${colors.darkBorder} font-bold text-xl shadow-xs`}
                        >
                          {overallScore}
                        </div>
                      );
                    })()}
                  </div>
                )}
              </div>

              {/* 4 Pillars Grid */}
              <div className="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
                {[
                  { label: "Penerokaan (Discovery)", score: pillarScores.discovery ?? 0 },
                  { label: "Pembentangan (Presentation)", score: pillarScores.presentation ?? 0 },
                  { label: "Bantahan (Objections)", score: pillarScores.objection_handling ?? 0 },
                  { label: "Penutupan (Closing)", score: pillarScores.closing ?? 0 },
                ].map((pillar, idx) => {
                  const colors = getScoreColor(pillar.score);
                  return (
                    <div
                      key={idx}
                      className="rounded-lg border border-gray-100 bg-gray-50/70 p-3 dark:border-obsidian-outline-variant/60 dark:bg-obsidian-surface/40"
                    >
                      <div className="text-theme-xs font-medium text-gray-600 dark:text-obsidian-on-surface-variant truncate">
                        {pillar.label}
                      </div>
                      <div className="mt-1.5 flex items-baseline justify-between">
                        <span className={`text-lg font-bold ${colors.text} ${colors.darkText}`}>
                          {pillar.score}
                          <span className="text-theme-xs font-normal text-gray-400">/100</span>
                        </span>
                      </div>
                      <div className="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-gray-200 dark:bg-obsidian-surface-container">
                        <div
                          className={`h-full rounded-full ${
                            pillar.score >= 80
                              ? "bg-emerald-500"
                              : pillar.score >= 50
                                ? "bg-amber-500"
                                : "bg-rose-500"
                          }`}
                          style={{ width: `${Math.max(5, pillar.score)}%` }}
                        />
                      </div>
                    </div>
                  );
                })}
              </div>
            </div>
          )}

          {/* Client Profile Card */}
          {clientProfile && (
            <div className="rounded-xl border border-brand-200/80 bg-brand-50/40 p-5 sm:p-6 shadow-xs dark:border-brand-500/20 dark:bg-brand-500/5">
              <div className="mb-4 flex items-center gap-2">
                <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-brand-600 text-white dark:bg-brand-500 text-sm font-semibold">
                  👤
                </span>
                <div>
                  <h3 className="text-theme-base font-semibold text-gray-800 dark:text-obsidian-on-surface">
                    Profil & Situasi Prospek
                  </h3>
                  <p className="text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                    Disaring secara automatik daripada perbualan dan latar belakang prospek.
                  </p>
                </div>
              </div>

              <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                <div className="rounded-lg border border-white/80 bg-white/90 p-3.5 shadow-2xs dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
                  <span className="text-theme-xs font-semibold uppercase tracking-wider text-brand-700 dark:text-brand-400">
                    Latar Belakang / Keluarga
                  </span>
                  <p className="mt-1 text-theme-sm text-gray-700 dark:text-obsidian-on-surface">
                    {clientProfile.background || "Tidak dinyatakan dalam rakaman"}
                  </p>
                </div>

                <div className="rounded-lg border border-white/80 bg-white/90 p-3.5 shadow-2xs dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
                  <span className="text-theme-xs font-semibold uppercase tracking-wider text-brand-700 dark:text-brand-400">
                    Keperluan & Kebimbangan Pokok
                  </span>
                  <p className="mt-1 text-theme-sm text-gray-700 dark:text-obsidian-on-surface">
                    {clientProfile.main_needs || "Tidak dinyatakan dalam rakaman"}
                  </p>
                </div>

                <div className="rounded-lg border border-white/80 bg-white/90 p-3.5 shadow-2xs dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
                  <span className="text-theme-xs font-semibold uppercase tracking-wider text-brand-700 dark:text-brand-400">
                    Kekangan / Bajet Komitmen
                  </span>
                  <p className="mt-1 text-theme-sm text-gray-700 dark:text-obsidian-on-surface">
                    {clientProfile.budget_context || "Tidak dinyatakan dalam rakaman"}
                  </p>
                </div>

                <div className="rounded-lg border border-white/80 bg-white/90 p-3.5 shadow-2xs dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
                  <span className="text-theme-xs font-semibold uppercase tracking-wider text-brand-700 dark:text-brand-400">
                    Hasil Sesi & Tindakan Susulan
                  </span>
                  <p className="mt-1 text-theme-sm text-gray-700 dark:text-obsidian-on-surface">
                    {clientProfile.outcome_status || "Tidak dinyatakan dalam rakaman"}
                  </p>
                </div>
              </div>
            </div>
          )}

          {/* Executive Summary Card */}
          {executiveSummary && (
            <div className="rounded-xl border border-gray-200 bg-white p-5 sm:p-6 shadow-sm dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
              <h3 className="mb-2 text-theme-base font-semibold text-gray-800 dark:text-obsidian-on-surface">
                Ulasan Eksekutif Bimbingan
              </h3>
              <p className="whitespace-pre-line text-theme-sm leading-relaxed text-gray-600 dark:text-obsidian-on-surface-variant">
                {executiveSummary}
              </p>
            </div>
          )}

          {/* Moment-by-Moment Coaching Cards */}
          <div className="space-y-4">
            <div className="flex items-center justify-between">
              <h3 className="text-theme-base font-semibold text-gray-800 dark:text-obsidian-on-surface">
                Detik Kritikal & Bimbingan Skrip ({recording.analysis_moments?.length ?? 0} Momen)
              </h3>
            </div>

            {(recording.analysis_moments ?? []).map((moment, index) => {
              const momentColor = getScoreColor(moment.score ?? 50);
              return (
                <div
                  key={index}
                  className="rounded-xl border border-gray-200 bg-white p-5 sm:p-6 shadow-sm dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container"
                >
                  {/* Moment Top Header */}
                  <div className="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-3 dark:border-obsidian-outline-variant/60">
                    <div className="flex items-center gap-2">
                      <span className="flex h-6 w-6 items-center justify-center rounded-full bg-gray-100 text-theme-xs font-semibold text-gray-700 dark:bg-obsidian-surface dark:text-obsidian-on-surface">
                        #{index + 1}
                      </span>
                      {moment.pillar && (
                        <span className="rounded-md bg-brand-50 px-2 py-0.5 text-theme-xs font-medium text-brand-700 dark:bg-brand-500/10 dark:text-brand-400">
                          {moment.pillar}
                        </span>
                      )}
                    </div>

                    {typeof moment.score === "number" && (
                      <span
                        className={`inline-flex items-center rounded-lg border px-2.5 py-0.5 text-theme-xs font-bold ${momentColor.border} ${momentColor.bg} ${momentColor.text} ${momentColor.darkBg} ${momentColor.darkText} ${momentColor.darkBorder}`}
                      >
                        Skor: {moment.score}/100
                      </span>
                    )}
                  </div>

                  {/* Context Dialogue Section */}
                  <div className="mt-3.5 space-y-2.5">
                    {moment.client_context && (
                      <div className="rounded-lg bg-gray-50/80 p-3 text-theme-sm text-gray-600 dark:bg-obsidian-surface/60 dark:text-obsidian-on-surface-variant">
                        <span className="font-semibold text-gray-700 dark:text-obsidian-on-surface">
                          💬 Pencetus Klien:
                        </span>{" "}
                        &ldquo;{moment.client_context}&rdquo;
                      </div>
                    )}

                    <div className="rounded-lg border-l-4 border-brand-500 bg-brand-50/30 p-3 text-theme-sm text-gray-800 dark:bg-brand-500/5 dark:text-obsidian-on-surface">
                      <span className="font-semibold text-brand-800 dark:text-brand-400">
                        🗣️ Petikan Ejen (Rakaman Sebenar):
                      </span>{" "}
                      <span className="italic">&ldquo;{moment.quote}&rdquo;</span>
                    </div>
                  </div>

                  {/* Issue and Suggestion */}
                  <div className="mt-4 space-y-2 text-theme-sm">
                    <p className="text-gray-700 dark:text-obsidian-on-surface">
                      <span className="font-semibold text-rose-700 dark:text-rose-400">⚠️ Isu: </span>
                      {moment.issue}
                    </p>
                    <p className="text-gray-700 dark:text-obsidian-on-surface">
                      <span className="font-semibold text-emerald-700 dark:text-emerald-400">💡 Cadangan Pendekatan: </span>
                      {moment.suggestion}
                    </p>
                  </div>

                  {isObjectionPillar(moment.pillar) && (
                    <div className="mt-4">
                      <Button type="button" variant="outline" onClick={() => setPracticeOpen(true)}>
                        Latih situasi ini
                      </Button>
                    </div>
                  )}

                  {/* Playbook Script Example with Copy Button */}
                  {typeof moment.better_response_example === "string" &&
                    moment.better_response_example.trim() !== "" && (
                      <div className="mt-4 rounded-xl border border-brand-200 bg-brand-50/70 p-4 dark:border-brand-500/30 dark:bg-brand-500/10">
                        <div className="flex items-center justify-between gap-2">
                          <span className="text-theme-xs font-semibold uppercase tracking-wider text-brand-800 dark:text-brand-400">
                            ✨ Contoh Skrip Sebenar (Word-For-Word):
                          </span>
                          <button
                            type="button"
                            onClick={() => handleCopyScript(moment.better_response_example, index)}
                            className="inline-flex min-h-[32px] min-w-[70px] cursor-pointer items-center justify-center rounded-md border border-brand-300 bg-white px-2.5 py-1 text-theme-xs font-medium text-brand-700 shadow-2xs transition-all hover:bg-brand-50 active:scale-95 dark:border-brand-500/40 dark:bg-obsidian-surface dark:text-brand-400 dark:hover:bg-brand-500/20"
                          >
                            {copiedIndex === index ? "✓ Disalin!" : "Salin Skrip"}
                          </button>
                        </div>
                        <p className="mt-2 text-theme-sm font-medium leading-relaxed text-gray-900 dark:text-obsidian-on-surface">
                          &ldquo;{moment.better_response_example}&rdquo;
                        </p>
                        {moment.why && (
                          <p className="mt-2 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                            <strong>Rasional: </strong>
                            {moment.why}
                          </p>
                        )}
                      </div>
                    )}
                </div>
              );
            })}
          </div>

          {/* Dialogue Transcript Viewer */}
          {recording.transcript && (
            <details className="group rounded-xl border border-gray-200 bg-white p-5 sm:p-6 shadow-sm dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
              <summary className="flex cursor-pointer items-center justify-between font-semibold text-gray-800 text-theme-sm dark:text-obsidian-on-surface">
                <span>📜 Transkrip Penuh Perbualan</span>
                <span className="text-theme-xs text-gray-400 group-open:rotate-180 transition-transform">
                  ▼
                </span>
              </summary>
              <div className="mt-4 space-y-3 border-t border-gray-100 pt-4 dark:border-obsidian-outline-variant/60">
                {recording.transcript.includes("[Ejen]") || recording.transcript.includes("[Klien]") ? (
                  recording.transcript.split("\n\n").map((turn, tIdx) => {
                    const isAgent = turn.startsWith("[Ejen]");
                    const isClient = turn.startsWith("[Klien]");
                    return (
                      <div
                        key={tIdx}
                        className={`rounded-lg p-3 text-theme-sm leading-relaxed ${
                          isAgent
                            ? "border-l-3 border-brand-500 bg-brand-50/40 dark:bg-brand-500/5 text-gray-800 dark:text-obsidian-on-surface"
                            : isClient
                              ? "border-l-3 border-gray-400 bg-gray-50 dark:bg-obsidian-surface text-gray-700 dark:text-obsidian-on-surface-variant"
                              : "text-gray-600 dark:text-obsidian-on-surface-variant"
                        }`}
                      >
                        {turn}
                      </div>
                    );
                  })
                ) : (
                  <p className="whitespace-pre-wrap text-theme-sm text-gray-600 dark:text-obsidian-on-surface-variant">
                    {recording.transcript}
                  </p>
                )}
              </div>
            </details>
          )}
        </div>
      )}
      <ObjectionPracticeDialog open={practiceOpen} onClose={() => setPracticeOpen(false)} />
    </div>
  );
}
