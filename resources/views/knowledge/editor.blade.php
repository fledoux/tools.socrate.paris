@php
    $isShared = $draft || ($article?->shared ?? ($canPublish && old('shared', $parent?->shared ?? request()->boolean('shared'))));
    $selectedParent = old('parent_id', $draft ? $draft->parent_id : ($article ? $article->parent_id : $parent?->id));
    $conflict = $draft && $article && ($draft->article_version !== $article->version || $article->archived);
    $restricted = old('audience', $selectedGroups ? 'groups' : 'all') === 'groups';
    $independent = old('ignore_parent_groups', $draft?->ignore_parent_groups ?? $article?->ignore_parent_groups);
@endphp
<form method="post" enctype="multipart/form-data" id="article-form" class="row" data-article="{{ $article?->id }}" action="{{ $article ? route('knowledge.update', $article) : route('knowledge.store') }}">
    @csrf
    @if ($article)
        @method('PUT')
        <input type="hidden" name="version" value="{{ old('version', $draft?->article_version ?? $article->version) }}">
        <input type="hidden" name="original_parent_id" value="{{ old('original_parent_id', $article->parent_id) }}">
    @endif
    <input type="hidden" name="title" id="title" value="{{ old('title', $draft?->title ?? $article?->title) }}">
    <input type="hidden" name="draft_id" value="{{ old('draft_id', $draft?->id) }}">
    <input type="hidden" name="draft_version" value="{{ old('draft_version', $draft?->version) }}">
    <aside class="col-xl-4 order-xl-last" aria-label="Paramètres du document">
        <div id="draft-info" class="alert alert-info mb-3" @unless ($isShared) hidden @endunless>
            <div class="fw-semibold mb-1">
                <i class="far fa-circle-info me-1" aria-hidden="true"></i>
                <span id="draft-status" role="status">{{ $draft ? 'Brouillon enregistré' : 'Brouillon' }}</span>
            </div>
            <p class="mb-0">Vous seul voyez vos modifications avant publication.</p>
        </div>
        @if ($conflict)
            <div class="alert alert-warning" role="alert" id="draft-conflict">L’article publié a changé ou a été archivé. Copiez votre texte avant de supprimer ce brouillon pour repartir de la dernière version.</div>
        @endif
        @if ($canShare)
            <section class="card bg-body-tertiary p-3 mb-3">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <h2 class="h6 fw-semibold mb-0 me-auto">Version publiée</h2>
                    @include('knowledge.sharing')
                </div>
                <div id="share-status" class="alert alert-success small p-2 mt-2 mb-0 text-break" role="status"></div>
                <a class="small mt-2 align-self-start" href="{{ route('knowledge.show', $article) }}#share-history"
                   target="_blank" rel="noopener">Liens et historique des partages ↗</a>
            </section>
        @endif
        <section id="article-options" @class(['card small p-3 mb-4 bg-body-tertiary d-xl-block', 'd-none' => !$errors->any()])>
            <h2 class="h6 mb-3">Préférences de l’article</h2>
            <div class="row g-2 mb-3 align-items-end">
                @if (!$article && !$draft && $canPublish)
                    <label class="col-12">Espace
                        <select class="form-select" id="space" name="shared">
                            <option value="0">Privée</option>
                            <option value="1" @selected($isShared)>Espace de travail</option>
                        </select>
                    </label>
                @elseif (!$article && $draft)
                    <input type="hidden" id="space" value="1" name="shared">
                @else
                    <input type="hidden" id="space" value="{{ (int) $isShared }}">
                @endif
                <label class="col-6">Article parent
                    <select id="parent" class="form-select" name="parent_id">
                        <option value="">À la racine</option>
                        @foreach ($nodes as $node)
                            @if ($node->id !== $article?->id && (!$node->shared || $canPublish))
                                <option data-space="{{ (int) $node->shared }}" value="{{ $node->id }}" @selected($selectedParent == $node->id)>{{ $node->title }}</option>
                            @endif
                        @endforeach
                    </select>
                </label>
                <label class="col-6">Titre du menu <span class="text-body-secondary">(facultatif)</span>
                    <input type="text" name="menu_title" class="form-control" maxlength="60"
                           value="{{ old('menu_title', $draft ? $draft->menu_title : $article?->menu_title) }}"
                           placeholder="Par défaut, le titre de l’article">
                </label>
            </div>
            @if ($canPublish && (!$article || $article->shared))
                <fieldset id="dashboard-preference" class="mb-3" @unless ($isShared) hidden disabled @endunless>
                    <input type="hidden" name="original_featured_on_dashboard" value="{{ old('original_featured_on_dashboard', (int) $article?->featured_on_dashboard) }}">
                    <input type="hidden" name="featured_on_dashboard" value="0">
                    <label class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" name="featured_on_dashboard" value="1" @checked(old('featured_on_dashboard', $draft?->featured_on_dashboard ?? $article?->featured_on_dashboard))>
                        Mettre à la une sur le tableau de bord
                    </label>
                </fieldset>
            @endif
            @if ($canPublish)
                <fieldset id="readers" class="mb-3" @unless ($isShared) hidden disabled @endunless>
                    <legend class="fs-6 fw-semibold">Qui peut lire cet article ?</legend>
                    <label class="form-check mb-2" id="parent-access" @unless ($selectedParent) hidden @endunless>
                        <input type="hidden" name="ignore_parent_groups" value="0">
                        <input class="form-check-input" type="checkbox" id="ignore-parent-groups" name="ignore_parent_groups" value="1" @checked($independent)>
                        Ignorer les groupes du parent
                    </label>
                    <label class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="audience" value="all" @checked(!$restricted)>
                        <span id="all-readers">Tous</span>
                    </label>
                    @if ($readerGroups->isNotEmpty())
                        <label class="form-check form-check-inline">
                            <input class="form-check-input" type="radio" name="audience" value="groups" @checked($restricted)> Certains groupes
                        </label>
                        <fieldset id="reader-groups" class="mt-2" @unless ($restricted) disabled hidden @endunless>
                            <legend class="visually-hidden">Groupes autorisés</legend>
                            @foreach ($readerGroups as $group)
                                <label class="form-check form-check-inline">
                                    <input class="form-check-input" type="checkbox" name="groups[]" value="{{ $group->id }}"
                                           @checked(in_array($group->id, (array) old('groups', $selectedGroups)))>
                                    {{ $group->name }}
                                </label>
                            @endforeach
                        </fieldset>
                    @endif
                    <a class="d-inline-block mt-1" target="_blank" rel="noopener" href="{{ route('groups.index') }}">Gérer les groupes ↗</a>
                </fieldset>
            @endif
            <p class="form-text" id="audience"></p>
            @if ($canPublish && (!$article || $article->shared))
                @include('knowledge.share-permissions')
            @endif
            @if ($applications->isNotEmpty())
                <details class="my-3">
                    <summary>Applications liées</summary>
                    <div class="form-text">Cochez une application pour afficher cet article sur sa fiche et ajouter un raccourci sous l’article.</div>
                    <div class="row row-cols-1 g-2 mt-1">
                        @foreach ($applications as $app)
                            <label class="col" @if ($app->visibility === 'personal') data-personal @endif>
                                <input type="checkbox" name="applications[]" value="{{ $app->id }}"
                                    @checked(in_array($app->id, (array) old('applications', $errors->any() ? [] : $linked)))>
                                {{ $app->name }}
                            </label>
                        @endforeach
                    </div>
                </details>
            @endif
            <button type="submit" form="discard-form" id="discard" class="btn btn-sm btn-outline-danger" @unless ($draft) hidden @endunless>Supprimer le brouillon</button>
        </section>
    </aside>
    @include('knowledge.blocks')
