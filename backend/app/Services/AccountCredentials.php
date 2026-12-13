<?php

namespace App\Services;

use App\Mail\ResetPasswordMail;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * ADR-111: the Laravel broker owns token generation, expiry and hashing;
 * the user row serializes issue, consume and manual change for that account.
 */
final class AccountCredentials
{
    public const SESSION_VERSION = 'nakhoda.credential_version';

    /** The password column is non-null; this unshared initial value never authenticates a recipient. */
    public function createPendingUser(array $identity): User
    {
        return DB::transaction(function () use ($identity) {
            $user = User::create([
                ...$identity,
                'password' => Str::random(48),
                'must_change_password' => true,
            ]);
            // Do not inherit a previous account's broker entry for a reused address.
            Password::deleteToken($user);

            return $user;
        });
    }

    /** @return array{kind: string, status: string} */
    public function sendTo(User $user, bool $invitation = false): array
    {
        return $this->deliver($user->id, null, $invitation);
    }

    public function requestRecovery(string $email): void
    {
        // Preserve the broker's minimum timing envelope and generic HTTP
        // response for an absent, inactive, rate-limited or known inbox.
        (new Timebox)->call(fn () => $this->deliver(null, $email, false), 200_000);
    }

    public function redeem(string $email, #[\SensitiveParameter] string $token, #[\SensitiveParameter] string $password): ?User
    {
        return DB::transaction(function () use ($email, $token, $password) {
            $user = User::query()->where('email', $email)->where('status', 'active')->lockForUpdate()->first();
            if ($user === null) {
                return null;
            }

            // Broker validates then consumes the token. Hold the same row
            // lock that issuance uses until both consumption and password
            // replacement commit, including a competing double submit.
            $status = Password::reset(
                ['email' => $user->email, 'token' => $token, 'password' => $password],
                function (User $recipient, #[\SensitiveParameter] string $password) use ($user): void {
                    // A legacy user may know the original temporary password.
                    // It must not become permanent via the recovery form.
                    if ($user->must_change_password && Hash::check($password, $user->password)) {
                        throw ValidationException::withMessages(['password' => 'Choose a password different from your temporary password.']);
                    }
                    $this->replacePassword($user, $password);
                },
            );

            return $status === Password::PASSWORD_RESET ? $user : null;
        });
    }

    public function change(User $user, #[\SensitiveParameter] string $currentPassword, #[\SensitiveParameter] string $newPassword): User
    {
        return DB::transaction(function () use ($user, $currentPassword, $newPassword) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($locked->status !== 'active' || ! Hash::check($currentPassword, $locked->password)) {
                throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
            }

            $this->replacePassword($locked, $newPassword);
            Password::deleteToken($locked);

            return $locked;
        });
    }

    public function updateAgentIdentity(User $agent, array $attributes): User
    {
        return DB::transaction(function () use ($agent, $attributes) {
            $locked = User::query()->lockForUpdate()->findOrFail($agent->id);
            $previous = clone $locked;
            $locked->fill($attributes);
            if ($locked->isDirty('email')) {
                // A broker entry is keyed by address. Do not let a link
                // outlive ownership of the address, including a replacement
                // link for an address that was previously used.
                Password::deleteToken($previous);
                Password::deleteToken($locked);
            }
            $locked->save();

            return $locked;
        });
    }

    private function replacePassword(User $user, #[\SensitiveParameter] string $password): void
    {
        $user->forceFill([
            'password' => $password,
            'must_change_password' => false,
            'credential_version' => $user->credential_version + 1,
        ])->save();
        $user->tokens()->delete();
    }

    /** @return array{kind: string, status: string} */
    private function deliver(?int $userId, ?string $email, bool $invitation): array
    {
        $kind = $invitation ? 'invitation' : 'reset';
        try {
            $mailer = config('mail.default');
            $transport = config("mail.mailers.{$mailer}.transport");
            // The normal log transport (including log fallbacks) must never
            // write a redeemable secret into application logs.
            if (! is_string($transport) || in_array($transport, ['log', 'failover', 'roundrobin'], true)
                || ($transport === 'array' && ! app()->environment('local', 'testing'))) {
                throw new \RuntimeException('A dedicated credential mail transport is required.');
            }

            [$user, $token, $state] = DB::transaction(function () use ($userId, $email) {
                $query = User::query()->where('status', 'active');
                $user = ($userId !== null ? $query->whereKey($userId) : $query->where('email', $email))
                    ->lockForUpdate()->first();

                if ($user === null) {
                    return [null, null, 'unavailable'];
                }

                $broker = Password::broker();
                if ($broker->getRepository()->recentlyCreatedToken($user)) {
                    return [$user, null, 'throttled'];
                }

                return [$user, $broker->createToken($user), 'prepared'];
            });

            if ($userId !== null && $user?->must_change_password) {
                $kind = 'invitation';
            }
            if ($state !== 'prepared') {
                return ['kind' => $kind, 'status' => $state];
            }

            // Transport outside every unit of work in production: a timeout
            // cannot roll back a created org, agent, payment or token. Do
            // not leak the link, recipient, or transport exception in logs.
            Mail::mailer($mailer)->to($user->email)->send(new ResetPasswordMail($user, $token, $kind));

            return ['kind' => $kind, 'status' => 'sent'];
        } catch (Throwable) {
            Log::warning('credentials.delivery_unconfirmed', ['user_id' => $userId, 'kind' => $kind]);

            return ['kind' => $kind, 'status' => 'unavailable'];
        }
    }
}
