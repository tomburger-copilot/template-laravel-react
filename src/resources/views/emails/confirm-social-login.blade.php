<!DOCTYPE html>
<html lang="{{ $language }}">
<head><meta charset="utf-8"></head>
<body>
    @if ($language === 'cs')
        <p>Potvrďte přihlášení přes {{ $provider }} pomocí odkazu níže ve stejném prohlížeči, ve kterém jste přihlášení zahájili.</p>
        <p><a href="{{ $confirmationUrl }}">Potvrdit přihlášení</a></p>
        <p>Odkaz platí 15 minut. Pokud jste o přihlášení nežádali, zprávu ignorujte.</p>
    @else
        <p>Confirm your {{ $provider }} sign-in using the link below in the same browser where you started signing in.</p>
        <p><a href="{{ $confirmationUrl }}">Confirm sign-in</a></p>
        <p>This link expires in 15 minutes. If you did not request this sign-in, ignore this email.</p>
    @endif
    <p>{{ $confirmationUrl }}</p>
</body>
</html>
