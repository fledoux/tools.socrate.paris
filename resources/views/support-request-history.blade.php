<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mes demandes d’assistance · {{ config('app.name') }}</title>
    @include('partials.color-mode')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css"
          integrity="sha384-yEPZ7jP9S0QKiUQ0m3jjsO4ProIW7wvR9gXkI7JOGa2XVsw53Yke2bsdkBbjmmiX" crossorigin="anonymous">
    @include('partials.font-awesome')
</head>
<body class="bg-body-tertiary">
    @include('partials.navigation')

    <main class="container py-5">
        <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap mb-4">
            <h1 class="h2 mb-0">Mes demandes d’assistance</h1>
            <a class="btn btn-primary" href="{{ route('support-request') }}">Nouvelle demande</a>
        </div>

        @error('support_portal')
            <div class="alert alert-warning" role="alert">{{ $message }}</div>
        @enderror
        @error('support_resolve')
            <div class="alert alert-warning" role="alert">{{ $message }}</div>
        @enderror
        @if (session('support_resolved'))
            <div class="alert alert-success" role="status">{{ session('support_resolved') }}</div>
        @endif

        @if ($error !== null)
            <div class="alert alert-warning" role="alert">{{ $error }}</div>
        @else
            <div class="card overflow-hidden">
                <div class="table-responsive">
                    <table class="table align-middle mb-0" aria-label="Mes demandes d’assistance">
                        <thead class="table-active">
                            <tr>
                                <th scope="col" class="ps-4 py-3">Référence</th>
                                <th scope="col" class="w-100 py-3">Objet</th>
                                <th scope="col" class="py-3">Statut</th>
                                <th scope="col" class="py-3">Date</th>
                                <th scope="col" class="pe-4 py-3"><span class="visually-hidden">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @if ($tickets['open'] === [] && $tickets['closed'] === [])
                                <tr>
                                    <td colspan="5" class="px-4 py-3 text-body-secondary">Vous n’avez aucune demande d’assistance.</td>
                                </tr>
                            @endif

                            @foreach (['open' => 'En cours', 'closed' => 'Terminé'] as $status => $label)
                                @foreach ($tickets[$status] as $ticket)
                                    @php
                                        $stage = $ticket['stage'] ?? $label;
                                        $badgeColor = $status === 'closed' ? 'success' : match (mb_strtolower(trim($stage))) {
                                            'en cours' => 'primary',
                                            'attente', 'en attente' => 'warning',
                                            'urgent' => 'danger',
                                            default => 'secondary',
                                        };
                                    @endphp
                                    <tr>
                                        <td class="ps-4 py-3 text-nowrap text-body-secondary">{{ filled($ticket['reference']) ? '#'.$ticket['reference'] : '—' }}</td>
                                        <th scope="row" class="py-3 fw-semibold text-break">{{ $ticket['subject'] }}</th>
                                        <td class="py-3 text-nowrap"><span class="badge border border-{{ $badgeColor }} text-{{ $badgeColor }}-emphasis">{{ $stage }}</span></td>
                                        <td class="py-3 text-nowrap text-body-secondary">{{ $ticket['date'] ?? '—' }}</td>
                                        <td class="pe-4 py-3 text-nowrap">
                                            <div class="d-flex gap-2 justify-content-end">
                                                <form method="post" action="{{ route('support-request.portal', ['ticket' => $ticket['id']]) }}">
                                                    @csrf
                                                    <button class="btn btn-sm btn-outline-primary" type="submit">
                                                        Voir la demande<span class="visually-hidden"> {{ $ticket['subject'] }}</span>
                                                    </button>
                                                </form>
                                                @if ($status === 'open')
                                                    <form method="post" action="{{ route('support-request.resolve', ['ticket' => $ticket['id']]) }}">
                                                        @csrf
                                                        <button class="btn btn-sm btn-outline-success" type="submit">
                                                            C’est résolu<span class="visually-hidden"> · {{ $ticket['subject'] }}</span>
                                                        </button>
                                                    </form>
                                                @else
                                                    <button class="btn btn-sm btn-outline-success" type="button" disabled>
                                                        C’est résolu<span class="visually-hidden"> · {{ $ticket['subject'] }}</span>
                                                    </button>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </main>
    <script>
        window.addEventListener('pageshow', (event) => {
            if (event.persisted) {
                window.location.reload();
            }
        });
    </script>
</body>
</html>
