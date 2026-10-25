<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\VisibleAcrossSharingGroup;
use App\Models\Scopes\OrganizationScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Version state (current/pending/superseded) is deliberately NOT stored here
 * or on KnowledgeVersion — see pendingVersion() below. current_version_id +
 * status='published' stays the single enforcement mechanism for KNOW-5
 * (docs/adr.md ADR-021 #1), so nothing else is allowed to drift out of sync
 * with it.
 */
#[Fillable(['organization_id', 'title', 'category_id', 'product_id', 'source_document_id', 'status', 'published_at', 'current_version_id', 'created_by'])]
class KnowledgeItem extends Model
{
    use BelongsToOrganization, HasFactory, SoftDeletes, VisibleAcrossSharingGroup;

    /**
     * ADR-094 — published_at is a durable timestamp, not a plain string: source
     * visibility and the lifecycle tests compare it as a date value.
     */
    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(KnowledgeCategory::class, 'category_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function sourceDocument(): BelongsTo
    {
        return $this->belongsTo(SourceDocument::class);
    }

    /**
     * Bypasses OrganizationScope on KnowledgeVersion — a version's
     * organization_id always matches its parent item's (set at creation,
     * never independently reassignable), so the filter is redundant for an
     * item fetched under the caller's own org and actively wrong for one
     * fetched under ADR-030's visibleToOrganization (a sibling-org item's
     * versions would otherwise silently resolve to nothing, since they
     * belong to that other org, not the viewer's).
     */
    public function versions(): HasMany
    {
        return $this->hasMany(KnowledgeVersion::class)->withoutGlobalScope(OrganizationScope::class);
    }

    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(KnowledgeVersion::class, 'current_version_id')->withoutGlobalScope(OrganizationScope::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The latest version that isn't yet current — an edit made to a published
     * item, awaiting explicit publish or discard (ADR-021 #2). Null when
     * there's no such edit in flight, i.e. current_version_id already points
     * at the highest version_number — and always null before the item has
     * ever been published (a fresh draft's one version isn't "pending"
     * anything, there's no live version yet to compare it against).
     */
    public function pendingVersion(): ?KnowledgeVersion
    {
        if (is_null($this->current_version_id)) {
            return null;
        }

        $latest = $this->versions()->orderByDesc('version_number')->first();

        if (! $latest || $latest->id === $this->current_version_id) {
            return null;
        }

        return $latest;
    }

    /**
     * The version whose content a leader should see/edit right now: a
     * pending edit if one is in flight, else the live version, else — for a
     * never-published draft — its one and only version.
     */
    public function latestVersion(): ?KnowledgeVersion
    {
        return $this->versions()->orderByDesc('version_number')->first();
    }

    /**
     * Whether this item has ever had a version go live. Hard delete is only
     * permitted when this is false (ADR-021 #3) — anything that was ever
     * published must be archived instead, to preserve its audit trail.
     */
    public function hasBeenPublished(): bool
    {
        return ! is_null($this->current_version_id);
    }
}
