@component('mail::message')
# {{ $kind === 'invitation' ? 'Set up your account' : 'Reset your password' }}

Hi {{ $user->name }},

@if ($kind === 'invitation')
Your {{ config('app.name') }} account is ready. Use the link below to choose your own password.
@else
A password reset link was requested for your {{ config('app.name') }} account.
@endif

This link works once and expires in {{ $expiresIn }} minutes. If your browser is already signed in and takes you to the dashboard, open the link in a private tab.

@component('mail::button', ['url' => $resetUrl])
{{ $kind === 'invitation' ? 'Set your password' : 'Reset password' }}
@endcomponent

If you weren't expecting this, ignore the email and contact your account administrator. Your password will not change unless you choose a new one.

Thanks,<br>
{{ config('app.name') }}
@endcomponent
