@php
    $source = old('body', $draft ? $draft->body : $article?->body);
    $source = is_string($source) ? $source : '';
@endphp
<input type="hidden" name="body" id="body" value="{{ $source }}">
<input type="file" id="article-image" hidden accept="image/png,image/jpeg,image/webp">
<div id="visual-editor" class="col-xl-8" data-prefix="{{ \App\Services\ArticleContent::BLOCKS }}"
     data-upload="{{ route('knowledge.images.store', [], false) }}">
    <p class="form-text" id="editor-status" role="status">Éditeur en attente du chargement des ressources locales.</p>
    <div id="editor-error" role="alert" class="text-danger"></div>
    <div id="blocks" class="prose"><h1 data-article-title>{{ old('title', $draft?->title ?? $article?->title) }}</h1>{!! \App\Models\Article::renderBody($source) !!}</div>
    @include('knowledge.footer')
    <div id="table-actions" class="sticky-bottom bg-body border-top pt-2 pb-1" role="group" aria-label="Modifier le tableau" hidden>
        <select id="table-width" class="form-select form-select-sm d-inline-block w-auto align-middle mb-1" aria-label="Largeur du tableau">
            <option value="">Pleine largeur</option>
            <option value="auto">Ajuster au contenu</option>
        </select>
        @foreach (['addRowAfter'=>'+ Ligne','addColumnAfter'=>'+ Colonne','deleteRow'=>'Retirer la ligne','deleteColumn'=>'Retirer la colonne','deleteTable'=>'Supprimer le tableau'] as $command=>$label)
            <button type="button" class="btn btn-sm btn-outline-secondary mb-1" data-command="{{ $command }}">{{ $label }}</button>
        @endforeach
    </div>
</div>
<div hidden>
    <div id="format-menu" class="bg-body text-body border rounded-3 shadow p-1" popover="manual" role="toolbar" aria-label="Mise en forme">
        <select id="block-type" aria-label="Type de bloc" class="form-select form-select-sm">
            <option value="p">Paragraphe</option>
            <option value="h2">Titre</option>
            <option value="h3">Sous-titre</option>
            <option value="blockquote">Citation</option>
            <option value="codeBlock">Bloc de code</option>
        </select>
        <label class="btn btn-sm position-relative" id="color-picker" title="Couleur du texte">
            <i class="far fa-font" aria-hidden="true"></i>
            <input id="text-color" type="color" list="suggested-colors" aria-label="Couleur du texte">
        </label>
        <datalist id="suggested-colors">
            @foreach (['#212529','#6c757d','#ffffff','#dc3545','#fd7e14','#ffc107','#198754','#0d9488','#0d6efd','#6f42c1','#d63384'] as $color)
                <option value="{{ $color }}"></option>
            @endforeach
        </datalist>
        <button type="button" class="btn btn-sm" data-command="resetColor" title="Couleur par défaut" aria-label="Couleur par défaut" hidden>
            <i class="far fa-rotate-left" aria-hidden="true"></i>
        </button>
        @foreach (['bold'=>'Gras','italic'=>'Italique','underline'=>'Souligner','strike'=>'Barrer','code'=>'Code en ligne','codeBlock'=>'Bloc de code','bulletList'=>'Liste à puces','orderedList'=>'Liste numérotée','link'=>'Lien','unlink'=>'Retirer le lien','clear'=>'Effacer la mise en forme'] as $command=>$label)
            <button type="button" class="btn btn-sm" data-command="{{ $command }}" title="{{ $label }}" aria-label="{{ $label }}">
                @switch($command)
                    @case('bold') <b>G</b> @break
                    @case('italic') <i>I</i> @break
                    @case('underline') <u>S</u> @break
                    @case('strike') <s>B</s> @break
                    @case('code') <i class="far fa-code" aria-hidden="true"></i> @break
                    @case('codeBlock') <i class="far fa-square-code" aria-hidden="true"></i> @break
                    @case('bulletList') <i class="far fa-list-ul"></i> @break
                    @case('orderedList') <i class="far fa-list-ol"></i> @break
                    @case('link') <i class="far fa-link"></i> @break
                    @case('unlink') <i class="far fa-link-slash"></i> @break
                    @case('clear') <i class="far fa-eraser"></i> @break
                @endswitch
            </button>
        @endforeach
        <span id="image-actions">
            <span id="image-size" class="small text-body-secondary"></span>
            <button type="button" class="btn btn-sm" data-command="resetImage">Taille d’origine</button>
        </span>
        <span id="move-actions" class="border-start ps-1" hidden>
            @foreach (['up'=>'Monter','down'=>'Descendre','add'=>'Ajouter un paragraphe','delete'=>'Supprimer le bloc'] as $action=>$title)
                <button type="button" class="btn btn-sm" data-command="{{ $action }}" title="{{ $title }}" aria-label="{{ $title }}">{{ ['up'=>'↑','down'=>'↓','add'=>'＋','delete'=>'×'][$action] }}</button>
            @endforeach
        </span>
    </div>
    <button type="button" id="block-grip" draggable="true" class="btn btn-sm" aria-label="Sélectionner ou déplacer le bloc"
            title="Faites glisser pour déplacer · Cliquez pour sélectionner"></button>
</div>
@push('scripts')
    @php($script = public_path('build/knowledge-editor.js'))
    <script type="module" src="{{ asset('build/knowledge-editor.js') }}?v={{ is_file($script) ? filemtime($script) : 0 }}"></script>
@endpush
