<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Historique des commandes Xerox · {{ config('app.name') }}</title>
    @include('partials.color-mode')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css"
          integrity="sha384-yEPZ7jP9S0QKiUQ0m3jjsO4ProIW7wvR9gXkI7JOGa2XVsw53Yke2bsdkBbjmmiX" crossorigin="anonymous">
    @include('partials.font-awesome')
</head>
<body class="bg-body-tertiary">
    @include('partials.navigation')

    <main class="container py-5">
        <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap mb-4">
            <h1 class="h2 mb-0">Historique des commandes Xerox</h1>
            @can('manage-xerox-orders')
                <a class="btn btn-outline-primary" href="{{ route('xerox-order') }}">Retour aux consommables</a>
            @else
                <a class="btn btn-outline-primary" href="{{ route('dashboard') }}">Retour au tableau de bord</a>
            @endcan
        </div>

        @if (session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif

        @forelse ($orders as $order)
            @php($orderedAt = ($order->sent_at ?? $order->created_at)->timezone('Europe/Paris'))
            <article class="card mb-3">
                <div class="card-body p-4">
                    <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap mb-3">
                        <div>
                            <h2 class="h5 mb-1">Commande n° {{ $order->id }}</h2>
                            <time class="text-body-secondary" datetime="{{ $orderedAt->toIso8601String() }}">
                                {{ $orderedAt->format('d/m/Y à H:i') }}
                            </time>
                            <span class="d-block text-body-secondary text-break">
                                Commandée par
                                @if (filled($order->requester?->name) && $order->requester->name !== $order->requester_email)
                                    {{ $order->requester->name }} ({{ $order->requester_email }})
                                @else
                                    {{ $order->requester_email }}
                                @endif
                            </span>
                            @if ($order->sent_at === null)
                                <p class="mb-0 mt-1 text-warning-emphasis">Envoi à confirmer</p>
                            @endif
                        </div>
                        @can('manage-xerox-orders')
                            <form method="post" action="{{ route('xerox-order.history.destroy', $order) }}"
                                  onsubmit="return confirm('Supprimer cette commande de l’historique ?')">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger" type="submit">
                                    Supprimer<span class="visually-hidden"> la commande n° {{ $order->id }}</span>
                                </button>
                            </form>
                        @endcan
                    </div>

                    <ul class="list-group list-group-flush">
                        @foreach ($order->lines as $line)
                            <li class="list-group-item px-0 d-flex gap-3 align-items-start">
                                <span class="fw-semibold text-nowrap">{{ $line['quantity'] }} ×</span>
                                <span class="text-break">
                                    {{ $line['name'] }}
                                    <small class="d-block text-body-secondary">{{ $line['reference'] }}</small>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </article>
        @empty
            <p class="text-body-secondary">Aucune commande dans l’historique.</p>
        @endforelse

        {{ $orders->links('pagination::bootstrap-5') }}
    </main>
</body>
</html>
