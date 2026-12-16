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
        }
    </style>
</head>
<body>
    <main class="paper px-3 py-4" @isset($token) data-view-url="{{ route('shared-article.viewed', $token, false) }}" @endisset>
        <article class="prose">
            <h1>{{ $article->title }}</h1>
            {!! $body !!}
        </article>
        @include('knowledge.footer')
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
