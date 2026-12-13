<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\Password;

/** ADR-111: both purposes authorize only setting a password for this account. */
class ResetPasswordMail extends Mailable
{
    public function __construct(
        public User $user,
        #[\SensitiveParameter]
        public string $token,
        public string $kind = 'reset',
    ) {}

    public function envelope(): Envelope
    {
        $subject = $this->kind === 'invitation'
            ? 'Set up your '.config('app.name').' account'
            : 'Reset your '.config('app.name').' password';

        return new Envelope(
            from: new Address('accounts@appnakhoda.com', config('app.name')),
            subject: $subject,
        );
    }

    public function content(): Content
    {
        $query = http_build_query([
            'token' => $this->token,
            'email' => $this->user->email,
        ], '', '&', PHP_QUERY_RFC3986);

        return new Content(
            markdown: 'mail.reset-password',
            with: [
                'resetUrl' => rtrim(config('app.frontend_url'), '/').'/reset-password?'.$query,
                'expiresIn' => (int) config('auth.passwords.'.Password::getDefaultDriver().'.expire', 60),
            ],
        );
    }
}
