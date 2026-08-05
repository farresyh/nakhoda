<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\Organization;
use App\Models\UnansweredQuestion;
use App\Models\User;

/**
 * Single call-site for creating in-app notifications (docs/adr.md ADR-016,
 * ADR-024 #7/#9/#10) — channel-agnostic per NOTI-6, so a future email/SMS
 * channel plugs in here later without touching any caller. In-app row
 * creation only for now.
 */
class NotificationService
{
    public function notify(
        User $recipient,
        string $type,
        string $title,
        ?string $body = null,
        ?string $link = null,
        ?UnansweredQuestion $question = null,
    ): Notification {
        return Notification::create([
            'organization_id' => $recipient->organization_id,
            'user_id' => $recipient->id,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'link' => $link,
            'unanswered_question_id' => $question?->id,
        ]);
    }

    /**
     * ADR-024 #7 — every new unanswered question notifies all org leaders,
     * since there's no assignee yet to target more specifically.
     */
    public function notifyLeaders(
        Organization $organization,
        string $type,
        string $title,
        ?string $body = null,
        ?string $link = null,
        ?UnansweredQuestion $question = null,
    ): void {
        foreach ($organization->leaders as $leader) {
            $this->notify($leader, $type, $title, $body, $link, $question);
        }
    }
}
