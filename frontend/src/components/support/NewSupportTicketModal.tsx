"use client";

import React, { useState } from "react";
import { Paperclip, X } from "lucide-react";
import { Modal } from "@/components/ui/modal";
import Button from "@/components/ui/button/Button";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import TextArea from "@/components/form/input/TextArea";
import Select from "@/components/form/Select";
import { ApiError, SupportTicketCategory, SupportTicketPriority, createSupportTicket } from "@/lib/api";
import { uploadSupportTicketAttachments } from "@/lib/supportTicketUpload";
import { CATEGORY_LABEL, PRIORITY_LABEL } from "@/components/support/supportTicketDisplay";

/**
 * docs/adr.md ADR-070 — the create-ticket form. First message IS the
 * ticket's initial body (#4, no separate "description" field), attachments
 * are optional (#8, up to 5/message).
 */
export default function NewSupportTicketModal({
  isOpen,
  onClose,
  onCreated,
}: {
  isOpen: boolean;
  onClose: () => void;
  onCreated: (ticketId: number) => void;
}) {
  const [subject, setSubject] = useState("");
  const [category, setCategory] = useState<SupportTicketCategory>("bug");
  const [priority, setPriority] = useState<SupportTicketPriority>("medium");
  const [body, setBody] = useState("");
  const [files, setFiles] = useState<File[]>([]);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);

  function reset() {
    setSubject("");
    setCategory("bug");
    setPriority("medium");
    setBody("");
    setFiles([]);
    setError(null);
  }

  async function handleSubmit() {
    if (!subject.trim() || !body.trim()) return;
    setIsSubmitting(true);
    setError(null);
    try {
      const attachments = files.length > 0 ? await uploadSupportTicketAttachments(files) : undefined;
      const ticket = await createSupportTicket({ subject: subject.trim(), category, priority, body: body.trim(), attachments });
      reset();
      onCreated(ticket.id);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Unable to submit the ticket. Please try again.");
    } finally {
      setIsSubmitting(false);
    }
  }

  return (
    <Modal
      isOpen={isOpen}
      onClose={() => {
        if (!isSubmitting) {
          reset();
          onClose();
        }
      }}
      size="md"
      className="p-6"
    >
      <h4 className="mb-4 text-lg font-medium text-gray-800 dark:text-white/90">New Support Ticket</h4>
      <div className="space-y-4">
        <div>
          <Label>Subject</Label>
          <Input placeholder="e.g. Chat button isn't responding" value={subject} onChange={(e) => setSubject(e.target.value)} />
        </div>
        <div className="grid grid-cols-2 gap-4">
          <div>
            <Label>Category</Label>
            <Select
              options={(Object.keys(CATEGORY_LABEL) as SupportTicketCategory[]).map((value) => ({ value, label: CATEGORY_LABEL[value] }))}
              defaultValue={category}
              onChange={(value) => setCategory(value as SupportTicketCategory)}
            />
          </div>
          <div>
            <Label>Priority</Label>
            <Select
              options={(Object.keys(PRIORITY_LABEL) as SupportTicketPriority[]).map((value) => ({ value, label: PRIORITY_LABEL[value] }))}
              defaultValue={priority}
              onChange={(value) => setPriority(value as SupportTicketPriority)}
            />
          </div>
        </div>
        <div>
          <Label>What&apos;s going on?</Label>
          <TextArea rows={5} value={body} onChange={setBody} placeholder="Describe the bug or the feature you need — the more detail, the faster we can help." />
        </div>
        <div>
          <Label>Attachments (optional)</Label>
          <label className="flex cursor-pointer items-center gap-2 rounded-lg border border-dashed border-gray-300 px-4 py-3 text-theme-sm text-gray-500 hover:bg-gray-50 dark:border-obsidian-outline-variant dark:text-obsidian-on-surface-variant dark:hover:bg-obsidian-surface-container">
            <Paperclip className="size-4" />
            Attach a screenshot, short video, or PDF (up to 5, 20MB each)
            <input
              type="file"
              multiple
              accept="image/png,image/jpeg,image/webp,video/mp4,application/pdf"
              className="hidden"
              onChange={(e) => setFiles((prev) => [...prev, ...Array.from(e.target.files ?? [])].slice(0, 5))}
            />
          </label>
          {files.length > 0 && (
            <ul className="mt-2 space-y-1">
              {files.map((file, index) => (
                <li key={index} className="flex items-center justify-between rounded-md bg-gray-50 px-3 py-1.5 text-theme-xs text-gray-600 dark:bg-obsidian-surface-container dark:text-obsidian-on-surface-variant">
                  <span className="truncate">{file.name}</span>
                  <button onClick={() => setFiles((prev) => prev.filter((_, i) => i !== index))} aria-label={`Remove ${file.name}`}>
                    <X className="size-3.5" />
                  </button>
                </li>
              ))}
            </ul>
          )}
        </div>

        {error && (
          <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
            {error}
          </div>
        )}

        <div className="flex justify-end gap-3 pt-1">
          <Button size="sm" variant="outline" onClick={onClose} disabled={isSubmitting}>
            Cancel
          </Button>
          <Button size="sm" onClick={handleSubmit} disabled={isSubmitting || !subject.trim() || !body.trim()}>
            {isSubmitting ? "Submitting…" : "Submit Ticket"}
          </Button>
        </div>
      </div>
    </Modal>
  );
}
