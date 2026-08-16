"use client";

import React, { useCallback, useEffect, useRef, useState } from "react";
import Link from "next/link";
import Badge from "@/components/ui/badge/Badge";
import Button from "@/components/ui/button/Button";
import TextArea from "@/components/form/input/TextArea";
import { ApiError, RecordingAnalysis, getRecordingAnalysis, runRecordingAnalysis, updateRecordingTranscript } from "@/lib/api";

/**
 * docs/adr.md ADR-040 #7/#8/#17 — single page covering every status in the
 * pipeline. Mandatory review-before-analysis (#7): the "Run Analysis" button
 * only ever appears once status is ready_for_review, never earlier. Fully
 * agent-private — this page has no leader equivalent anywhere.
 */
export default function RecordingAnalysisDetailClient({ recordingId }: { recordingId: number }) {
  const [recording, setRecording] = useState<RecordingAnalysis | null>(null);
  const [isLoading, setIsLoading] = useState(true);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [transcriptDraft, setTranscriptDraft] = useState("");
  const draftInitialized = useRef(false);
  const [isSavingTranscript, setIsSavingTranscript] = useState(false);
  const [isRunningAnalysis, setIsRunningAnalysis] = useState(false);
  const [actionError, setActionError] = useState<string | null>(null);

  const refresh = useCallback(async () => {
    try {
      const data = await getRecordingAnalysis(recordingId);
      setRecording(data);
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

  // Poll while a background step (transcription, or analysis run from a
  // different tab/session) is in flight — the primary analysis flow below
  // already awaits its own request directly, this just covers everything else.
  useEffect(() => {
    if (!recording) return;
    if (!["uploaded", "transcribing", "analyzing"].includes(recording.status)) return;
    const interval = setInterval(refresh, 3000);
    return () => clearInterval(interval);
  }, [recording, refresh]);

  async function handleSaveTranscript() {
    if (!recording) return;
    setIsSavingTranscript(true);
    setActionError(null);
    try {
      const updated = await updateRecordingTranscript(recording.id, transcriptDraft);
      setRecording(updated);
    } catch (err) {
      setActionError(err instanceof ApiError ? err.message : "Unable to save changes.");
    } finally {
      setIsSavingTranscript(false);
    }
  }

  async function handleRunAnalysis() {
    if (!recording) return;
    setIsRunningAnalysis(true);
    setActionError(null);
    try {
      if (transcriptDraft !== recording.transcript) {
        await updateRecordingTranscript(recording.id, transcriptDraft);
      }
      await runRecordingAnalysis(recording.id);
      await refresh();
    } catch (err) {
      setActionError(err instanceof ApiError ? err.message : "Unable to run analysis right now.");
    } finally {
      setIsRunningAnalysis(false);
    }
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

  return (
    <div className="space-y-5">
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
        <Link href="/roleplay/recording-analysis" className="text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline">
          Back to history
        </Link>
      </div>

      {actionError && (
        <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
          {actionError}
        </div>
      )}

      {(recording.status === "uploaded" || recording.status === "transcribing") && (
        <div className="rounded-lg border border-gray-200 bg-white p-6 text-center dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
          <p className="text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
            Transcribing your recording — this can take a few minutes for longer recordings.
          </p>
        </div>
      )}

      {recording.status === "failed" && (
        <div className="rounded-xl border border-error-500 bg-error-50 p-5 dark:border-error-500/30 dark:bg-error-500/15">
          <p className="text-theme-sm text-error-600 dark:text-error-400">
            {recording.error_message ?? "Transcription failed unexpectedly."}
          </p>
          <p className="mt-2 text-theme-xs text-error-500 dark:text-error-400/80">
            Delete this recording from the history list and try uploading again.
          </p>
        </div>
      )}

      {(recording.status === "ready_for_review" || recording.status === "analyzing") && (
        <div className="space-y-3 rounded-lg border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
          <h4 className="font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">
            Transcript — review and correct before analysis
          </h4>
          <TextArea
            rows={12}
            value={transcriptDraft}
            onChange={setTranscriptDraft}
            disabled={recording.status === "analyzing"}
          />
          <div className="flex items-center gap-3">
            <Button
              variant="outline"
              size="sm"
              onClick={handleSaveTranscript}
              disabled={isSavingTranscript || recording.status === "analyzing" || transcriptDraft === recording.transcript}
            >
              {isSavingTranscript ? "Saving…" : "Save Changes"}
            </Button>
            <Button size="sm" onClick={handleRunAnalysis} disabled={isRunningAnalysis || recording.status === "analyzing" || !transcriptDraft.trim()}>
              {isRunningAnalysis || recording.status === "analyzing" ? "Analyzing…" : "Run Analysis"}
            </Button>
          </div>
        </div>
      )}

      {recording.status === "completed" && (
        <div className="space-y-4">
          {recording.analysis_summary && (
            <div className="rounded-lg border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
              <h4 className="mb-2 font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">Summary</h4>
              <p className="text-theme-sm text-gray-600 dark:text-obsidian-on-surface-variant">{recording.analysis_summary}</p>
            </div>
          )}

          {(recording.analysis_moments ?? []).map((moment, index) => (
            <div key={index} className="rounded-lg border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
              <div className="flex items-start justify-between gap-3">
                <blockquote className="border-l-2 border-brand-300 pl-3 text-theme-sm text-gray-600 italic dark:border-brand-500/50 dark:text-obsidian-on-surface-variant">
                  &ldquo;{moment.quote}&rdquo;
                </blockquote>
                {typeof moment.score === "number" && (
                  <span className="flex shrink-0 items-center gap-2">
                    <span className="text-2xl font-bold text-brand-800 dark:text-brand-500">{moment.score}</span>
                    <span className="text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">/100</span>
                  </span>
                )}
              </div>
              <p className="mt-3 text-theme-sm text-gray-800 dark:text-obsidian-on-surface">
                <span className="font-medium">Issue: </span>
                {moment.issue}
              </p>
              <p className="mt-1 text-theme-sm text-gray-800 dark:text-obsidian-on-surface">
                <span className="font-medium">Try instead: </span>
                {moment.suggestion}
              </p>
              {typeof moment.better_response_example === "string" && moment.better_response_example.trim() !== "" && (
                <p className="mt-2 rounded-md border border-brand-200 bg-brand-50 p-3 text-theme-sm text-gray-800 dark:border-brand-500/30 dark:bg-brand-500/10 dark:text-obsidian-on-surface">
                  <span className="font-medium text-brand-700 dark:text-brand-500">Contoh jawapan: </span>
                  &ldquo;{moment.better_response_example}&rdquo;
                </p>
              )}
              <p className="mt-1 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">{moment.why}</p>
              {typeof moment.score === "number" && (
                <p className="mt-2 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                  Indicative score out of 100 — a training aid, not an official employee assessment.
                </p>
              )}
            </div>
          ))}

          {recording.transcript && (
            <details className="rounded-lg border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
              <summary className="cursor-pointer font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">
                Full transcript
              </summary>
              <p className="mt-3 whitespace-pre-wrap text-theme-sm text-gray-600 dark:text-obsidian-on-surface-variant">{recording.transcript}</p>
            </details>
          )}
        </div>
      )}
    </div>
  );
}
