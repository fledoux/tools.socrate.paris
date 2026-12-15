<!doctype html>
<html lang="fr">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Consommables Xerox · {{ config('app.name') }}</title>
    @include('partials.color-mode')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css"
        integrity="sha384-yEPZ7jP9S0QKiUQ0m3jjsO4ProIW7wvR9gXkI7JOGa2XVsw53Yke2bsdkBbjmmiX" crossorigin="anonymous">
    @include('partials.font-awesome')
</head>

<body class="bg-body-tertiary">
    @include('partials.navigation')

    <main class="container py-5">
        <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap mb-4">
            <h1 class="h2 mb-0">Consommables Xerox</h1>
            <div class="d-flex gap-2 flex-wrap">
                <a class="btn btn-outline-primary" href="{{ route('xerox-order.history') }}">Historique des
                    commandes</a>
                @can('manage-xerox-catalog')
                    <a class="btn btn-outline-primary" href="{{ route('xerox-catalog.index') }}">Gérer le catalogue</a>
                @endcan
            </div>
        </div>

        <div class="row g-4 align-items-start mb-4">
            <section class="col-lg-12" aria-labelledby="catalog-title">
                <div class="card">
                    <div class="card-body p-4">
                        @include('partials.xerox-levels')
                    </div>
                </div>
            </section>
        </div>

        <div class="alert alert-danger mb-4" role="note">
            Merci de passer commande uniquement si vous y êtes habilité. Chaque commande envoyée est enregistrée à votre
            nom dans l’historique.
        </div>

        @if (session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif
        @if (session('cart_status'))
            <div class="alert alert-success" role="status">{{ session('cart_status') }}</div>
        @endif
        @if ($removedUnavailableProducts)
            <div class="alert alert-warning" role="status">Les consommables devenus indisponibles ont été retirés du
                panier.</div>
        @endif

        @if ($errors->any())
            <div class="alert alert-danger" role="alert">
                <ul class="mb-0">
                    @foreach (array_unique($errors->all()) as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="row g-4 align-items-start">
            <section class="col-lg-7" aria-labelledby="catalog-title">
                <div class="card">
                    <div class="card-body p-4">
                        <h2 class="h4 mb-3" id="catalog-title">Choisir un consommable</h2>
                        @if ($products->isEmpty())
                            <p class="mb-0 text-body-secondary">Le catalogue Xerox est vide.</p>
                        @else
                            <form method="post" action="{{ route('xerox-order.cart.add') }}">
                                @csrf
                                <div class="mb-3" id="catalog-filter" hidden>
                                    <label for="catalog-search" class="form-label">Rechercher par nom ou
                                        référence</label>
                                    <input id="catalog-search" class="form-control" type="search" autocomplete="off"
                                        aria-controls="catalog-product">
                                    <div id="catalog-results" class="form-text" role="status"></div>
                                </div>
                                <label for="catalog-product" class="form-label">Consommable</label>
                                <select id="catalog-product" class="form-select mb-3" name="product_id" required>
                                    <option value="">Sélectionner un consommable</option>
                                    @foreach ($products as $product)
                                        <option value="{{ $product->id }}">{{ $product->reference }} —
                                            {{ $product->name }}</option>
                                    @endforeach
                                </select>
                                <button id="catalog-add" class="btn btn-primary" type="submit">
                                    <i class="far fa-cart-plus me-1" aria-hidden="true"></i> Ajouter au panier
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            </section>

            <section class="col-lg-5" aria-labelledby="cart-title">
                <div class="card">
                    <div class="card-body p-4">
                        <h2 class="h4 mb-3" id="cart-title"><i class="far fa-cart-shopping me-2" aria-hidden="true"></i>
                            Mon panier</h2>
                        @if ($cart === [])
                            <p class="mb-0 text-body-secondary">Votre panier est vide.</p>
                        @else
                            <form method="post" action="{{ route('xerox-order.cart.update') }}">
                                @csrf
                                <input type="hidden" name="order_token" value="{{ $orderToken }}">
                                <ul class="list-group list-group-flush mb-3">
                                    @foreach ($cart as $productId => $quantity)
                                        @php($product = $products[$productId])
                                        @php($oldQuantity = old('quantities.' . $productId))
                                        <li
                                            class="list-group-item px-0 d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                            <div>
                                                <span class="fw-semibold">{{ $product->name }}</span>
                                                <small
                                                    class="d-block text-body-secondary">{{ $product->reference }}</small>
                                            </div>
                                            <div class="d-flex align-items-end gap-2">
                                                <div>
                                                    <label for="quantity-{{ $productId }}"
                                                        class="form-label small mb-1">Quantité<span
                                                            class="visually-hidden"> —
                                                            {{ $product->name }}</span></label>
                                                    <input id="quantity-{{ $productId }}"
                                                        class="form-control form-control-sm @error('quantities.' . $productId) is-invalid @enderror"
                                                        type="number" min="1" step="1" required
                                                        name="quantities[{{ $productId }}]"
                                                        value="{{ is_scalar($oldQuantity) ? $oldQuantity : $quantity }}">
                                                </div>
                                                <button class="btn btn-sm btn-outline-secondary" type="submit"
                                                    name="remove" value="{{ $productId }}" formnovalidate>
                                                    Retirer<span class="visually-hidden"> —
                                                        {{ $product->name }}</span>
                                                </button>
                                            </div>
                                        </li>
                                    @endforeach
                                </ul>
                                @unless ($recipientsConfigured)
                                    <p class="text-body-secondary small">L’envoi sera disponible après la configuration des
                                        destinataires.</p>
                                @endunless
                                <div class="d-flex gap-2 flex-wrap">
                                    <button class="btn btn-outline-secondary" type="submit">Mettre à jour</button>
                                    <button class="btn btn-primary" type="submit"
                                        formaction="{{ route('xerox-order.store') }}"
                                        @disabled(!$recipientsConfigured)>Envoyer la commande</button>
                                </div>
                            </form>
                        @endif
                    </div>
                </div>
            </section>
        </div>
    </main>
    @unless ($products->isEmpty())
        <script>
            (() => {
                const search = document.getElementById('catalog-search');
                const menu = document.getElementById('catalog-product');
                const results = document.getElementById('catalog-results');
                const addButton = document.getElementById('catalog-add');
                const placeholder = menu.options[0];
                const normalize = (value) => value.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
                const items = Array.from(menu.options).slice(1).map((option) => ({
                    option,
                    label: normalize(option.textContent),
                }));

                search.addEventListener('input', () => {
                    const terms = normalize(search.value).trim().split(/\s+/).filter(Boolean);
                    const selected = menu.value;
                    const matches = items.filter(({
                        label
                    }) => terms.every((term) => label.includes(term)));

                    menu.replaceChildren(placeholder, ...matches.map(({
                        option
                    }) => option));
                    if (matches.length === 1) {
                        menu.value = matches[0].option.value;
                    } else {
                        menu.value = matches.some(({
                            option
                        }) => option.value === selected) ? selected : '';
                    }

                    addButton.disabled = matches.length === 0;
                    if (terms.length === 0) {
                        results.textContent = '';
                    } else if (matches.length === 0) {
                        results.textContent = 'Aucun consommable trouvé.';
                    } else {
                        results.textContent = matches.length === 1 ? '1 résultat' : `${matches.length} résultats`;
                    }
                });

                document.getElementById('catalog-filter').hidden = false;
            })();
        </script>
    @endunless
</body>

</html>
