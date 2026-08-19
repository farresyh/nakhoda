<?php

namespace App\Http\Controllers;

use App\Models\SupportTicket;
use App\Models\SupportTicketAttachment;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * docs/adr.md ADR-070. Cross-org — no OrganizationScope bypass needed, same
 * reasoning as PlatformUsageAnalyticsController's own docblock:
 * OrganizationScope::apply() no-ops for a platform_admin's null
 * organization_id, so SupportTicket::query() here naturally spans every org.
 * Status changes are founder-only (#2) — the one write this controller does
 * that SupportTicketController never can.
 */
class PlatformSupportTicketController extends Controller
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function index(Request $request)
    {
        $base = SupportTicket::query();

        $query = (clone $base)->with(['creator:id,name,organization_id', 'creator.organization:id,name'])->orderByDesc('created_at');

        if ($group = $request->query('group')) {
            $query->whereIn('status', $group === 'open' ? SupportTicket::OPEN_STATUSES : SupportTicket::SOLVED_STATUSES);
        }
        if ($category = $request->query('category')) {
            $query->where('category', $category);
        }
        if ($organizationId = $request->query('organization_id')) {
            $query->where('organization_id', $organizationId);
        }
        if ($priority = $request->query('priority')) {
            $query->where('priority', $priority);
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

    public function show(SupportTicket $supportTicket)
    {
        $supportTicket->load([
            'creator:id,name,email,organization_id',
            'creator.organization:id,name',
            'messages.author:id,name,role',
            'messages.attachments',
        ]);

        return response()->json(['support_ticket' => $supportTicket]);
    }

    /**
     * ADR-070 #3 — a founder reply does NOT auto-change status; the founder
     * sets status explicitly via updateStatus() below.
     */
    public function storeMessage(Request $request, SupportTicket $supportTicket)
    {
        $data = $request->validate(['body' => ['required', 'string']]);

        $message = $supportTicket->messages()->create([
            'organization_id' => $supportTicket->organization_id,
            'author_id' => $request->user()->id,
            'body' => $data['body'],
        ]);

        $this->notifications->notify(
            $supportTicket->creator,
            'support_ticket_reply',
            'New reply on your support ticket',
            Str::limit($supportTicket->subject, 120),
            "/support/{$supportTicket->id}",
        );

        return response()->json(['support_ticket_message' => $message->fresh('author:id,name,role')], 201);
    }

    public function downloadAttachment(SupportTicket $supportTicket, SupportTicketAttachment $attachment)
    {
        abort_if($attachment->message->support_ticket_id !== $supportTicket->id, 404);

        $url = Storage::disk('r2')->temporaryUrl($attachment->object_key, now()->addMinutes(10));

        return response()->json(['url' => $url]);
    }

    public function updateStatus(Request $request, SupportTicket $supportTicket)
    {
        $data = $request->validate(['status' => ['required', Rule::in(['open', 'in_progress', 'on_hold', 'solved'])]]);

        $supportTicket->update(['status' => $data['status']]);

        return response()->json(['support_ticket' => $supportTicket->fresh(['creator:id,name'])]);
    }

    /**
     * ADR-070 #7 (corrected) — priority is founder-only, purely a triage/
     * filter tool for the founder's own queue, never submitter-set.
     */
    public function updatePriority(Request $request, SupportTicket $supportTicket)
    {
        $data = $request->validate(['priority' => ['nullable', Rule::in(['low', 'medium', 'high'])]]);

        $supportTicket->update(['priority' => $data['priority'] ?? null]);

        return response()->json(['support_ticket' => $supportTicket->fresh(['creator:id,name'])]);
    }
}
