<?php

namespace App\Http\Controllers;

use App\Models\SupportTicket;
use App\Models\SupportTicketAttachment;
use App\Models\SupportTicketMessage;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * docs/adr.md ADR-070. Agent+leader accessible (bare route group, not
 * /leader/*) — #1's visibility split (agent=own tickets only,
 * leader=org-wide) is enforced inside each method, not by route middleware,
 * same pattern RecordingAnalysisController/ConversationController use for
 * ownership. Status is founder-controlled only (#2) — no update-status
 * method here, that lives on PlatformSupportTicketController.
 */
class SupportTicketController extends Controller
{
    private const ALLOWED_ATTACHMENT_EXTENSIONS = ['png', 'jpg', 'jpeg', 'webp', 'mp4', 'pdf'];

    private const MAX_ATTACHMENT_SIZE = 20 * 1024 * 1024; // 20MB, ADR-070 #8

    public function __construct(private readonly NotificationService $notifications) {}

    public function index(Request $request)
    {
        $base = SupportTicket::query();
        if ($request->user()->isAgent()) {
            $base->where('created_by', $request->user()->id);
        }

        $query = (clone $base)->with('creator:id,name')->orderByDesc('created_at');

        if ($group = $request->query('group')) {
            $query->whereIn('status', $group === 'open' ? SupportTicket::OPEN_STATUSES : SupportTicket::SOLVED_STATUSES);
        }

        return response()->json([
            'support_tickets' => $query->paginate(20),
            'counts' => [
                'total' => (clone $base)->count(),
                'open' => (clone $base)->whereIn('status', SupportTicket::OPEN_STATUSES)->count(),
                'solved' => (clone $base)->whereIn('status', SupportTicket::SOLVED_STATUSES)->count(),
            ],
        ]);
    }

    public function show(Request $request, SupportTicket $supportTicket)
    {
        $this->authorizeView($request, $supportTicket);

        $supportTicket->load(['creator:id,name', 'messages.author:id,name,role', 'messages.attachments']);

        return response()->json(['support_ticket' => $supportTicket]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'category' => ['nullable', Rule::in(['bug', 'feature_request', 'other'])],
            'body' => ['required', 'string'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*.object_key' => ['required', 'string', 'starts_with:support-tickets/'],
            'attachments.*.filename' => ['required', 'string', 'max:255'],
            'attachments.*.mime_type' => ['required', 'string', 'max:100'],
            'attachments.*.size' => ['required', 'integer', 'min:1', 'max:'.self::MAX_ATTACHMENT_SIZE],
        ]);

        $this->assertOwnedAttachmentKeys($request, $data['attachments'] ?? []);

        // ADR-070 #7 (corrected) — priority is a platform_admin-only
        // triage/filter tool, never submitter-set. Starts unset (null).
        $ticket = SupportTicket::create([
            'created_by' => $request->user()->id,
            'subject' => $data['subject'],
            'category' => $data['category'] ?? 'other',
        ]);

        $this->createMessage($ticket, $request->user()->id, $data['body'], $data['attachments'] ?? []);

        $this->notifications->notifyPlatformAdmins(
            'support_ticket_created',
            'New support ticket',
            Str::limit($data['subject'], 120),
            "/platform/support-tickets/{$ticket->id}",
        );

        return response()->json([
            'support_ticket' => $ticket->fresh(['creator:id,name', 'messages.author:id,name,role', 'messages.attachments']),
        ], 201);
    }

    /**
     * ADR-070 #5 — metadata only, creator-only, any status. No touching
     * `status` (founder-only, #2) or `priority` (founder-only, #7) here.
     */
    public function update(Request $request, SupportTicket $supportTicket)
    {
        abort_if($supportTicket->created_by !== $request->user()->id, 403, 'Not your ticket.');

        $data = $request->validate([
            'subject' => ['sometimes', 'string', 'max:255'],
            'category' => ['sometimes', Rule::in(['bug', 'feature_request', 'other'])],
        ]);

        $supportTicket->update($data);

        return response()->json(['support_ticket' => $supportTicket->fresh(['creator:id,name'])]);
    }

    /**
     * ADR-070 #6 — creator-only, and only while status=open (before the
     * founder has acted on it) — preserves resolution history once work has
     * actually started.
     */
    public function destroy(Request $request, SupportTicket $supportTicket)
    {
        abort_if($supportTicket->created_by !== $request->user()->id, 403, 'Not your ticket.');
        abort_unless($supportTicket->status === 'open', 422, 'This ticket already has activity from the platform team and can no longer be deleted.');

        foreach (SupportTicketAttachment::whereIn('support_ticket_message_id', $supportTicket->messages()->pluck('id'))->get() as $attachment) {
            try {
                if (! Storage::disk('r2')->delete($attachment->object_key)) {
                    Log::warning('support_ticket.attachment_delete_failed', [
                        'support_ticket_id' => $supportTicket->id,
                        'object_key' => $attachment->object_key,
                    ]);
                }
            } catch (Throwable $e) {
                Log::warning('support_ticket.attachment_delete_failed', [
                    'support_ticket_id' => $supportTicket->id,
                    'object_key' => $attachment->object_key,
                    'exception_class' => $e::class,
                ]);
            }
        }

        $supportTicket->delete();

        return response()->json(status: 204);
    }

    /**
     * ADR-070 #1/#3 — leader can reply on an agent's ticket (oversight
     * extends to participating in the conversation, not to edit/delete).
     * Auto-reopens a solved ticket, matching #3's reasoning: a reply after
     * solved means something isn't actually settled.
     */
    public function storeMessage(Request $request, SupportTicket $supportTicket)
    {
        $this->authorizeView($request, $supportTicket);

        $data = $request->validate([
            'body' => ['required', 'string'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*.object_key' => ['required', 'string', 'starts_with:support-tickets/'],
            'attachments.*.filename' => ['required', 'string', 'max:255'],
            'attachments.*.mime_type' => ['required', 'string', 'max:100'],
            'attachments.*.size' => ['required', 'integer', 'min:1', 'max:'.self::MAX_ATTACHMENT_SIZE],
        ]);

        $this->assertOwnedAttachmentKeys($request, $data['attachments'] ?? []);

        $message = $this->createMessage($supportTicket, $request->user()->id, $data['body'], $data['attachments'] ?? []);

        if ($supportTicket->status === 'solved') {
            $supportTicket->update(['status' => 'open']);
        }

        $this->notifications->notifyPlatformAdmins(
            'support_ticket_reply',
            'New reply on a support ticket',
            Str::limit($supportTicket->subject, 120),
            "/platform/support-tickets/{$supportTicket->id}",
        );

        return response()->json(['support_ticket_message' => $message->fresh(['author:id,name,role', 'attachments'])], 201);
    }

    /**
     * ADR-070 #8 — object_key generated here (not client-supplied), scoped
     * to the requesting user's own org/user prefix, same pattern as
     * RecordingAnalysisController::presignUpload(). Extension allowlist is
     * the first real type restriction on this R2-presign pattern.
     */
    public function presignAttachment(Request $request)
    {
        $data = $request->validate([
            'extension' => ['required', 'string', Rule::in(self::ALLOWED_ATTACHMENT_EXTENSIONS)],
        ]);

        $objectKey = sprintf(
            'support-tickets/%d/%d/%s.%s',
            $request->user()->organization_id,
            $request->user()->id,
            Str::uuid(),
            $data['extension']
        );

        $presigned = Storage::disk('r2')->temporaryUploadUrl($objectKey, now()->addMinutes(15));

        return response()->json([
            'upload_url' => $presigned['url'],
            'headers' => $presigned['headers'],
            'object_key' => $objectKey,
        ]);
    }

    /**
     * Same signed-GET-URL pattern as SubscriptionPaymentController::downloadReceipt()
     * — the attachment's own org/user prefix isn't enough on its own, since
     * route-model binding here is by attachment ID, not nested under the
     * object_key's path; the explicit support_ticket_id match is the real check.
     */
    public function downloadAttachment(Request $request, SupportTicket $supportTicket, SupportTicketAttachment $attachment)
    {
        $this->authorizeView($request, $supportTicket);
        abort_if($attachment->message->support_ticket_id !== $supportTicket->id, 404);

        $url = Storage::disk('r2')->temporaryUrl($attachment->object_key, now()->addMinutes(10));

        return response()->json(['url' => $url]);
    }

    /**
     * ADR-070 #1 — agent may only reach their own ticket; leader passes
     * because OrganizationScope already confines route-model binding to
     * their own org (a cross-org ticket 404s before this method runs).
     */
    private function authorizeView(Request $request, SupportTicket $supportTicket): void
    {
        abort_if(
            $request->user()->isAgent() && $supportTicket->created_by !== $request->user()->id,
            403,
            'Not your ticket.'
        );
    }

    /**
     * Defense in depth, same reasoning as RecordingAnalysisController::store()'s
     * expectedPrefix check — the object_key's own org/user prefix (set by
     * presignAttachment) is the real boundary, this just refuses a key
     * visibly scoped to someone else's prefix.
     */
    private function assertOwnedAttachmentKeys(Request $request, array $attachments): void
    {
        $expectedPrefix = sprintf('support-tickets/%d/%d/', $request->user()->organization_id, $request->user()->id);

        foreach ($attachments as $attachment) {
            abort_unless(str_starts_with($attachment['object_key'], $expectedPrefix), 403, 'Invalid attachment reference.');
        }
    }

    private function createMessage(SupportTicket $ticket, int $authorId, string $body, array $attachments): SupportTicketMessage
    {
        $message = SupportTicketMessage::create([
            'support_ticket_id' => $ticket->id,
            'organization_id' => $ticket->organization_id,
            'author_id' => $authorId,
            'body' => $body,
        ]);

        foreach ($attachments as $attachment) {
            $message->attachments()->create($attachment);
        }

        return $message;
    }
}
