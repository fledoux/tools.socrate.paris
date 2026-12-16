<!doctype html>
<html lang="fr">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tableau de bord · {{ config('app.name') }}</title>
    @include('partials.color-mode')
    @include('partials.bootstrap')
    @include('partials.font-awesome')
</head>

<body class="bg-body-tertiary">
    @include('partials.navigation')

    <main class="container py-5">
        <h1 class="h2 mb-4">Tableau de bord</h1>
        <div class="alert alert-primary d-flex align-items-center mb-4">
            <i class="far fa-circle-info fs-4 flex-shrink-0 me-2 text-primary" aria-hidden="true"></i>
            <p class="mb-0">Accédez aux outils internes du Groupe Socrate.</p>
        </div>
        <div class="row g-4" id="dashboard-grid">
            <div class="col-md-6 col-lg-4">
                <section class="card">
                    <div class="card-body p-4">
                        <h2 class="h5 d-flex align-items-center gap-2">
                            <img src="{{ asset('assets/img/applications/gmail.svg') }}" width="20"
                                height="20" alt="">
                            Signature Gmail
                        </h2>
                        <p class="text-body-secondary">Créez et configurez votre signature électronique professionnelle.
                        </p>
                        <a class="btn btn-primary" href="{{ route('gmail-signatures') }}">Configurer ma signature</a>
                    </div>
                </section>
            </div>
            @if ($favoriteApplications->isNotEmpty())
                <div class="col-md-6 col-lg-4">
                    <section class="card">
                        <div class="card-body p-4">
                            <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                                <h2 class="h5 mb-0"><i class="far fa-star me-2" aria-hidden="true"></i> Mes favoris</h2>
                                <a class="small" href="{{ route('applications.index') }}#favorites">Gérer</a>
                            </div>
                            <div class="list-group list-group-flush">
                                @foreach ($favoriteApplications as $favorite)
                                    <a class="list-group-item list-group-item-action d-flex align-items-center gap-2 px-1 py-1"
                                       href="{{ $favorite->url }}" target="_blank" rel="noopener noreferrer">
                                        @php($icon = $favorite->icon())
                                        <i class="far fa-link flex-shrink-0 text-body-secondary text-center" style="width: 26px" aria-hidden="true" @if ($icon) hidden @endif></i>
                                        @if ($icon)
                                            <img width="26" height="26" class="flex-shrink-0 object-fit-contain"
                                                 src="{{ $icon }}" alt="" referrerpolicy="no-referrer" onerror="this.hidden=true; this.previousElementSibling.hidden=false">
                                        @endif
                                        <span class="d-flex justify-content-center flex-shrink-0 text-body-secondary" style="width: 1.25em">
                                            @if ($favorite->forced_favorite)
                                                <i class="far fa-lock" title="Épinglé par l’administration" aria-label="Épinglé par l’administration"></i>
                                            @endif
                                        </span>
                                        <span class="fw-medium text-break">{{ $favorite->name }}</span>
                                        <i class="far fa-arrow-up-right-from-square ms-auto small text-body-secondary" aria-hidden="true"></i>
                                        <span class="visually-hidden">Ouvrir dans un nouvel onglet</span>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    </section>
                </div>
            @endif
            <div class="col-md-6 col-lg-4">
                <section class="card">
                    <div class="card-body p-4">
                        <h2 class="h5"><i class="far fa-headset me-2" aria-hidden="true"></i> Assistance
                            informatique</h2>
                        <p class="text-body-secondary">Contactez le support, même si vous n’avez plus accès à votre
                            messagerie.</p>
                        <div class="d-flex flex-wrap gap-2">
                            <a class="btn btn-primary" href="{{ route('support-request') }}">Demander de
                                l’assistance</a>
                            <a class="btn btn-outline-primary" href="{{ route('support-request.history') }}">Mes
                                demandes</a>
                        </div>
                    </div>
                </section>
            </div>
            @if (config('xerox.snmp_host') && config('xerox.snmp_community'))
                <div class="col-md-6 col-lg-4">
                    <section class="card">
                        <div class="card-body p-4">
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                                <h2 class="h5 mb-0"><i class="far fa-print me-2" aria-hidden="true"></i> Imprimante Xerox</h2>
                                <span id="xerox-status" role="status"></span>
                            </div>
                            @include('xerox.levels')
                        </div>
                    </section>
                </div>
            @endif
            @if ($knowledgeAvailable)
                <div class="col-md-6 col-lg-4">
                    <section class="card">
                        <div class="card-body p-4">
                            <h2 class="h5"><i class="far fa-book-open me-2" aria-hidden="true"></i> Connaissances</h2>
                            <p class="text-body-secondary">Retrouvez les ressources documentaires du groupe et organisez vos notes personnelles.</p>
                            <a class="btn btn-primary" href="{{ route('knowledge.index') }}">Base de connaissances</a>
                        </div>
                    </section>
                </div>
            @endif
            @if ($canManageFeatured || $featuredArticles->isNotEmpty())
                @include('knowledge.featured')
            @endif
             <div class="col-md-6 col-lg-4">
                <section class="card">
                    <div class="card-body p-4">
                        <h2 class="h5"><i class="far fa-grid-2 me-2" aria-hidden="true"></i> Mes outils</h2>
                        <p class="text-body-secondary">Retrouvez les outils du groupe, de votre agence et vos favoris.</p>
                        <a class="btn btn-primary" href="{{ route('applications.index') }}">Mes outils</a>
                    </div>
                </section>
            </div>
        </div>
    </main>
    @php($script = public_path('build/dashboard.js'))
    <script type="module" src="{{ asset('build/dashboard.js') }}?v={{ is_file($script) ? filemtime($script) : 0 }}"></script>
</body>

</html>
