<!DOCTYPE html>
<html>
<body>
    <p>Hi,</p>

    <p>You've been invited to create an account on {{ config('app.name') }}. Follow this link to choose your username and password:</p>

    <p><a href="{{ $url }}">{{ $url }}</a></p>

    <p>The link works once, until {{ $invitation->expires_at->format('j F Y') }}. If you weren't expecting this, you can ignore it.</p>
</body>
</html>
