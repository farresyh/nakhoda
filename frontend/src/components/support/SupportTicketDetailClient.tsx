"use client";

import React, { useCallback, useState } from "react";
import { useRouter } from "next/navigation";
import { ArrowLeft, Paperclip, Pencil, X } from "lucide-react";
import Link from "next/link";
import Badge from "@/components/ui/badge/Badge";
import Button from "@/components/ui/button/Button";
import TextArea from "@/components/form/input/TextArea";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import Select from "@/components/form/Select";
import { Modal } from "@/components/ui/modal";
import ConfirmDialog from "@/components/common/ConfirmDialog";
import SupportTicketThread from "@/components/support/SupportTicketThread";
import { CATEGORY_LABEL, PRIORITY_BADGE, PRIORITY_LABEL, STATUS_BADGE, STATUS_LABEL } from "@/components/support/supportTicketDisplay";
import { uploadSupportTicketAttachments } from "@/lib/supportTicketUpload";
import { useAuth } from "@/context/AuthContext";
import {
  ApiError,
  SupportTicketCategory,
  SupportTicketDetail,
  SupportTicketPriority,
  deleteSupportTicket,
  getSupportTicket,
  getSupportTicketAttachmentUrl,
  replySupportTicket,
  updateSupportTicket,
} from "@/lib/api";

export default function SupportTicketDetailClient({ ticketId }: { ticketId: number }) {
  const router = useRouter();
  const { user } = useAuth();
  const [ticket, setTicket] = useState<SupportTicketDetail | null>(null);
  const [isLoading, setIsLoading] = useState(true);
  const [loadError, setLoadError] = useState<string | null>(null);

  const load = useCallback(async () => {
    try {
      setTicket(await getSupportTicket(ticketId));
    } catch (err) {
      setLoadError(err instanceof ApiError ? err.message : "Unable to load this ticket.");
    } finally {
      setIsLoading(false);
    }
  }, [ticketId]);

  React.useEffect(() => {
    load();
  }, [load]);

  const [replyBody, setReplyBody] = useState("");
  const [replyFiles, setReplyFiles] = useState<File[]>([]);
  const [isReplying, setIsReplying] = useState(false);
  const [replyError, setReplyError] = useState<string | null>(null);

  async function handleReply() {
    if (!replyBody.trim()) return;
    setIsReplying(true);
    setReplyError(null);
    try {
      const attachments = replyFiles.length > 0 ? await uploadSupportTicketAttachments(replyFiles) : undefined;
      await replySupportTicket(ticketId, replyBody.trim(), attachments);
      setReplyBody("");
      setReplyFiles([]);
      await load();
    } catch (err) {
      setReplyError(err instanceof ApiError ? err.message : "Unable to send that reply.");
    } finally {
      setIsReplying(false);
    }
  }

  const [isEditOpen, setIsEditOpen] = useState(false);
  const [isDeleteOpen, setIsDeleteOpen] = useState(false);
  const [isDeleting, setIsDeleting] = useState(false);
  const [deleteError, setDeleteError] = useState<string | null>(null);

  async function handleDelete() {
    setIsDeleting(true);
    setDeleteError(null);
    try {
      await deleteSupportTicket(ticketId);
      router.push("/support");
    } catch (err) {
      setDeleteError(err instanceof ApiError ? err.message : "Unable to delete this ticket.");
      setIsDeleting(false);
    }
  }

  async function handleOpenAttachment(attachmentId: number) {
    const url = await getSupportTicketAttachmentUrl(ticketId, attachmentId);
    window.open(url, "_blank", "noopener,noreferrer");
  }

  if (isLoading) {
    return <div className="h-40 animate-pulse rounded-lg border border-gray-200 dark:border-obsidian-outline-variant" />;
  }

  if (loadError || !ticket) {
    return (
      <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
        {loadError ?? "Ticket not found."}
      </div>
    );
  }

  // ADR-070 #5/#6 — creator-only, regardless of leader-oversight visibility.
  const isCreator = ticket.creator?.id === user?.id;

  return (
    <div className="space-y-4">
      <Link href="/support" className="inline-flex items-center gap-1.5 text-theme-sm text-gray-500 hover:text-gray-800 dark:text-obsidian-on-surface-variant dark:hover:text-obsidian-on-surface">
        <ArrowLeft className="size-4" /> Back to Support Tickets
      </Link>

      <div className="rounded-lg border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div>
            <h2 className="text-xl font-semibold text-gray-800 dark:text-obsidian-on-surface">{ticket.subject}</h2>
            <p className="mt-1 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
              #{ticket.id} · Reported by {ticket.creator?.name ?? "—"} · {new Date(ticket.created_at).toLocaleString()}
            </p>
          </div>
          <div className="flex items-center gap-2">
            <Badge size="sm" color={PRIORITY_BADGE[ticket.priority]}>{PRIORITY_LABEL[ticket.priority]}</Badge>
            <Badge size="sm" color={STATUS_BADGE[ticket.status]}>{STATUS_LABEL[ticket.status]}</Badge>
          </div>
        </div>
        <p className="mt-2 text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">{CATEGORY_LABEL[ticket.category]}</p>

        {isCreator && (
          <div className="mt-4 flex items-center gap-3">
            <Button size="sm" variant="outline" startIcon={<Pencil className="size-4" />} onClick={() => setIsEditOpen(true)}>
              Edit
            </Button>
            {ticket.status === "open" && (
              <Button size="sm" variant="outline" onClick={() => setIsDeleteOpen(true)}>
                Delete
              </Button>
            )}
          </div>
        )}
      </div>

      <div className="rounded-lg border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
        <SupportTicketThread messages={ticket.messages} currentUserId={user?.id ?? -1} onOpenAttachment={handleOpenAttachment} />
      </div>

      <div className="rounded-lg border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
        <Label>Reply</Label>
        <TextArea rows={3} value={replyBody} onChange={setReplyBody} placeholder="Add more detail or answer a follow-up question…" />
        <div className="mt-2 flex flex-wrap items-center justify-between gap-3">
          <label className="flex cursor-pointer items-center gap-2 text-theme-xs text-gray-500 hover:text-gray-800 dark:text-obsidian-on-surface-variant dark:hover:text-obsidian-on-surface">
            <Paperclip className="size-4" />
            Attach files
            <input
              type="file"
              multiple
              accept="image/png,image/jpeg,image/webp,video/mp4,application/pdf"
              className="hidden"
              onChange={(e) => setReplyFiles((prev) => [...prev, ...Array.from(e.target.files ?? [])].slice(0, 5))}
            />
          </label>
          <Button size="sm" onClick={handleReply} disabled={isReplying || !replyBody.trim()}>
            {isReplying ? "Sending…" : "Send Reply"}
          </Button>
        </div>
        {replyFiles.length > 0 && (
          <ul className="mt-2 space-y-1">
            {replyFiles.map((file, index) => (
              <li key={index} className="flex items-center justify-between rounded-md bg-gray-50 px-3 py-1.5 text-theme-xs text-gray-600 dark:bg-obsidian-surface-container dark:text-obsidian-on-surface-variant">
                <span className="truncate">{file.name}</span>
                <button onClick={() => setReplyFiles((prev) => prev.filter((_, i) => i !== index))} aria-label={`Remove ${file.name}`}>
                  <X className="size-3.5" />
                </button>
              </li>
            ))}
          </ul>
        )}
        {replyError && <p className="mt-2 text-theme-xs text-error-600 dark:text-error-400">{replyError}</p>}
      </div>

      {isCreator && (
        <EditSupportTicketModal
          isOpen={isEditOpen}
          ticket={ticket}
          onClose={() => setIsEditOpen(false)}
          onSaved={async () => {
            setIsEditOpen(false);
            await load();
          }}
        />
      )}

      <ConfirmDialog
        isOpen={isDeleteOpen}
        title="Delete this ticket?"
        message={deleteError ?? "This can't be undone. Only possible while the ticket is still Open."}
        confirmLabel="Delete"
        isConfirming={isDeleting}
        onConfirm={handleDelete}
        onCancel={() => setIsDeleteOpen(false)}
      />
    </div>
  );
}

