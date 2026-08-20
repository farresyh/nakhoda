"use client";

import { BookOpen, Users } from "lucide-react";
import { Modal } from "@/components/ui/modal";

export type BuilderMode = "knowledge_builder" | "scenario_builder";

/**
 * docs/adr.md ADR-071 #1/#2 — shown only when starting a brand-new "Teach
 * the Assistant" conversation (no `?conversation=` in the URL). No close
 * button — a mode must be chosen to proceed, there's nothing sensible to
 * fall back to. Mode is locked for the conversation once chosen (ADR-071
 * #2, mirrors `conversations.mode` never changing after creation).
 */
export default function BuilderModeSelectModal({ onSelect }: { onSelect: (mode: BuilderMode) => void }) {
  return (
    <Modal isOpen onClose={() => {}} showCloseButton={false} className="p-6" size="md">
      <h4 className="mb-1 text-lg font-medium text-gray-800 dark:text-white/90">Teach the Assistant</h4>
      <p className="mb-5 text-sm text-gray-500 dark:text-obsidian-on-surface-variant">What do you want to teach it?</p>
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <button
          type="button"
          onClick={() => onSelect("knowledge_builder")}
          className="flex flex-col items-start gap-2 rounded-lg border border-gray-200 p-4 text-left transition hover:border-brand-500 hover:bg-brand-500/5 dark:border-obsidian-outline-variant dark:hover:border-brand-500"
        >
          <BookOpen className="h-5 w-5 text-brand-800 dark:text-brand-500" />
          <span className="font-medium text-gray-800 dark:text-obsidian-on-surface">Add Knowledge</span>
          <span className="text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
            Chat to explain a fact, procedure, or sales talking point — the assistant drafts a knowledge library entry.
          </span>
        </button>
        <button
          type="button"
          onClick={() => onSelect("scenario_builder")}
          className="flex flex-col items-start gap-2 rounded-lg border border-gray-200 p-4 text-left transition hover:border-brand-500 hover:bg-brand-500/5 dark:border-obsidian-outline-variant dark:hover:border-brand-500"
        >
          <Users className="h-5 w-5 text-brand-800 dark:text-brand-500" />
          <span className="font-medium text-gray-800 dark:text-obsidian-on-surface">Build Scenario</span>
          <span className="text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
            Chat to describe a customer situation and difficulty — the assistant drafts a role-play training scenario.
          </span>
        </button>
      </div>
    </Modal>
  );
}
