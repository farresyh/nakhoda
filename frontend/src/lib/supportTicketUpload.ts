import {
  ApiError,
  NewSupportTicketAttachment,
  SUPPORT_TICKET_ALLOWED_EXTENSIONS,
  SUPPORT_TICKET_MAX_ATTACHMENT_SIZE,
  presignSupportTicketAttachment,
  uploadSupportTicketAttachmentToR2,
} from "@/lib/api";

/**
 * docs/adr.md ADR-070 #8 — shared between the new-ticket form and the reply
 * box (both send the same shape). Client-side extension/size checks mirror
 * the server's own validation so a bad file is rejected before a wasted
 * presign round-trip, not instead of the server check.
 */
export async function uploadSupportTicketAttachments(files: File[]): Promise<NewSupportTicketAttachment[]> {
  if (files.length > 5) throw new ApiError("You can attach up to 5 files per message.", 422);

  const results: NewSupportTicketAttachment[] = [];
  for (const file of files) {
    const extension = file.name.split(".").pop()?.toLowerCase() ?? "";
    if (!SUPPORT_TICKET_ALLOWED_EXTENSIONS.includes(extension)) {
      throw new ApiError(`"${file.name}" isn't an allowed file type (png, jpg, webp, mp4, pdf).`, 422);
    }
    if (file.size > SUPPORT_TICKET_MAX_ATTACHMENT_SIZE) {
      throw new ApiError(`"${file.name}" is over the 20MB limit.`, 422);
    }

    const { upload_url, headers, object_key } = await presignSupportTicketAttachment(extension);
    await uploadSupportTicketAttachmentToR2(upload_url, headers, file);
    results.push({ object_key, filename: file.name, mime_type: file.type || "application/octet-stream", size: file.size });
  }

  return results;
}
