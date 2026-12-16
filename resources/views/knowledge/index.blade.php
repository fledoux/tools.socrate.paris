<!doctype html>
<html lang="fr">

<head>
    <meta charset="utf-8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Connaissances · {{ config('app.name') }}</title>
    @include('partials.color-mode')
    @include('partials.bootstrap')
    @include('partials.font-awesome')
    <style>
        .workspace { display:grid; grid-template-columns: clamp(19rem,22vw,23rem) minmax(0,1fr); min-height:calc(100vh - 8.5rem) }
        .library { background:var(--bs-tertiary-bg); max-height:100vh; overflow:auto; position:sticky; top:0 }
        .tree-link { color:var(--bs-secondary-color); font-size:.94rem }
        .tree-link:hover { background:var(--bs-secondary-bg); color:var(--bs-body-color) }
        .tree-link[aria-current] { color:var(--bs-emphasis-color); background:var(--bs-primary-bg-subtle) }
        .tree-add, .tree-grip { opacity:0 }
        li > div:is(:hover,:focus-within) > :is(.tree-add,.tree-grip) { opacity:1 }
        @media (hover:none) { .tree-add, .tree-grip { opacity:1 } }
        .tree-grip { cursor:grab; touch-action:none; color:var(--bs-secondary-color) }
        .tree-row { position:relative; border-radius:.4rem }
        #article-tree .btn, .tree-row > span { display:inline-flex; align-items:center; justify-content:center; line-height:1 }
        #article-tree .btn { min-height:2rem }
        .tree-row .tree-link { min-width:0 }
        .tree-row > i, .tree-row .tree-access { flex:0 0 1.25em }
        .tree-row[data-drop="inside"], [data-drop="root"] { background:var(--bs-primary-bg-subtle); outline:1px solid var(--bs-primary) }
        .tree-row[data-drop="before"] { box-shadow:0 -3px var(--bs-primary) }
        .tree-row[data-drop="after"] { box-shadow:0 3px var(--bs-primary) }
        .tree-moving { opacity:.45 }
        .tree-dragging, .tree-dragging * { cursor:grabbing !important; user-select:none }
        #tree-status:not(:empty) { position:sticky; top:0; z-index:2; padding:.45rem; background:var(--bs-body-bg); border-radius:.4rem }
        .branch[aria-expanded=true] i { transform:rotate(90deg) }
        @include('knowledge.prose-styles')
        #share-dialog { width:min(34rem,95vw); max-height:90dvh }
        #share-email { flex:1 1 14rem; min-width:0 }
        #share-status:empty { display:none }
        #share-dialog::backdrop { background:rgba(0,0,0,.45) }
        .paper.article-layout { max-width:none; margin:1.25rem auto 0 }
        @media screen {
            .paper.article-layout.row { margin-inline:calc(-.5 * var(--bs-gutter-x)) }
        }
        .article-shares { min-width:0; scroll-margin-top:1rem }
        .article-shares .share-entries { overflow-y:auto }
        .article-shares .share-entries:last-child { margin-bottom:.5rem }
        .article-shares .share-entries .alert-secondary { --bs-alert-bg:rgba(var(--bs-body-color-rgb),.03) }
        .share-views { max-height:12rem; overflow-y:auto; font-variant-numeric:tabular-nums }
        .article-shares .share-bullets > li { display:flex; align-items:center; gap:.25rem }
        .article-shares .share-bullets .fa-circle-small {
            flex:0 0 1rem; font-size:1.125em;
            /* Remplit aussi le cercle lorsque seule la police Regular est disponible. */
            background:radial-gradient(circle, currentColor .31em, transparent .33em)
        }
        .article-shares .share-details > li > span { color:var(--bs-body-color) }
        #share-history:not(.article-shares) .share-details > li { display:inline }
        #share-history:not(.article-shares) .share-details > li + li::before { content:" · " }
        @media screen and (min-width:1200px) and (min-height:540px) {
            .article-shares { position:sticky; top:1rem; max-height:calc(100dvh - 2rem) }
        }
        @media(max-width: 820px) {
            .workspace { display:block }
            .library { position:static; max-height:40vh }
        }
        @if ($article || $editing)
        @media print {
            body > :not(.workspace), .workspace > :not(main), .workspace > main > :not(.paper),
            .paper > :not(article, #article-form), .paper > article > :not(.prose, footer),
            #article-form > :not(#visual-editor), #visual-editor > :not(.prose, footer),
            #share-dialog, #format-menu, #block-grip, #blocks [data-resize-handle] { display:none !important }

            .workspace, .paper.article-layout, #article-form { display:block; min-height:0 }
            .workspace > main, .paper, .paper.article-layout, .paper.article-layout > article,
            #article-form, #visual-editor, .paper #blocks .tiptap {
                width:100%;
                max-width:none; min-height:0; margin:0; padding:0 !important
            }
            #blocks :is(.ProseMirror-selectednode,.selectedCell,[data-resize-wrapper]) {
                outline:none !important; background:none !important
            }
            #blocks h1[data-article-title]::before, #blocks h1[data-article-title] + p::before { content:none !important }
        }
        @endif
    </style>
    @if ($editing)
        @php($stylesheet = public_path('build/knowledge-editor.css'))
        <link rel="stylesheet" href="{{ asset('build/knowledge-editor.css') }}?v={{ is_file($stylesheet) ? filemtime($stylesheet) : 0 }}">
    @endif
