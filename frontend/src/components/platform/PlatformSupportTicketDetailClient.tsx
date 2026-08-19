"use client";

import React, { useCallback, useState } from "react";
import Link from "next/link";
import { ArrowLeft } from "lucide-react";
import Button from "@/components/ui/button/Button";
import TextArea from "@/components/form/input/TextArea";
import Label from "@/components/form/Label";
import Select from "@/components/form/Select";
import SupportTicketThread from "@/components/support/SupportTicketThread";
import { CATEGORY_LABEL, PRIORITY_LABEL, STATUS_LABEL } from "@/components/support/supportTicketDisplay";
import { useAuth } from "@/context/AuthContext";
import {
  ApiError,
  SupportTicketDetail,
  SupportTicketPriority,
  SupportTicketStatus,
  getPlatformSupportTicket,
  getPlatformSupportTicketAttachmentUrl,
  replyPlatformSupportTicket,
  updateSupportTicketPriority,
  updateSupportTicketStatus,
} from "@/lib/api";

const PRIORITY_OPTIONS = [
  { value: "unset", label: "Unset" },
  ...(Object.keys(PRIORITY_LABEL) as SupportTicketPriority[]).map((value) => ({ value, label: PRIORITY_LABEL[value] })),
];

/**
 * docs/adr.md ADR-070 #2/#3 — the one place status actually changes. A
 * founder reply never auto-touches status (unlike an org-side reply on a
 * solved ticket, which auto-reopens) — status here is always an explicit
 * dropdown action.
 */
export default function PlatformSupportTicketDetailClient({ ticketId }: { ticketId: number }) {
  const { user } = useAuth();
  const [ticket, setTicket] = useState<SupportTicketDetail | null>(null);
  const [isLoading, setIsLoading] = useState(true);
  const [loadError, setLoadError] = useState<string | null>(null);

  const load = useCallback(async () => {
    try {
      setTicket(await getPlatformSupportTicket(ticketId));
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
  const [isReplying, setIsReplying] = useState(false);
  const [replyError, setReplyError] = useState<string | null>(null);

  async function handleReply() {
    if (!replyBody.trim()) return;
    setIsReplying(true);
    setReplyError(null);
    try {
      await replyPlatformSupportTicket(ticketId, replyBody.trim());
      setReplyBody("");
      await load();
    } catch (err) {
      setReplyError(err instanceof ApiError ? err.message : "Unable to send that reply.");
    } finally {
      setIsReplying(false);
    }
  }

  const [isUpdatingStatus, setIsUpdatingStatus] = useState(false);

  async function handleStatusChange(status: string) {
    setIsUpdatingStatus(true);
    try {
      const updated = await updateSupportTicketStatus(ticketId, status as SupportTicketStatus);
      setTicket((prev) => (prev ? { ...prev, status: updated.status } : prev));
    } finally {
      setIsUpdatingStatus(false);
    }
  }

  const [isUpdatingPriority, setIsUpdatingPriority] = useState(false);

  async function handlePriorityChange(value: string) {
    setIsUpdatingPriority(true);
    try {
      const updated = await updateSupportTicketPriority(ticketId, value === "unset" ? null : (value as SupportTicketPriority));
      setTicket((prev) => (prev ? { ...prev, priority: updated.priority } : prev));
    } finally {
      setIsUpdatingPriority(false);
    }
  }

  async function handleOpenAttachment(attachmentId: number) {
    const url = await getPlatformSupportTicketAttachmentUrl(ticketId, attachmentId);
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

  return (
    <div className="space-y-4">
      <Link href="/platform/support-tickets" className="inline-flex items-center gap-1.5 text-theme-sm text-gray-500 hover:text-gray-800 dark:text-obsidian-on-surface-variant dark:hover:text-obsidian-on-surface">
        <ArrowLeft className="size-4" /> Back to Support Tickets
      </Link>

      <div className="rounded-lg border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
        <div>
          <h2 className="text-xl font-semibold text-gray-800 dark:text-obsidian-on-surface">{ticket.subject}</h2>
          <p className="mt-1 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
            #{ticket.id} · {ticket.creator?.organization?.name ?? "—"} · {ticket.creator?.name ?? "—"} ({ticket.creator?.email ?? "—"}) ·{" "}
            {new Date(ticket.created_at).toLocaleString()}
          </p>
        </div>
        <p className="mt-2 text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">{CATEGORY_LABEL[ticket.category]}</p>

        <div className="mt-4 flex flex-wrap gap-4">
          <div className="w-52">
            <Label>Status</Label>
            <Select
              options={(Object.keys(STATUS_LABEL) as SupportTicketStatus[]).map((value) => ({ value, label: STATUS_LABEL[value] }))}
              defaultValue={ticket.status}
              onChange={handleStatusChange}
              className={isUpdatingStatus ? "opacity-50" : ""}
            />
          </div>
          <div className="w-52">
            <Label>Priority</Label>
            <Select
              options={PRIORITY_OPTIONS}
              defaultValue={ticket.priority ?? "unset"}
              onChange={handlePriorityChange}
              className={isUpdatingPriority ? "opacity-50" : ""}
            />
          </div>
        </div>
      </div>

      <div className="rounded-lg border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
        <SupportTicketThread messages={ticket.messages} currentUserId={user?.id ?? -1} onOpenAttachment={handleOpenAttachment} />
      </div>

      <div className="rounded-lg border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
        <Label>Reply</Label>
        <TextArea rows={3} value={replyBody} onChange={setReplyBody} placeholder="Reply to the reporter…" />
        <div className="mt-2 flex justify-end">
          <Button size="sm" onClick={handleReply} disabled={isReplying || !replyBody.trim()}>
            {isReplying ? "Sending…" : "Send Reply"}
          </Button>
        </div>
        {replyError && <p className="mt-2 text-theme-xs text-error-600 dark:text-error-400">{replyError}</p>}
      </div>
    </div>
  );
}
