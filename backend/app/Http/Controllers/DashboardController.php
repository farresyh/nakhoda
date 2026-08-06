<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\KnowledgeCategory;
use App\Models\KnowledgeItem;
use App\Models\Notification;
use App\Models\RoleplaySession;
use App\Models\UnansweredQuestion;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Phase 7 (docs/prd.md §8.1/§8.13, docs/adr.md ADR-028). Two endpoints, one
 * per role — leaderIndex() backs the Leader Dashboard (DASH-1..4),
 * agentIndex() backs the Agent Home Dashboard (HOME-3..6). Fetch-on-load
 * only (ADR-028 #21) — no polling, the frontend's refresh button just
 * re-calls these.
 */
class DashboardController extends Controller
{
    public function leaderIndex(Request $request)
    {
        $organizationId = $request->user()->organization_id;

        $counts = [
            'active_agents' => User::where('organization_id', $organizationId)
                ->where('role', 'agent')->where('status', 'active')->count(),
            'published_knowledge' => KnowledgeItem::where('status', 'published')->count(),
            'draft_knowledge' => KnowledgeItem::where('status', 'draft')->count(),
            'pending_unanswered_questions' => UnansweredQuestion::whereNull('merged_into_id')
                ->whereIn('status', UnansweredQuestion::PENDING_STATUSES)->count(),
            'total_conversations' => Conversation::count(),
            'completed_roleplay_sessions' => RoleplaySession::where('status', 'ended')->count(),
        ];

        $recentUnansweredQuestions = UnansweredQuestion::whereNull('merged_into_id')
            ->whereIn('status', UnansweredQuestion::PENDING_STATUSES)
            ->with(['agent', 'product', 'category', 'assignedTo'])
            ->latest()
            ->limit(5)
            ->get();

        $recentKnowledgeItems = KnowledgeItem::with('category')
            ->orderByDesc('updated_at')
            ->limit(5)
            ->get();

        // DASH-3 — conversations per day, last 14 days, feeds BarChartOne.
        // DATE()/count(*) grouping is plain ANSI SQL, works identically on
        // pgsql and sqlite (no driver guard needed, unlike the pgvector/
        // pg_trgm cases elsewhere in this codebase).
        $since = now()->subDays(13)->startOfDay();
        $byDay = Conversation::where('organization_id', $organizationId)
            ->where('created_at', '>=', $since)
            ->selectRaw('DATE(created_at) as day, COUNT(*) as count')
            ->groupBy('day')
            ->pluck('count', 'day');

        $conversationsPerDay = collect(range(0, 13))->map(function (int $offset) use ($byDay) {
            $date = now()->subDays(13 - $offset)->format('Y-m-d');

            return ['date' => $date, 'count' => (int) ($byDay[$date] ?? 0)];
        })->values();

        // Category breakdown — a list, not a chart (ADR-028 #16): categorical
        // counts, not a trend over time.
        $categoryBreakdown = UnansweredQuestion::where('organization_id', $organizationId)
            ->whereNull('merged_into_id')
            ->whereNotNull('category_id')
            ->selectRaw('category_id, COUNT(*) as count')
            ->groupBy('category_id')
            ->pluck('count', 'category_id');

        $categories = KnowledgeCategory::whereIn('id', $categoryBreakdown->keys())->pluck('name', 'id');

        $categoryBreakdownList = $categoryBreakdown->map(fn ($count, $categoryId) => [
            'category_id' => (int) $categoryId,
            'category_name' => $categories[$categoryId] ?? 'Uncategorized',
            'count' => $count,
        ])->sortByDesc('count')->values();

        return response()->json([
            'counts' => $counts,
            'recent_unanswered_questions' => $recentUnansweredQuestions,
            'recent_knowledge_items' => $recentKnowledgeItems,
            'conversations_per_day' => $conversationsPerDay,
            'category_breakdown' => $categoryBreakdownList,
        ]);
    }

    public function agentIndex(Request $request)
    {
        $user = $request->user();

        $quickStartPrompts = $user->organization->systemSetting?->quick_start_prompts;

        return response()->json([
            'recent_conversations' => Conversation::where('agent_id', $user->id)
                ->latest()->limit(5)->get(),
            'recent_roleplay_sessions' => RoleplaySession::where('agent_id', $user->id)
                ->latest()->limit(5)->get(),
            'pending_questions_count' => UnansweredQuestion::where('agent_id', $user->id)
                ->whereIn('status', UnansweredQuestion::PENDING_STATUSES)->count(),
            'unread_notifications_count' => Notification::where('user_id', $user->id)
                ->whereNull('read_at')->count(),
            'quick_start_prompts' => $quickStartPrompts,
        ]);
    }
}
