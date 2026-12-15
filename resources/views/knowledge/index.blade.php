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
        .paper { max-width:66rem; margin:8px auto; overflow-wrap:anywhere }
        .prose { line-height:1.7; overflow-x:auto }
        .prose p { line-height:1.5 }
        .prose p:has(+ p) { margin-bottom:.375rem }
        .prose p:empty:not(:last-child) { min-height:1lh }
        .prose li { line-height:1.5 }
        .prose li > p:last-child { margin-bottom:0 }
        .prose :is(h1,h2,h3,h4,h5,h6) {
            margin:1.2em 0 .5em; line-height:1.3; font-weight:650; color:var(--bs-emphasis-color)
        }
        .prose h1 { font-size:clamp(1.5rem,1.25rem + .5vw,1.75rem); letter-spacing:-.02em }
        .prose h1:first-child { margin:0 0 1.25rem }
        .prose h2 { font-size:1.3125rem }
        .prose h3 { font-size:1.125rem }
        .prose h4 { font-size:1rem }
        .prose h5 { font-size:.9375rem }
        .prose h6 { font-size:.875rem }
        .prose table { width:100%; margin-bottom:1.5rem }
        .prose :is(th,td) { border:1px solid var(--bs-border-color); padding:.75rem; vertical-align:top }
        .prose :is(th,td) p:last-child { margin-bottom:0 }
        .prose img {
            max-width:100%; height:auto; border-radius:var(--bs-border-radius);
            outline:1px solid var(--bs-border-color); outline-offset:-1px
        }
        .prose blockquote { border-left:3px solid var(--bs-info); padding-left:1rem }
        .prose pre {
            background:var(--bs-tertiary-bg); color:var(--bs-body-color); border:1px solid var(--bs-border-color);
            border-radius:var(--bs-border-radius-lg); padding:.85rem 1rem; line-height:1.55; tab-size:4; overflow-x:auto
        }
        .prose pre code { color:inherit; font-size:inherit; white-space:pre; overflow-wrap:normal; word-break:normal }
        .prose li > pre { margin-block:.4rem }
        @supports selector(li:has(> pre:first-child)) {
            .prose li:has(> pre:first-child) { list-style-type:none }
            .prose li > pre:first-child {
                display:flex; align-items:baseline; gap:.75rem; margin-inline-start:-2rem
            }
            .prose li > pre:first-child::before {
                content:"•"; flex:none; min-width:2ch; text-align:end; color:var(--bs-secondary-color); user-select:none
            }
            .prose ol > li > pre:first-child::before { content:counter(list-item) "." }
            .prose li > pre:first-child > code { flex:1; min-width:0; overflow-x:auto }
        }
        .prose :not(pre) > code {
            padding:.1em .3em; border-radius:.25rem; background:var(--bs-tertiary-bg); color:var(--bs-code-color)
        }
        .prose span[data-color] { color:var(--article-color) }
        @supports (color:oklch(from red l c h)) {
            .prose span[data-color] { color:oklch(from var(--article-color) min(l,.57) c h) }
            [data-bs-theme="dark"] .prose span[data-color] { color:oklch(from var(--article-color) max(l,.72) c h) }
        }
        @media(max-width: 820px) {
            .workspace { display:block }
            .library { position:static; max-height:40vh }
        }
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
                <div id="editor-tools" class="d-flex align-items-center gap-1" role="group" aria-label="Édition">
                    <button type="button" class="btn btn-sm" data-command="undo" aria-label="Annuler la saisie" title="Annuler la saisie" disabled>
                        <i class="far fa-rotate-left" aria-hidden="true"></i>
                    </button>
                    <button type="button" class="btn btn-sm" data-command="redo" aria-label="Rétablir" title="Rétablir" disabled>
                        <i class="far fa-rotate-right" aria-hidden="true"></i>
                    </button>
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
                <button type="button" class="btn btn-sm text-body-secondary" id="options-toggle" aria-controls="article-options"
                        aria-expanded="{{ $errors->any() ? 'true' : 'false' }}" title="Préférences de l’article">
                    <i class="far fa-gear" aria-hidden="true"></i>
                    <span class="ms-1">Préférences</span>
                </button>
                <div class="d-flex flex-wrap gap-2 align-items-center" id="article-actions">
                    <a class="small link-secondary me-1" href="{{ $article ? route('knowledge.show',$article) : route('knowledge.index') }}">Annuler</a>
                    <button class="btn btn-sm btn-outline-secondary" type="button" id="preview-toggle">Aperçu</button>
                    <button class="btn btn-sm btn-outline-primary" type="submit" form="article-form" name="intent" value="draft" id="save-draft" hidden disabled>Enregistrer le brouillon</button>
                    <button class="btn btn-sm btn-primary" type="submit" form="article-form" name="intent" value="publish" id="save" disabled>Enregistrer</button>
                </div>
            @endif
            @if ($article && !$editing)
                @can('update',$article)
                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('knowledge.create',['parent'=>$article->id]) }}">＋ Sous-article</a>
                    <a class="btn btn-sm btn-primary" href="{{ route('knowledge.edit',$article) }}">Modifier</a>
                @endcan
            @endif
        </div>
        <div class="paper">
            @if (session('status'))
                <div class="alert alert-success" role="status">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger" role="alert">
                    @foreach ($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif
            @if ($editing)
                @include('knowledge.editor')
            @elseif ($article)
                <article>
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
                </article>
                @if ($byParent->has($article->id))
                    <section class="card bg-body-tertiary mt-4" aria-labelledby="subarticles-title">
                        <div class="card-body">
                            <h2 class="card-title h5" id="subarticles-title">Sous-articles</h2>
                            <ul class="list-unstyled d-grid gap-2 mb-0">
                                @foreach ($byParent[$article->id] as $child)
                                    <li class="d-flex gap-2">
                                        <span class="text-body-secondary" aria-hidden="true">–</span>
                                        <a href="{{ route('knowledge.show',$child) }}">{{ $child->title }}</a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    </section>
                @endif
            @elseif (request()->routeIs('knowledge.settings'))
                <h1 class="h2">Configuration</h1>
                <p>Vos articles privés sont visibles uniquement par vous. Les administrateurs gèrent les articles de l’espace commun. Pour déplacer un article, modifiez son parent dans sa fiche. Les sous-articles suivent leur parent.</p>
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