</form>
<form method="post" id="discard-form" @if ($draft) action="{{ route('knowledge.draft.discard', $draft->id) }}" @endif
      onsubmit="return confirm('Supprimer ce brouillon et ses modifications ?')">
    @csrf @method('DELETE')
    <input type="hidden" name="version" value="{{ $draft?->version }}">
</form>
@if ($article)
    <form method="post" id="archive-form" action="{{ route('knowledge.archive', $article) }}"
          onsubmit="return confirm('Archiver cet article ? Vous pourrez le restaurer dans Configuration.')">
        @csrf @method('PATCH')
        <input type="hidden" name="version" value="{{ $article->version }}">
    </form>
@endif
@include('knowledge.link-picker')
@push('scripts')
<script>
    const space = document.getElementById('space');
    const options = document.getElementById('article-options');
    const optionsToggle = document.getElementById('options-toggle');
    function showOptions(show) {
        options.classList.toggle('d-none', !show);
        optionsToggle.setAttribute('aria-expanded', String(show));
    }
    optionsToggle.addEventListener('click', () => showOptions(options.classList.contains('d-none')));
    options.addEventListener('invalid', () => showOptions(true), true);
    const permissions = document.getElementById('share-permissions');
    function parentNode() {
        const id = document.getElementById('parent').value;
        return id ? document.querySelector('#article-tree [data-node="' + id + '"]') : null;
    }
    function updateSharing() {
        if (!permissions) return;
        permissions.hidden = permissions.disabled = space.value !== '1';
        const parent = document.getElementById('parent').selectedOptions[0];
        let allowed = parentNode()?.closest('[data-share-children]')?.dataset.shareChildren === '1';
        for (const row of permissions.querySelectorAll('[data-share-rule]')) {
            const rule = row.querySelector('input[type="hidden"]');
            const current = rule.name === 'external_sharing';
            const inherited = rule.value === 'inherit';
            if (!inherited) allowed = rule.value === 'allow';
            row.querySelector('[role="switch"]').checked = allowed;
            row.querySelector('[data-source]').textContent = !inherited ? '' : !current ? 'Comme cette fiche'
                : parent?.value ? 'Comme « ' + parent.textContent + ' »' : 'Par défaut';
            row.querySelector('button').hidden = inherited || (current && !parent?.value);
        }
    }
    for (const row of options.querySelectorAll('[data-share-rule]')) {
        const rule = row.querySelector('input[type="hidden"]');
        row.querySelector('[role="switch"]').addEventListener('input', event => {
            rule.value = event.target.checked ? 'allow' : 'deny';
            updateSharing();
        });
        row.querySelector('button').addEventListener('click', () => {
            rule.value = 'inherit';
            updateSharing();
            rule.dispatchEvent(new Event('input', { bubbles: true }));
        });
    }
    function updateAudience() {
        const shared = space.value === '1';
        const readers = document.getElementById('readers');
        const groups = document.getElementById('reader-groups');
        const restricted = shared && readers?.querySelector('[value="groups"]')?.checked;
        if (readers) readers.hidden = readers.disabled = !shared;
        if (groups) {
            groups.hidden = groups.disabled = !restricted;
            const missing = restricted && !groups.querySelector('input:checked');
            groups.querySelector('input').setCustomValidity(missing ? 'Sélectionnez au moins un groupe.' : '');
        }
        const parent = document.getElementById('parent').value;
        const independent = document.getElementById('ignore-parent-groups');
        const inherits = shared && parent && !independent?.checked;
        if (readers) {
            document.getElementById('parent-access').hidden = !parent;
            if (!parent) independent.checked = false;
            document.getElementById('all-readers').textContent = inherits ? 'Tous les lecteurs du parent' : 'Tous';
        }
        let description = 'Vous seul pourrez lire cet article.';
        if (shared) {
            if (inherits) {
                description = restricted
                    ? 'Les lecteurs doivent avoir accès au parent et appartenir à au moins un groupe coché.'
                    : 'Cet article reprend les droits de lecture du parent.';
                const inheritedGroups = parentNode()?.dataset.readerGroups;
                if (inheritedGroups) description += ' ' + inheritedGroups + '.';
            } else {
                description = restricted
                    ? 'Les administrateurs et les membres d’au moins un groupe coché pourront lire cet article.'
                    : 'Tous les collaborateurs pourront lire cet article.';
                if (parent) description += ' Le parent conserve ses droits actuels.';
            }
            description += ' Les sous-articles héritent de ce choix par défaut.';
        }
        document.getElementById('audience').textContent = description;
        document.getElementById('save').textContent = !shared ? 'Enregistrer' : restricted ? 'Publier pour les groupes choisis' : 'Publier';
    }
    function updateSpace() {
        const shared = space.value === '1';
        const dashboardPreference = document.getElementById('dashboard-preference');
        if (dashboardPreference) dashboardPreference.hidden = dashboardPreference.disabled = !shared;
        document.querySelectorAll('#parent [data-space]').forEach(option => {
            option.hidden = option.disabled = option.dataset.space !== space.value;
            if (option.disabled && option.selected) document.getElementById('parent').value = '';
        });
        document.querySelectorAll('[data-personal]').forEach(label => {
            label.hidden = label.querySelector('input').disabled = shared;
        });
        document.getElementById('save-draft').hidden = !shared;
        document.getElementById('draft-info').hidden = !shared;
        updateAudience();
        updateSharing();
    }
    space.addEventListener('change', updateSpace);
    document.getElementById('readers')?.addEventListener('change', updateAudience);
    document.getElementById('parent').addEventListener('change', updateAudience);
    document.getElementById('parent').addEventListener('change', updateSharing);
    updateSpace();
</script>
@endpush
