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
 * docs/adr.md ADR-068 #5 — self-service forgot-password reset link, separate
 * from AccountCredentialsMail (which carries a plaintext password, not a
 * token URL — different content shape, not just wording).
 */
class ResetPasswordMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public string $token,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            // ADR-065 #4's reasoning applies here too — account-critical
            // content, not a discard-this "noreply" tone.
            from: new Address('accounts@appnakhoda.com', config('app.name')),
            subject: 'Reset your '.config('app.name').' password',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.reset-password',
            with: [
                'resetUrl' => rtrim(config('app.frontend_url'), '/').'/reset-password?token='.$this->token.'&email='.urlencode($this->user->email),
            ],
        );
    }
}