</head>
<body>
@include('partials.navigation')
<nav class="d-flex flex-wrap gap-3 align-items-center px-3 py-2 border-bottom" aria-label="Connaissances">
    <a class="fw-semibold fs-5 text-decoration-none link-body-emphasis" href="{{ route('knowledge.index') }}">
        <i class="far fa-book-open me-2 text-primary" aria-hidden="true"></i>Connaissances
    </a>
    @foreach (['index'=>'Accueil','list'=>'Articles','settings'=>'Configuration'] as $section=>$label)
        <a class="py-2 text-decoration-none {{ request()->routeIs('knowledge.'.$section) ? 'fw-semibold text-primary' : 'link-body-emphasis' }}" href="{{ route('knowledge.'.$section) }}">{{ $label }}</a>
    @endforeach
    @if ($canPublish)
        <a class="py-2 text-decoration-none link-body-emphasis" href="{{ route('knowledge.settings') }}#share-history">Partages</a>
        <a class="py-2 text-decoration-none link-body-emphasis" href="{{ route('groups.index') }}">Groupes</a>
    @endif
</nav>
<div class="workspace">
    <aside class="library p-3 border-end border-bottom">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <a class="fw-semibold link-body-emphasis text-decoration-none" href="{{ route('knowledge.create') }}">＋ Nouvel article</a>
            <button type="button" class="btn btn-sm" aria-label="Rechercher" id="search-toggle" aria-controls="article-search" aria-expanded="{{ $search !== '' ? 'true' : 'false' }}">
                <i class="far fa-magnifying-glass"></i>
            </button>
        </div>
        <form id="article-search" action="{{ route('knowledge.list') }}" @if ($search === '') hidden @endif>
            <input class="form-control form-control-sm" type="search" name="q" value="{{ $search }}" maxlength="150" aria-label="Rechercher un article" placeholder="Rechercher et taper Entrée">
        </form>
        <div id="tree-status" class="small text-body-secondary" role="status"></div>
        @if ($canPublish)
            <section id="drafts" class="mt-3" @if ($drafts->isEmpty()) hidden @endif>
                <h2 class="small text-body-secondary mb-1">Mes brouillons</h2>
                @foreach ($drafts as $item)
                    <a class="tree-link d-flex align-items-center gap-2 py-1 px-2 rounded text-decoration-none" data-draft="{{ $item->id }}" title="{{ $item->title }}"
                       @if ($draft?->id === $item->id) aria-current="page" @endif href="{{ \App\Services\ArticleDrafts::editorUrl($item) }}">
                        <i class="far fa-pen-to-square" aria-hidden="true"></i><span class="text-truncate">{{ $item->menu_title ?? $item->title }}</span>
                    </a>
                @endforeach
            </section>
        @endif
        <div id="article-tree">
        @php($draftsByArticle = $drafts->keyBy('article_id'))
        @foreach ([1=>'Espace de travail',0=>'Privée'] as $shared=>$heading)
            <div class="d-flex align-items-center mt-3 mb-1 rounded" data-root="{{ $shared }}">
                <h2 class="small text-body-secondary mb-0 me-auto">{{ $heading }}</h2>
                @if (!$shared || $canPublish)
                    <a class="btn btn-sm px-1 text-body-secondary fs-6" href="{{ route('knowledge.create', ['shared'=>$shared]) }}" aria-label="Ajouter un article · {{ $heading }}">
                        <i class="far fa-plus" aria-hidden="true"></i>
                    </a>
                @endif
            </div>
            @php($roots = $byParent->get(0, collect())->where('shared', $shared))
            @include('knowledge.tree', ['nodes'=>$roots,'level'=>0,'inheritedLocks'=>[]])
        @endforeach
        </div>
    </aside>
    @php($withShares = $article && !$editing && $shares !== null)
    <main class="px-3 px-lg-4 py-3">
        <div class="d-flex flex-wrap gap-2 align-items-center" @if ($editing) id="article-header" @endif>
            <nav aria-label="Fil d’Ariane" class="me-auto text-break">
                @foreach ($path as $crumb)
                    @unless ($editing && $article?->is($crumb))
                        <a class="link-body-emphasis text-decoration-none" href="{{ route('knowledge.show',$crumb) }}">{{ $crumb->title }}</a>
                        @if (!$loop->last || $editing) <span class="mx-1 text-body-secondary">/</span> @endif
                    @endunless
                @endforeach
                @if ($editing)
                    <span class="text-body-secondary" id="current-title">{{ $draft?->title ?? $article?->title ?? 'Sans titre' }}</span>
                @endif
            </nav>
            @if ($editing)
                <div id="editor-tools">
                    <details id="insert-menu" class="position-relative">
                        <summary class="btn btn-sm dropdown-toggle"><i class="far fa-plus me-1" aria-hidden="true"></i>Insérer</summary>
                        <div class="dropdown-menu show shadow-sm p-1">
                            <button type="button" class="dropdown-item rounded" data-command="link" title="Ctrl ou Cmd + K"><i class="far fa-link me-2" aria-hidden="true"></i>Lien</button>
                            <button type="button" class="dropdown-item rounded" data-command="image"><i class="far fa-image me-2" aria-hidden="true"></i>Image</button>
                            <button type="button" class="dropdown-item rounded" data-command="table"><i class="far fa-table me-2" aria-hidden="true"></i>Tableau</button>
                            <button type="button" class="dropdown-item rounded" data-command="insertCodeBlock"><i class="far fa-square-code me-2" aria-hidden="true"></i>Bloc de code</button>
                        </div>
                    </details>
                </div>
                <button type="button" class="btn btn-sm text-body-secondary d-xl-none" id="options-toggle" aria-controls="article-options"
                        aria-expanded="{{ $errors->any() ? 'true' : 'false' }}" title="Préférences de l’article">
                    <i class="far fa-gear" aria-hidden="true"></i>
                    <span class="ms-1">Préférences</span>
                </button>
                <div class="d-flex flex-wrap gap-2 align-items-center" id="article-actions">
                    @if ($article && !$article->archived)
                        <button class="btn btn-sm btn-outline-danger" type="submit" form="archive-form">Archiver</button>
                    @endif
                    <a class="btn btn-sm btn-outline-secondary" href="{{ $article ? route('knowledge.show',$article) : route('knowledge.index') }}">Annuler</a>
                    <button class="btn btn-sm btn-outline-primary" type="submit" form="article-form" name="intent" value="draft" id="save-draft" hidden disabled>Enregistrer le brouillon</button>
                    <button class="btn btn-sm btn-primary" type="submit" form="article-form" name="intent" value="publish" id="save" disabled>Enregistrer</button>
                </div>
            @endif
            @if ($article && !$editing)
                @if ($withShares)
                    @php($activeCount = array_sum($activeShares[$article->id] ?? []))
                    <a class="d-xl-none small" href="#share-history">Partages</a>
                @elseif ($canShare)
                    @include('knowledge.sharing')
                @else
                    <span class="d-inline-flex" title="Le partage externe est désactivé pour cette fiche.">
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="share-button" disabled aria-describedby="share-disabled">
                            <i class="far fa-share-nodes me-1" aria-hidden="true"></i> Partager
                        </button>
                        <span class="visually-hidden" id="share-disabled">Le partage externe est désactivé pour cette fiche.</span>
                    </span>
                @endif
                @if ($article->shared && !$article->archived)
                    @include('knowledge.support-button')
                @endif
                <a class="btn btn-sm btn-outline-primary" href="{{ route('knowledge.read',$article) }}" target="_blank" rel="noopener noreferrer">Visualiser</a>
                @can('update',$article)
                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('knowledge.create',['parent'=>$article->id]) }}">＋ Sous-article</a>
                    <a class="btn btn-sm btn-primary" href="{{ route('knowledge.edit',$article) }}">{{ $draftsByArticle->has($article->id) ? 'Reprendre le brouillon' : 'Modifier' }}</a>
                @endcan
            @endif
        </div>
        <div @class(['paper', 'article-layout' => $withShares || $editing, 'row' => $withShares])>
            @if (session('status') || (!$withShares && session('share_status')))
                <div class="alert alert-success" role="status">{{ session('status') ?? session('share_status') }}</div>
            @endif
            @if ($errors->any() && !($canShare && $errors->hasAny(['email', 'duration'])) && !$errors->hasAny(['support', 'request_token', 'subject', 'description', 'attachments', 'attachments.*']))
                <div class="alert alert-danger" role="alert">
                    @foreach ($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif
            @if ($editing)
                @include('knowledge.editor')
            @elseif ($article)
                <article @class(['col-xl-8' => $withShares])>
                    <div class="prose">
                        <h1>{{ $article->title }}</h1>
                        {!! $article::renderBody($article->body) !!}
                    </div>
                    @if ($applications->isNotEmpty())
                        <h2 class="h6 border-top pt-3 mt-4">Applications liées</h2>
                        @foreach ($applications as $app)
                            <a class="btn btn-sm btn-outline-primary mb-1" target="_blank" rel="noopener noreferrer" href="{{ $app->url }}">{{ $app->name }} ↗</a>
                        @endforeach
                    @endif
                    @if ($byParent->has($article->id))
                        <section class="card bg-body-tertiary mt-4" aria-labelledby="subarticles-title">
                            <div class="card-body">
                                <h2 class="card-title h5" id="subarticles-title">Sous-articles</h2>
                                <ul class="list-unstyled d-grid gap-2 mb-0">
                                    @foreach ($byParent[$article->id] as $child)
                                        <li class="d-flex gap-2">
                                            <span class="text-body-secondary" aria-hidden="true">–</span>
                                            <a href="{{ route('knowledge.show',$child) }}">{{ $child->title }}</a>
                                            @if (isset($activeShares[$child->id]))
                                                @php($count = array_sum($activeShares[$child->id]))
                                                <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle align-self-center">{{ $count }} {{ $count === 1 ? 'lien actif' : 'liens actifs' }}</span>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        </section>
                    @endif
                    @include('knowledge.footer')
                </article>
                @if ($article->shared && !$article->archived)
                    @include('knowledge.support')
                @endif
                @if ($withShares)
                    <aside class="col-xl-4 mt-4 mt-xl-0" aria-labelledby="share-title-admin">
                        <div class="article-shares card bg-body-tertiary px-3" id="share-history">
                            <div class="d-flex flex-wrap gap-2 align-items-center py-3">
                                <div class="me-auto">
                                    <h2 class="h6 fw-semibold mb-0" id="share-title-admin">
                                        <i class="far fa-share-nodes me-1" aria-hidden="true"></i> Partage externe
                                    </h2>
                                    @if ($activeCount)
                                        <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle mt-1">{{ $activeCount }} {{ $activeCount === 1 ? 'lien actif' : 'liens actifs' }}</span>
                                    @endif
                                </div>
                                @if ($canShare)
                                    @include('knowledge.sharing')
                                @endif
                            </div>
                            @if (session('share_status'))
                                <div class="alert alert-success small p-2 mb-2" role="status">{{ session('share_status') }}</div>
                            @endif
                            @if ($shares->isNotEmpty() || $shares->hasPages())
                                @include('knowledge.share-history')
                            @endif
                            @if ($activeCount)
                                <div class="mt-1 py-2 small">
                                    @if ($showHistory)
                                        <a href="{{ route('knowledge.show', ['article' => $article, 'history' => 0]) }}#share-history">Voir uniquement les liens actifs</a>
                                    @else
                                        <a href="{{ route('knowledge.show', $article) }}#share-history">Voir tous les liens</a>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </aside>
                @endif
            @elseif (request()->routeIs('knowledge.settings'))
                <h1 class="h2">Configuration</h1>
                <p>Vos articles privés sont visibles uniquement par vous. Les administrateurs gèrent les articles de l’espace commun.</p>
                <section class="my-4" id="share-history">
                    <h2 class="h5">{{ $canPublish ? 'Historique des partages' : 'Mes partages' }}</h2>
                    @include('knowledge.share-history')
                </section>
                <h2 class="h5 mt-4">Articles archivés</h2>
                @forelse ($archives as $entry)
                    <form class="d-flex align-items-center justify-content-between border-top py-2" method="post" action="{{ route('knowledge.archive',$entry) }}">
                        @csrf @method('PATCH')
                        <input type="hidden" name="version" value="{{ $entry->version }}">
                        <span>{{ $entry->title }}</span>
                        <button class="btn btn-sm btn-outline-primary">Restaurer à la racine</button>
                    </form>
                @empty
                    <p class="text-body-secondary">Aucun article archivé.</p>
                @endforelse
            @else
                @php($home = request()->routeIs('knowledge.index') && $search === '')
                <h1 class="h2">{{ $home ? 'Base de connaissances' : ($search === '' ? 'Tous les articles' : 'Résultats pour « '.$search.' »') }}</h1>
                @if ($home)
                    <p class="text-body-secondary">Parcourez les rubriques du groupe ou retrouvez vos notes dans votre espace privé.</p>
                    <h2 class="h5 mt-5">Dernières fiches mises à jour</h2>
                @endif
                <div class="list-group list-group-flush">
                    @forelse ($home ? $results->sortByDesc('updated_at')->take(10) : $results as $entry)
                        <a class="list-group-item list-group-item-action d-flex gap-3 align-items-center py-3" href="{{ route('knowledge.show',$entry) }}">
                            <i class="far fa-file-lines text-body-secondary" aria-hidden="true"></i>
                            <span class="me-auto">{{ $entry->title }}<small class="d-block text-body-secondary">{{ $nodes->get($entry->parent_id)?->title ?? ($entry->shared ? 'Espace de travail' : 'Privée') }}</small></span>
                            @if (isset($activeShares[$entry->id]))
                                @php($count = array_sum($activeShares[$entry->id]))
                                <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle"><i class="far fa-share-nodes me-1" aria-hidden="true"></i>{{ $count }} {{ $count === 1 ? 'lien actif' : 'liens actifs' }}</span>
                            @endif
                            <small class="text-body-secondary">{{ $entry->updated_at->format('d/m/Y') }}</small>
                        </a>
                    @empty
                        <p class="text-body-secondary">{{ $search ? 'Aucun article trouvé.' : 'Créez un premier article pour commencer.' }}</p>
                        <div><a class="btn btn-primary" href="{{ route('knowledge.create') }}">Nouvel article</a></div>
                    @endforelse
                </div>
            @endif
        </div>
    </main>
</div>
<script>
    document.getElementById('search-toggle').addEventListener('click', event => {
        const form = document.getElementById('article-search');
        form.hidden = !form.hidden;
        event.currentTarget.setAttribute('aria-expanded', String(!form.hidden));
        if (!form.hidden) form.querySelector('input').focus();
    });
</script>
@php($treeScript = public_path('build/knowledge-tree.js'))
<script type="module" src="{{ asset('build/knowledge-tree.js') }}?v={{ is_file($treeScript) ? filemtime($treeScript) : 0 }}"></script>
@stack('scripts')
</body>
</html>
