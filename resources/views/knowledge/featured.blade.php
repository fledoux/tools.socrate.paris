<div class="col-md-6 col-lg-4">
    <section @class(['card', 'bg-warning-subtle border-warning text-warning-emphasis' => $featuredArticles->isNotEmpty()]) aria-labelledby="featured-title">
        <div class="card-body p-4">
            <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                <h2 class="h5 mb-0" id="featured-title">
                    <i class="far fa-bookmark me-2" aria-hidden="true"></i> Documentation à la une
                </h2>
                @if ($canManageFeatured && $dashboardArticles->isNotEmpty())
                    <button class="btn btn-link p-0" type="button" aria-haspopup="dialog" aria-controls="featured-dialog"
                            aria-label="Gérer la documentation à la une" onclick="document.getElementById('featured-dialog').showModal()">Gérer</button>
                @endif
            </div>
            @if ($canManageFeatured && session('featured_status'))
                <p class="alert alert-success p-2 small mb-2" role="status">{{ session('featured_status') }}</p>
            @endif
            @if ($canManageFeatured && $errors->hasAny(['articles', 'articles.*']))
                <p class="alert alert-danger p-2 small mb-2" role="alert">{{ $errors->first('articles') ?: $errors->first('articles.*') }}</p>
            @endif
            <div class="list-group list-group-flush">
                @forelse ($featuredArticles as $document)
                    <a class="list-group-item list-group-item-action list-group-item-warning d-flex align-items-center gap-2 px-1 py-2"
                       href="{{ route('knowledge.show', $document) }}">
                        <i class="far fa-file-lines" aria-hidden="true"></i>
                        <span class="fw-medium text-break">{{ $document->title }}</span>
                    </a>
                @empty
                    <p class="text-body-secondary mb-0">{{ $dashboardArticles->isEmpty() ? 'Aucune fiche publiée dans l’espace de travail.' : 'Cliquez sur « Gérer » pour choisir les fiches à afficher.' }}</p>
                @endforelse
            </div>
        </div>
    </section>
    @if ($canManageFeatured && $dashboardArticles->isNotEmpty())
        <dialog id="featured-dialog" class="bg-body text-body rounded-3 shadow border p-4" style="width:min(36rem,95vw)"
                aria-labelledby="featured-heading" onclose="this.querySelector('form').reset()">
            <form method="post" action="{{ route('knowledge.featured.update') }}">
                @csrf @method('PUT')
                <h2 class="h5" id="featured-heading">Documentation à la une</h2>
                <p class="text-body-secondary small">Cochez les fiches à afficher sur le tableau de bord. Chaque collaborateur verra uniquement celles auxquelles il a accès.</p>
                <div class="list-group overflow-auto" style="max-height:50vh">
                    @foreach ($dashboardArticles as $document)
                        <label class="list-group-item list-group-item-action d-flex gap-3 align-items-start">
                            <input type="checkbox" class="form-check-input flex-shrink-0" name="articles[]" value="{{ $document->id }}" @checked($document->featured_on_dashboard)>
                            <span class="text-break">
                                {{ $document->title }}
                                @if ($parent = $dashboardArticles->get($document->parent_id))
                                    <small class="d-block text-body-secondary">{{ $parent->title }}</small>
                                @endif
                            </span>
                        </label>
                    @endforeach
                </div>
                <div class="d-flex justify-content-end gap-2 mt-4">
                    <button type="button" class="btn btn-outline-secondary" onclick="this.closest('dialog').close()">Annuler</button>
                    <button type="submit" class="btn btn-primary">Enregistrer</button>
                </div>
            </form>
        </dialog>
    @endif
</div>
