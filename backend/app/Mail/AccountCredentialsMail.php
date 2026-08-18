<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * docs/adr.md ADR-065 #1/#2/#4 — the single credential-delivery template,
 * shared by account creation (leader via PlatformOrganizationController,
 * agent via AgentController) and admin-mediated password reset (#5/#6): the
 * wording is generic enough to cover both without a separate mailable.
 */
class AccountCredentialsMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public string $temporaryPassword,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            // ADR-065 #4 — "accounts@", not "noreply@": this email carries
            // a password, and "noreply" signals a discard-this tone that's
            // wrong for account-critical content.
            from: new Address('accounts@appnakhoda.com', config('app.name')),
            subject: 'Your '.config('app.name').' account',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.account-credentials',
            with: [
                'loginUrl' => rtrim(config('app.frontend_url'), '/').'/signin',
            ],
        );
    }
}
