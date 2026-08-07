<?php

namespace App\Console\Commands;

use App\Models\AnswerFeedback;
use App\Models\Conversation;
use App\Models\KnowledgeCategory;
use App\Models\KnowledgeChunk;
use App\Models\KnowledgeItem;
use App\Models\KnowledgeSharingGroup;
use App\Models\KnowledgeVersion;
use App\Models\Message;
use App\Models\MessageSource;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\Product;
use App\Models\RoleplayMessage;
use App\Models\RoleplayScenario;
use App\Models\RoleplaySession;
use App\Models\UnansweredQuestion;
use Illuminate\Console\Command;

/**
 * Undoes SeedDemoPresentation (and anything asked/typed against it since) so
 * `demo:seed` can be re-run clean. Deletes organizations 'warisan-utara'/
 * 'warisan-selatan' entirely (every child table cascadeOnDeletes on
 * organization_id — confirmed across every relevant migration), and for the
 * original 'demo-insurance' org (kept — it predates this seeder and its
 * users/logins are the ones already handed out) deletes only the content
 * rows this seeder family added, never the organization or its users.
 */
class ResetDemoPresentation extends Command
{
    protected $signature = 'demo:reset';

    protected $description = 'Delete all cross-org demo/presentation data seeded by demo:seed, keeping the original demo-insurance org and its users';

    public function handle(): int
    {
        $orgA = Organization::where('code', 'demo-insurance')->first();
        if (! $orgA) {
            $this->error('Expected the demo-insurance org to exist — nothing to reset against.');

            return self::FAILURE;
        }

        $this->info('Deleting demo-insurance org\'s added content (org itself + its users are kept)...');
        $this->wipeOrgContent($orgA->id);

        $this->info('Deleting sibling organizations (warisan-utara, warisan-selatan) entirely...');
        Organization::whereIn('code', ['warisan-utara', 'warisan-selatan'])->delete();

        $this->info('Deleting the sharing group (nulls out demo-insurance\'s knowledge_sharing_group_id automatically)...');
        KnowledgeSharingGroup::where('name', 'Warisan Insurance Group')->delete();

        $this->info('Done. Run php artisan demo:seed to rebuild.');

        return self::SUCCESS;
    }

    private function wipeOrgContent(int $organizationId): void
    {
        AnswerFeedback::withoutGlobalScopes()->where('organization_id', $organizationId)->delete();
        MessageSource::withoutGlobalScopes()->where('organization_id', $organizationId)->delete();
        Message::withoutGlobalScopes()->where('organization_id', $organizationId)->delete();
        Conversation::withoutGlobalScopes()->where('organization_id', $organizationId)->delete();
        UnansweredQuestion::withoutGlobalScopes()->where('organization_id', $organizationId)->delete();
        Notification::withoutGlobalScopes()->where('organization_id', $organizationId)->delete();
        RoleplayMessage::withoutGlobalScopes()->where('organization_id', $organizationId)->delete();
        RoleplaySession::withoutGlobalScopes()->where('organization_id', $organizationId)->delete();
        RoleplayScenario::withoutGlobalScopes()->where('organization_id', $organizationId)->delete();
        KnowledgeChunk::withoutGlobalScopes()->where('organization_id', $organizationId)->delete();
        KnowledgeVersion::withoutGlobalScopes()->where('organization_id', $organizationId)->delete();
        KnowledgeItem::withoutGlobalScopes()->where('organization_id', $organizationId)->forceDelete();
        Product::withoutGlobalScopes()->where('organization_id', $organizationId)->delete();
        KnowledgeCategory::withoutGlobalScopes()->where('organization_id', $organizationId)->delete();
    }
}
