@component('mail::message')
# Reset your password

Hi {{ $user->name }},

We received a request to reset the password for your {{ config('app.name') }} account. Click the button below to choose a new one — this link expires in 60 minutes.

@component('mail::button', ['url' => $resetUrl])
Reset password
@endcomponent

If you didn't request this, you can safely ignore this email — your password won't change.

Thanks,<br>
{{ config('app.name') }}
@endcomponent
