<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Catalogue Xerox · {{ config('app.name') }}</title>
    @include('partials.color-mode')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css"
          integrity="sha384-yEPZ7jP9S0QKiUQ0m3jjsO4ProIW7wvR9gXkI7JOGa2XVsw53Yke2bsdkBbjmmiX" crossorigin="anonymous">
    @include('partials.font-awesome')
</head>
<body class="bg-body-tertiary">
    @include('partials.navigation')

    <main class="container py-5">
        <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap mb-4">
            <h1 class="h2 mb-0">{{ $product->exists ? 'Modifier le consommable' : 'Catalogue Xerox' }}</h1>
            <a class="btn btn-outline-primary" href="{{ $product->exists ? route('xerox-catalog.index') : route('xerox-order') }}">
                {{ $product->exists ? 'Retour au catalogue' : 'Voir le formulaire de commande' }}
            </a>
        </div>

        @if (session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif

        <form class="card mb-4" method="post" action="{{ $product->exists ? route('xerox-catalog.update', $product) : route('xerox-catalog.store') }}">
            @csrf
            @if ($product->exists)
                @method('PUT')
            @endif
            <div class="card-body p-4">
                @unless ($product->exists)
                    <h2 class="h5 mb-3">Ajouter un consommable</h2>
                @endunless
                <div class="row g-3">
                    <div class="col-md-4">
                        <label for="reference" class="form-label">Référence</label>
                        <input id="reference" name="reference" class="form-control @error('reference') is-invalid @enderror"
                               value="{{ is_string(old('reference')) ? old('reference') : $product->reference }}"
                               maxlength="100" required @error('reference') aria-describedby="reference-error" @enderror>
                        @error('reference') <div class="invalid-feedback" id="reference-error">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-8">
                        <label for="name" class="form-label">Nom du consommable</label>
                        <input id="name" name="name" class="form-control @error('name') is-invalid @enderror"
                               value="{{ is_string(old('name')) ? old('name') : $product->name }}"
                               maxlength="200" required @error('name') aria-describedby="name-error" @enderror>
                        @error('name') <div class="invalid-feedback" id="name-error">{{ $message }}</div> @enderror
                    </div>
                </div>
                <button class="btn btn-primary mt-3" type="submit">{{ $product->exists ? 'Enregistrer' : 'Ajouter' }}</button>
            </div>
        </form>

        @unless ($product->exists)
            <ul class="list-group">
                @forelse ($products as $item)
                    <li class="list-group-item p-3 d-flex align-items-center justify-content-between gap-3 flex-wrap">
                        <div>
                            <span class="fw-semibold">{{ $item->name }}</span>
                            <small class="d-block text-body-secondary">{{ $item->reference }}</small>
                        </div>
                        <div class="d-flex gap-2">
                            <a class="btn btn-sm btn-outline-primary" href="{{ route('xerox-catalog.edit', $item) }}">Modifier<span class="visually-hidden"> {{ $item->name }}</span></a>
                            <form method="post" action="{{ route('xerox-catalog.destroy', $item) }}"
                                  onsubmit="return confirm('Retirer ce consommable du catalogue Xerox ?')">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger" type="submit">Retirer<span class="visually-hidden"> {{ $item->name }}</span></button>
                            </form>
                        </div>
                    </li>
                @empty
                    <li class="list-group-item p-3 text-body-secondary">Le catalogue est vide.</li>
                @endforelse
            </ul>
        @endunless
    </main>
</body>
</html>
