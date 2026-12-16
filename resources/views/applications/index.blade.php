@extends('applications.layout')
@section('content')
<div class="d-flex align-items-center gap-2 flex-wrap mb-4">
    <h1 class="h2 me-auto mb-0">Mes applications</h1>
    <form class="col-12 col-lg-4 order-last order-lg-0" role="search" action="https://www.google.com/search" method="get"
          target="_blank" rel="noopener noreferrer">
        <div class="input-group">
            <input class="form-control" type="search" name="q" placeholder="Rechercher sur Google"
                   aria-label="Rechercher sur Google" required>
            <button class="btn btn-outline-primary" type="submit" aria-label="Rechercher sur Google dans un nouvel onglet">
                <i class="far fa-magnifying-glass" aria-hidden="true"></i>
            </button>
        </div>
    </form>
    @can('manage-applications')
        <a class="btn btn-outline-primary" href="{{ route('applications.admin.index') }}">Administration</a>
    @endcan
    <a class="btn btn-success" href="{{ route('applications.create') }}">+ Ajouter une application</a>
</div>
@if ($decisions->isNotEmpty())
    <details class="alert alert-info">
        <summary>Mes propositions · {{ $decisions->first()->name }} — {{ \App\Models\Application::STATES[$decisions->first()->action] }}</summary>
        @foreach ($decisions as $decision)
            <div class="mt-2">{{ $decision->created_at }} · {{ $decision->name }} — {{ \App\Models\Application::STATES[$decision->action] }} {{ $decision->reason }}</div>
        @endforeach
    </details>
