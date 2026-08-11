"use client";

import React, { useState } from "react";
import { useRouter } from "next/navigation";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import FileInput from "@/components/form/input/FileInput";
import Button from "@/components/ui/button/Button";
import { ApiError, confirmRecordingUpload, presignRecordingUpload, uploadRecordingToR2 } from "@/lib/api";

// duration_seconds is display-only (Recording Analysis History's duration
// column) — the transcription job reads the R2 object directly and never
// looks at this field, so a timed-out/failed read is safe to fall back to
// null rather than block the upload. Without this timeout, a browser that
// never fires loadedmetadata (observed during ADR-042 testing) would hang
// this step forever with no recovery short of a page refresh.
function readAudioDurationSeconds(file: File): Promise<number | null> {
  return new Promise((resolve) => {
    let settled = false;
    const audio = document.createElement("audio");
    const finish = (value: number | null) => {
      if (settled) return;
      settled = true;
      URL.revokeObjectURL(audio.src);
      resolve(value);
    };
    audio.preload = "metadata";
    audio.onloadedmetadata = () => finish(Number.isFinite(audio.duration) ? Math.round(audio.duration) : null);
    audio.onerror = () => finish(null);
    audio.src = URL.createObjectURL(file);
    setTimeout(() => finish(null), 8000);
  });
}

/**
 * docs/adr.md ADR-040 #2/#5 — the recording itself happens outside this app
 * (the agent's own device, after a real client meeting); this page only
 * handles uploading an already-recorded file. Browser → R2 directly via a
 * presigned URL, never through this app's own server (Vercel's 4.5MB Route
 * Handler cap, confirmed during ADR-040's grilling session, is exactly why).
 */
export default function RecordingAnalysisUploadClient() {
  const router = useRouter();
  const [file, setFile] = useState<File | null>(null);
  const [label, setLabel] = useState("");
  const [isUploading, setIsUploading] = useState(false);
  const [progressLabel, setProgressLabel] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  async function handleSubmit() {
    if (!file) return;
    setIsUploading(true);
    setError(null);

    try {
      const extension = file.name.split(".").pop()?.toLowerCase() || "m4a";

      setProgressLabel("Preparing upload…");
      const { upload_url, headers, object_key } = await presignRecordingUpload(extension);

      setProgressLabel("Uploading…");
      await uploadRecordingToR2(upload_url, headers, file);

      const duration = await readAudioDurationSeconds(file);

      setProgressLabel("Starting transcription…");
      const recording = await confirmRecordingUpload({
        object_key,
        label: label.trim() || null,
        duration_seconds: duration,
      });

      router.push(`/roleplay/recording-analysis/${recording.id}`);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Upload failed. Please try again.");
      setIsUploading(false);
      setProgressLabel(null);
    }
  }

  return (
    <div className="max-w-xl space-y-5 rounded-lg border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
      <p className="text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
        Upload a recording of a real client meeting (up to 90 minutes) to get a moment-by-moment coaching breakdown
        against your sales methodology. The audio is deleted after transcription — only the transcript and report are
        kept, and only you can see them.
      </p>

      <div>
        <Label>Label (optional)</Label>
        <Input
          placeholder="e.g. Lawatan sekolah ABC"
          value={label}
          onChange={(e) => setLabel(e.target.value)}
          disabled={isUploading}
        />
      </div>

      <div>
        <Label>Recording file</Label>
        <FileInput
          className={isUploading ? "pointer-events-none opacity-50" : ""}
          onChange={(e) => setFile(e.target.files?.[0] ?? null)}
        />
        <p className="mt-2 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
          Any common audio format (m4a, mp3, wav, ogg, webm) — whatever your phone&apos;s voice recorder produces.
        </p>
      </div>

      {error && (
        <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
          {error}
        </div>
      )}

      <Button onClick={handleSubmit} disabled={!file || isUploading}>
        {isUploading ? (progressLabel ?? "Uploading…") : "Upload and Transcribe"}
      </Button>
    </div>
  );
}