function EditSupportTicketModal({
  isOpen,
  ticket,
  onClose,
  onSaved,
}: {
  isOpen: boolean;
  ticket: SupportTicketDetail;
  onClose: () => void;
  onSaved: () => void;
}) {
  const [subject, setSubject] = useState(ticket.subject);
  const [category, setCategory] = useState<SupportTicketCategory>(ticket.category);
  const [priority, setPriority] = useState<SupportTicketPriority>(ticket.priority);
  const [isSaving, setIsSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function handleSave() {
    if (!subject.trim()) return;
    setIsSaving(true);
    setError(null);
    try {
      await updateSupportTicket(ticket.id, { subject: subject.trim(), category, priority });
      onSaved();
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Unable to save changes.");
    } finally {
      setIsSaving(false);
    }
  }

  return (
    <Modal isOpen={isOpen} onClose={onClose} size="md" className="p-6">
      <h4 className="mb-4 text-lg font-medium text-gray-800 dark:text-white/90">Edit Ticket</h4>
      <div className="space-y-4">
        <div>
          <Label>Subject</Label>
          <Input value={subject} onChange={(e) => setSubject(e.target.value)} />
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
        {error && <p className="text-theme-xs text-error-600 dark:text-error-400">{error}</p>}
        <div className="flex justify-end gap-3 pt-1">
          <Button size="sm" variant="outline" onClick={onClose} disabled={isSaving}>
            Cancel
          </Button>
          <Button size="sm" onClick={handleSave} disabled={isSaving || !subject.trim()}>
            {isSaving ? "Saving…" : "Save"}
          </Button>
        </div>
      </div>
    </Modal>
  );
}
