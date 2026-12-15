<!doctype html>
<html lang="fr">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Mes applications') · {{ config('app.name') }}</title>
    @include('partials.color-mode')
    @include('partials.bootstrap')
    @include('partials.font-awesome')
</head>

<body class="bg-body-tertiary">
    @include('partials.navigation')

    <main class="container py-5">
        @if (session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger" role="alert">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif
        @yield('content')
    </main>
    @include('partials.jquery')
    @stack('scripts')
</body>
</html>
