<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Connexion · {{ config('app.name') }}</title>
    @include('partials.color-mode')
    @include('partials.bootstrap')
    @include('partials.font-awesome')
</head>
<body class="d-flex align-items-center min-vh-100 px-3 py-4 bg-body-tertiary">
    <main class="card w-100 m-auto p-4" style="max-width: 360px">
        <h1 class="h3 mb-3 fw-normal d-flex align-items-center gap-2">
            <img src="https://www.gstatic.com/firebasejs/ui/2.0.0/images/auth/google.svg" width="22" height="22" alt="">
            Connexion
        </h1>

        @error('google')
            <p class="alert alert-danger" role="alert">{{ $message }}</p>
        @enderror

        @auth
            <a class="btn btn-primary w-100 py-2" href="{{ route('dashboard') }}"><i class="far fa-house me-1" aria-hidden="true"></i> Ouvrir le tableau de bord</a>
        @else
            <p class="text-body-secondary mb-3">Utilisez votre compte Google professionnel pour accéder au portail interne.</p>
            <a class="btn btn-primary w-100 py-2" href="{{ route('google.redirect') }}">Se connecter avec Google</a>
        @endauth
    </main>
</body>
</html>