@endif
<div class="row g-2 mb-4" id="filters">
    <div class="col-lg-6">
        <input class="form-control" type="search" id="search" aria-label="Rechercher" placeholder="Rechercher par nom, description ou catégorie">
    </div>
    <div class="col-sm-6 col-lg-3">
        <select id="category" class="form-select" aria-label="Catégorie">
            <option value="">Toutes les catégories</option>
            @foreach ($categories as $id => $name)
                <option value="{{ $id }}">{{ $name }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-sm-6 col-lg-3">
        <select id="scope" class="form-select" aria-label="Périmètre">
            <option value="">Tous les périmètres</option>
            @foreach (\App\Models\Application::SCOPES as $key => $label)
                <option value="{{ $key }}">{{ $label }}</option>
            @endforeach
        </select>
    </div>
</div>
<div id="order-error" role="alert" class="alert alert-danger" hidden>Impossible d’enregistrer l’ordre. Rechargez la page.</div>
@foreach (['favorites'=>'Mes favoris','group'=>'Applications du groupe','agency'=>'Applications de mon agence','personal'=>'Mes applications personnelles'] as $key => $title)
    <section class="mb-4">
        <h2 class="h5 mb-3">{{ $title }}</h2>
        <div class="row g-3" id="{{ $key }}">
            @foreach ($sections[$key] as $app)
                <div class="col-md-6 col-xl-4 shortcut" data-id="{{ $app->id }}" data-category="{{ $app->category_id }}" data-scope="{{ $app->visibility }}"
                     draggable="{{ $key === 'favorites' && !$app->forced_favorite ? 'true' : 'false' }}">
                    <article class="card h-100 shadow-sm">
                        <div class="card-body d-flex flex-column">
                            <div class="d-flex gap-2 align-items-center">
                                @php($icon = $app->icon())
                                <span class="rounded bg-primary-subtle text-primary-emphasis px-2 py-1" @if ($icon) hidden @endif>{{ mb_strtoupper(mb_substr($app->name, 0, 1)) }}</span>
                                @if ($icon)
                                    <img width="34" height="34" class="flex-shrink-0 object-fit-contain" src="{{ $icon }}" alt="" referrerpolicy="no-referrer" onerror="this.hidden=true; this.previousElementSibling.hidden=false">
                                @endif
                                <h3 class="h6 text-break mb-0 me-auto">
                                    <a class="link-body-emphasis text-decoration-none" href="{{ $app->url }}" target="_blank" rel="noopener noreferrer">
                                        <span class="searchable">{{ $app->name }}</span> <i class="far fa-arrow-up-right-from-square small" aria-label="Nouvel onglet"></i>
                                    </a>
                                </h3>
                                @if ($app->forced_favorite)
                                    <span class="text-body-secondary p-1" title="Épinglé par l’administration">
                                        <i class="far fa-lock" aria-hidden="true"></i>
                                        <span class="visually-hidden">Épinglé par l’administration</span>
                                    </span>
                                @else
                                    <form method="post" action="{{ route('applications.favorite', $app) }}">
                                        @csrf
                                        <button class="btn fs-4 p-1 {{ $favorites->contains($app->id) ? 'text-warning' : 'text-body-secondary' }}"
                                                aria-label="{{ $favorites->contains($app->id) ? 'Retirer des favoris' : 'Ajouter aux favoris' }}">{{ $favorites->contains($app->id) ? '★' : '☆' }}</button>
                                    </form>
                                @endif
                            </div>
                            <p class="searchable text-body-secondary text-break mt-2 mb-2">{{ $app->description }}</p>
                            @if ($app->details)
                                <details class="mb-2"><summary>Détails</summary><div class="searchable text-break">{{ $app->details }}</div></details>
                            @endif
                            <div class="d-flex flex-wrap gap-2 align-items-center mt-auto small">
                                <span class="badge text-bg-light border">{{ $app::SCOPES[$app->visibility] }}</span>
                                <span class="searchable text-body-secondary">{{ $categories[$app->category_id] }}</span>
                                @foreach ($guides->get($app->id, []) as $guide)
                                    <a class="text-break" href="{{ route('knowledge.show', $guide) }}"><i class="far fa-book-open" aria-hidden="true"></i> {{ $guide->title }}</a>
                                @endforeach
                                @if ($app->documentation)
                                    <a href="{{ $app->documentation }}" target="_blank" rel="noopener noreferrer">Documentation ↗</a>
                                @endif
                                @if ($key === 'favorites' && !$app->forced_favorite)
                                    <div class="ms-auto">
                                        <button class="btn btn-sm btn-outline-secondary" data-move="prev" aria-label="Reculer">←</button>
                                        <button class="btn btn-sm btn-outline-secondary" data-move="next" aria-label="Avancer">→</button>
                                    </div>
                                @elseif ($key === 'personal')
                                    <a class="ms-auto" href="{{ route('applications.edit', $app) }}">Modifier</a>
                                @endif
                            </div>
                            @if ($key === 'personal')
                                <form method="post" class="input-group input-group-sm mt-3" action="{{ route('applications.propose', $app) }}">
                                    @csrf
                                    <select class="form-select" name="target" aria-label="Destinataire">
                                        <option value="group">Au groupe</option>
                                        @foreach ($agencies as $id => $name)
                                            <option value="{{ $id }}">À {{ $name }}</option>
                                        @endforeach
                                    </select>
                                    <button class="btn btn-outline-primary">Proposer</button>
                                </form>
                            @endif
                        </div>
                    </article>
                </div>
            @endforeach
        </div>
        <p class="text-body-secondary small empty" @if ($sections[$key]->isNotEmpty()) hidden @endif>
            {{ $key === 'favorites' && $favorites->isEmpty() ? 'Cliquez sur une étoile pour ajouter un favori.' : 'Aucune application à afficher.' }}
        </p>
    </section>
@endforeach
<p class="text-body-secondary small">Chaque service conserve ses propres règles d’accès.</p>
@endsection
@push('scripts')
<script>
    $('#filters').on('input change', function () {
        const query = $('#search').val().trim().toLocaleLowerCase();
        const category = $('#category').val(), scope = $('#scope').val();
        $('.shortcut').each(function () {
            this.hidden = (category && category !== this.dataset.category)
                || (scope && scope !== this.dataset.scope)
                || !$(this).find('.searchable').text().toLocaleLowerCase().includes(query);
        });
        $('section').each(function () {
            $(this).find('.empty').prop('hidden', $(this).find('.shortcut:not([hidden])').length > 0);
        });
    });

    const list = $('#favorites');
    const movable = '.shortcut[draggable="true"]';
    let dragged, saving = false;
    function saveOrder() {
        saving = true;
        const ids = list.children(movable).map(function () { return this.dataset.id; }).get();
        $.post(@js(route('applications.order')), {ids, _token: @js(csrf_token())})
            .done(() => $('#order-error').prop('hidden', true))
            .fail(() => $('#order-error').prop('hidden', false))
            .always(() => saving = false);
    }
    list.on('dragstart', movable, function (event) {
        dragged = this;
        event.originalEvent.dataTransfer.setData('text/plain', this.dataset.id);
    }).on('dragend', () => dragged = null)
      .on('dragover', movable, event => event.preventDefault())
      .on('drop', movable, function (event) {
        event.preventDefault();
        if (!dragged || dragged === this || saving) return;
        if ($(dragged).index() < $(this).index()) $(this).after(dragged);
        else $(this).before(dragged);
        saveOrder();
    }).on('click', '[data-move]', function () {
        if (saving) return;
        const item = $(this).closest('.shortcut');
        const previous = this.dataset.move === 'prev';
        const neighbor = (previous ? item.prevAll() : item.nextAll()).filter(movable).filter(':visible').first();
        if (!neighbor.length) return;
        if (previous) neighbor.before(item);
        else neighbor.after(item);
        saveOrder();
        this.focus();
    });
</script>
@endpush
