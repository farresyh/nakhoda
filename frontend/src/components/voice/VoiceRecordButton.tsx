"use client";

import React, { useEffect, useRef, useState } from "react";
import { Loader2, Mic, Square } from "lucide-react";

// docs/adr.md ADR-040 #1/#11 — batch record→stop→transcribe (no live
// caption), client-enforced 3-minute cap on short clips. This is the single
// reusable component wired into all 4 chat surfaces (On-the-Spot Coach, Full
// Scenario roleplay, Knowledge Assistant, Knowledge Builder) per Decision #3
// — it only ever fills the caller's existing input, never auto-sends.
const MAX_RECORD_SECONDS = 180;

type RecorderState = "idle" | "recording" | "transcribing" | "error";

export default function VoiceRecordButton({
  onTranscribed,
  disabled = false,
}: {
  onTranscribed: (text: string) => void;
  disabled?: boolean;
}) {
  const [state, setState] = useState<RecorderState>("idle");
  const [error, setError] = useState<string | null>(null);
  const mediaRecorderRef = useRef<MediaRecorder | null>(null);
  const chunksRef = useRef<Blob[]>([]);
  const streamRef = useRef<MediaStream | null>(null);
  const stopTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null);

  function releaseStream() {
    streamRef.current?.getTracks().forEach((track) => track.stop());
    streamRef.current = null;
    if (stopTimerRef.current) {
      clearTimeout(stopTimerRef.current);
      stopTimerRef.current = null;
    }
  }

  // Unmount mid-recording (e.g. navigating away) must still release the mic,
  // not leave the browser's recording indicator on.
  useEffect(() => releaseStream, []);

  async function handleStopped() {
    setState("transcribing");
    const mimeType = mediaRecorderRef.current?.mimeType || "audio/webm";
    const blob = new Blob(chunksRef.current, { type: mimeType });
    chunksRef.current = [];

    if (blob.size === 0) {
      setError("No audio was captured — try again.");
      setState("error");
      return;
    }

    const extension = mimeType.includes("mp4") ? "mp4" : mimeType.includes("ogg") ? "ogg" : "webm";
    const form = new FormData();
    form.set("audio", blob, `recording.${extension}`);

    try {
      const res = await fetch("/llm/transcribe", { method: "POST", body: form });
      const data = await res.json().catch(() => null);
      if (!res.ok) {
        throw new Error(data?.message || "Transcription failed. Please try again.");
      }
      onTranscribed(typeof data?.text === "string" ? data.text.trim() : "");
      setState("idle");
    } catch (err) {
      setError(err instanceof Error ? err.message : "Transcription failed. Please try again.");
      setState("error");
    }
  }

  async function startRecording() {
    setError(null);
    try {
      const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
      streamRef.current = stream;
      const recorder = new MediaRecorder(stream);
      chunksRef.current = [];
      recorder.ondataavailable = (event) => {
        if (event.data.size > 0) chunksRef.current.push(event.data);
      };
      recorder.onstop = () => {
        void handleStopped();
      };
      mediaRecorderRef.current = recorder;
      recorder.start();
      setState("recording");
      stopTimerRef.current = setTimeout(() => stopRecording(), MAX_RECORD_SECONDS * 1000);
    } catch {
      setError("Microphone access is required to record a voice message.");
      setState("error");
    }
  }

  function stopRecording() {
    if (stopTimerRef.current) {
      clearTimeout(stopTimerRef.current);
      stopTimerRef.current = null;
    }
    mediaRecorderRef.current?.stop();
    streamRef.current?.getTracks().forEach((track) => track.stop());
    streamRef.current = null;
  }

  function handleClick() {
    if (state === "recording") stopRecording();
    else startRecording();
  }

  const isBusy = state === "transcribing";
  const isRecording = state === "recording";

  return (
    <div className="flex flex-col items-center">
      <button
        type="button"
        aria-label={isRecording ? "Stop recording" : "Record a voice message"}
        onClick={handleClick}
        disabled={disabled || isBusy}
        className={`flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border transition ${
          isRecording
            ? "animate-pulse border-error-500 bg-error-50 text-error-600 dark:border-error-500/50 dark:bg-error-500/15 dark:text-error-400"
            : "border-gray-300 bg-white text-gray-500 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400 dark:hover:bg-white/[0.03]"
        } disabled:cursor-not-allowed disabled:opacity-50`}
      >
        {isBusy ? (
          <Loader2 className="h-4 w-4 animate-spin" />
        ) : isRecording ? (
          <Square className="h-4 w-4" />
        ) : (
          <Mic className="h-4 w-4" />
        )}
      </button>
      {error && <p className="mt-1 max-w-[8rem] text-center text-[11px] text-error-500">{error}</p>}
    </div>
  );
}
