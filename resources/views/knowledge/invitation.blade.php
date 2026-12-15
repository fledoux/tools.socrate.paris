<!doctype html>
<html lang="fr">
<body style="font-family:Arial,sans-serif;color:#212529">
    <p>{{ $senderEmail }} vous a partagé une fiche en lecture seule.</p>
    <h1 style="font-size:20px">{{ $articleTitle }}</h1>
    <p><a href="{{ $link }}">Consultez la documentation</a></p>
    @if ($expiresAt)
        <p>Ce lien est valable jusqu’au {{ $expiresAt->copy()->timezone('Europe/Paris')->format('d/m/Y à H:i') }} (heure de Paris).</p>
    @else
        <p>Ce lien est valable jusqu’à sa révocation.</p>
    @endif
</body>
</html>
