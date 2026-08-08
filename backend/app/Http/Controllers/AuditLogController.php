<?php

namespace App\Http\Controllers;

use App\Models\KnowledgeAuditLog;
use Illuminate\Http\Request;

/**
 * AUDIT-8 (docs/prd.md §8.14, docs/adr.md ADR-035 #6) — a read-only surface
 * over data every write path has already captured since Phase 2
 * (AuditLogService, ADR-021 #6). Leader-only, no new schema — this is
 * purely a query/UI slice.
 */
class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        // Security Slice 6 LOW finding on the polymorphic auditable() load:
        // reviewed, confirmed safe — morphTo() resolves by exact
        // (auditable_type, auditable_id) pair, so it always loads the one
        // real row that audit log entry pointed at, org-scope or not. The
        // "fragile" flag was about future auditable model types, not a
        // current leak — if one is ever added without BelongsToOrganization,
        // it still can't return another org's row here (no ID collision
        // possible across distinct (type, id) pairs), just worth remembering
        // this list of auditable() targets grows over time.
        $query = KnowledgeAuditLog::query()->with(['user', 'auditable'])->orderByDesc('created_at');

        if ($userId = $request->query('user_id')) {
            $query->where('user_id', $userId);
        }
        if ($action = $request->query('action')) {
            $query->where('action', $action);
        }
        if ($entityType = $request->query('entity_type')) {
            $query->where('auditable_type', $entityType);
        }
        if ($from = $request->query('from')) {
            $query->whereDate('created_at', '>=', $from);
        }
        if ($to = $request->query('to')) {
            $query->whereDate('created_at', '<=', $to);
        }

        $logs = $query->paginate(30)->withQueryString();

        // Distinct filter option lists — computed independent of the
        // current filter (same "counts stay stable while filtering"
        // pattern Unanswered Questions/Answer Feedback's stat cards use),
        // so the dropdowns don't shrink to just what's currently visible.
        // Security Slice 6 LOW finding: these two queries have no explicit
        // ->where('organization_id', ...) — reviewed and confirmed safe,
        // not a gap. KnowledgeAuditLog::query() always applies OrganizationScope
        // (BelongsToOrganization) same as the paginated $logs query above;
        // adding a hand-rolled filter here would duplicate it and violate
        // AGENTS.md's "don't hand-roll the filter, use the trait" rule.
        // Left deliberately as-is — don't "fix" this into an explicit filter.
        $actions = KnowledgeAuditLog::query()->distinct()->orderBy('action')->pluck('action');
        $entityTypes = KnowledgeAuditLog::query()->distinct()->pluck('auditable_type')
            ->map(fn (string $type) => ['value' => $type, 'label' => class_basename($type)])
            ->sortBy('label')
            ->values();

        return response()->json([
            'audit_logs' => $logs,
            'filters' => ['actions' => $actions, 'entity_types' => $entityTypes],
        ]);
    }
}
