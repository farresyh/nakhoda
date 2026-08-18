<?php

namespace App\Services;

use App\Mail\AccountCredentialsMail;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * docs/adr.md ADR-065 #1 — single shared service for both account creation
 * (leader via PlatformOrganizationController, agent via AgentController) and
 * admin-mediated password reset (platform admin any user; leader, own-org
 * agent only). Generates a temp password, sets it + the force-change flag on
 * the user, emails it via Plunk (config/mail.php's smtp mailer), and returns
 * the plaintext so the caller can also show it in the confirmation modal —
 * ADR-065 #7's deliberate fail-safe (email + on-screen, not email-only).
 */
class CredentialDeliveryService
{
    public function issueTemporaryPassword(User $user): string
    {
        $temporaryPassword = Str::password(12);

        $user->forceFill([
            'password' => $temporaryPassword,
            'must_change_password' => true,
        ])->save();

        Mail::to($user->email)->send(new AccountCredentialsMail($user, $temporaryPassword));

        return $temporaryPassword;
    }
}
