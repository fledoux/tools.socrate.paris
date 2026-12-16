<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Assistance informatique · {{ config('app.name') }}</title>
    @include('partials.color-mode')
    @include('partials.bootstrap')
    @include('partials.font-awesome')
</head>
<body class="bg-body-tertiary">
    @include('partials.navigation')

    <main class="container py-5">
        <div class="row">
            <div class="col-12">
                <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap mb-4">
                    <h1 class="h2 mb-0">Assistance informatique</h1>
                    <a class="btn btn-outline-primary" href="{{ route('support-request.history') }}">Mes demandes</a>
                </div>

                @include('support.form')
            </div>
        </div>
    </main>
</body>
</html>
