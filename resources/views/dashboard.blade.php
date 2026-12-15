<!doctype html>
<html lang="fr">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tableau de bord · {{ config('app.name') }}</title>
    @include('partials.color-mode')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css"
        integrity="sha384-yEPZ7jP9S0QKiUQ0m3jjsO4ProIW7wvR9gXkI7JOGa2XVsw53Yke2bsdkBbjmmiX" crossorigin="anonymous">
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
        <div class="row g-4">
            <div class="col-md-6 col-lg-4">
                <section class="card">
                    <div class="card-body p-4">
                        <h2 class="h5 d-flex align-items-center gap-2">
                            <img src="https://ssl.gstatic.com/ui/v1/icons/mail/rfr/gmail.ico" width="20"
                                height="20" alt="">
                            Signature Gmail
                        </h2>
                        <p class="text-body-secondary">Créez et configurez votre signature électronique professionnelle.
                        </p>
                        <a class="btn btn-success" href="{{ route('gmail-signatures') }}">Configurer ma signature</a>
                    </div>
                </section>
            </div>
            @can('manage-xerox-orders')
                <div class="col-md-6 col-lg-4">
                    <section class="card">
                        <div class="card-body p-4">
                            <h2 class="h5"><i class="far fa-print me-2" aria-hidden="true"></i> Consommables Xerox</h2>
                            <p class="text-body-secondary">Consultez les commandes de consommables pour l’imprimante Xerox.
                            </p>
                            <div class="d-flex flex-wrap gap-2">
                                <a class="btn btn-primary" href="{{ route('xerox-order') }}">Commander</a>
                                <a class="btn btn-outline-primary" href="{{ route('xerox-order.history') }}">Historique</a>
                            </div>
                        </div>
                    </section>
                </div>
            @endcan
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
                <div class="col-12">
                    <section class="card">
                        <div class="card-body p-4">
                            <h2 class="h5 mb-3"><i class="far fa-print me-2" aria-hidden="true"></i> Niveaux des
                                consommables Xerox</h2>
                            @include('partials.xerox-levels')
                        </div>
                    </section>
                </div>
            @endif
        </div>
    </main>
</body>

</html>
