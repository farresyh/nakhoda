<?php

namespace App\Services;

use App\Models\KnowledgeAuditLog;
use Illuminate\Database\Eloquent\Model;

/**
 * Single entry point for every knowledge_audit_logs write (docs/adr.md
 * ADR-021 #6, mirroring the existing NotificationService pattern) — so
 * Phase 8's audit UI (AUDIT-8) has one place to reason about, not one per
 * controller action.
 */
class AuditLogService
{
    public function record(string $action, Model $model, array $metadata = []): KnowledgeAuditLog
    {
        return KnowledgeAuditLog::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'auditable_type' => $model->getMorphClass(),
            'auditable_id' => $model->getKey(),
            'metadata' => $metadata,
        ]);
    }
}
