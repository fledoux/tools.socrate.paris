<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $article->title }}</title>
    @include('partials.color-mode')
    @include('partials.bootstrap')
    <style>
        @include('knowledge.prose-styles')
        @media print {
            .paper { max-width:none; margin:0; padding:0 !important }
            footer.alert {
                break-inside:avoid; --bs-alert-color:#111; --bs-alert-bg:transparent;
                --bs-alert-border-color:#bbb
            }
        }
    </style>
</head>
<body>
    <main class="paper px-3 py-4" @isset($token) data-view-url="{{ route('shared-article.viewed', $token, false) }}" @endisset>
        <article class="prose">
            <h1>{{ $article->title }}</h1>
            {!! $body !!}
        </article>
        <footer class="alert alert-danger py-2 px-3 mt-2 mb-0 small text-center">
            <p class="fw-bold mb-2">Cette documentation est la propriété du Groupe Socrate. Toute rediffusion est interdite.</p>
            <div>GROUPE SOCRATE · SASU au capital de <span class="text-nowrap">3 000 000 €</span></div>
            <div>Siège social · 91 AVENUE KLEBER, 75016 PARIS</div>
            <div>
                <span class="text-nowrap">933 527 020 RCS Paris</span> ·
                <span class="text-nowrap">SIREN 933 527 020</span> ·
                <span class="text-nowrap">SIRET 933 527 020 00012</span>
            </div>
            <div>TVA intracommunautaire FR79933527020 · <span class="text-nowrap">EUID FR7501.933527020</span></div>
        </footer>
    </main>
    @isset($token)
    <script>
        function recordView() {
            if (document.visibilityState !== 'visible') return;
            document.removeEventListener('visibilitychange', recordView);
            fetch(document.querySelector('main').dataset.viewUrl, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': @json(csrf_token()), 'Accept': 'application/json' },
                keepalive: true
            }).catch(() => {});
        }
        document.addEventListener('visibilitychange', recordView);
        recordView();
    </script>
    @endisset
</body>
</html>
