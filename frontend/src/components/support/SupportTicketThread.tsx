"use client";

import React from "react";
import { Paperclip } from "lucide-react";
import AvatarText from "@/components/ui/avatar/AvatarText";
import { SupportTicketMessage } from "@/lib/api";
import { formatFileSize } from "@/components/support/supportTicketDisplay";

/**
 * docs/adr.md ADR-070 #4 — shared between the org-side and platform-side
 * detail views (identical rendering either way); only which side's fetch
 * function resolves an attachment's download URL differs.
 */
export default function SupportTicketThread({
  messages,
  currentUserId,
  onOpenAttachment,
}: {
  messages: SupportTicketMessage[];
  currentUserId: number;
  onOpenAttachment: (attachmentId: number) => void;
}) {
  if (messages.length === 0) {
    return (
      <p className="rounded-lg border border-gray-200 px-4 py-6 text-center text-theme-sm text-gray-500 dark:border-obsidian-outline-variant dark:text-obsidian-on-surface-variant">
        No messages yet.
      </p>
    );
  }

  return (
    <div className="space-y-4">
      {messages.map((message) => {
        const isMine = message.author?.id === currentUserId;
        return (
          <div key={message.id} className={`flex gap-3 ${isMine ? "flex-row-reverse" : ""}`}>
            <AvatarText name={message.author?.name ?? "?"} className="h-9 w-9 shrink-0" />
            <div className={`max-w-[80%] ${isMine ? "items-end" : "items-start"} flex flex-col gap-1`}>
              <div className={`flex items-baseline gap-2 ${isMine ? "flex-row-reverse" : ""}`}>
                <span className="text-theme-sm font-medium text-gray-800 dark:text-obsidian-on-surface">
                  {message.author?.name ?? "Unknown"}
                  {message.author?.role === "platform_admin" && (
                    <span className="ml-1.5 rounded bg-brand-50 px-1.5 py-0.5 text-theme-xs font-normal text-brand-800 dark:bg-brand-500/10 dark:text-brand-500">
                      Nakhoda Team
                    </span>
                  )}
                </span>
                <span className="text-theme-xs text-gray-400 dark:text-obsidian-outline">
                  {new Date(message.created_at).toLocaleString()}
                </span>
              </div>
              <div
                className={`rounded-lg px-4 py-2.5 text-theme-sm whitespace-pre-wrap ${
                  isMine
                    ? "bg-brand-500 text-brand-950"
                    : "bg-gray-100 text-gray-800 dark:bg-obsidian-surface-container dark:text-obsidian-on-surface"
                }`}
              >
                {message.body}
              </div>
              {message.attachments.length > 0 && (
                <div className="flex flex-wrap gap-2">
                  {message.attachments.map((attachment) => (
                    <button
                      key={attachment.id}
                      onClick={() => onOpenAttachment(attachment.id)}
                      className="flex items-center gap-1.5 rounded-md border border-gray-200 px-2.5 py-1.5 text-theme-xs text-gray-600 hover:bg-gray-50 dark:border-obsidian-outline-variant dark:text-obsidian-on-surface-variant dark:hover:bg-obsidian-surface-container"
                    >
                      <Paperclip className="size-3.5" />
                      <span className="max-w-[160px] truncate">{attachment.filename}</span>
                      <span className="text-gray-400 dark:text-obsidian-outline">{formatFileSize(attachment.size)}</span>
                    </button>
                  ))}
                </div>
              )}
            </div>
          </div>
        );
      })}
    </div>
  );
}
