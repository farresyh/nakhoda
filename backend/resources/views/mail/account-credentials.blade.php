@component('mail::message')
# Your {{ config('app.name') }} account

Hi {{ $user->name }},

An account has been set up for you on {{ config('app.name') }}. Use the credentials below to sign in — you'll be asked to set a new password on first login.

**Email:** {{ $user->email }}
**Temporary password:** {{ $temporaryPassword }}

@component('mail::button', ['url' => $loginUrl])
Sign in
@endcomponent

If you weren't expecting this email, please contact your organization's leader.

Thanks,<br>
{{ config('app.name') }}
@endcomponent
