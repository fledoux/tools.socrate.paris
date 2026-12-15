@php
    $source = old('body', $draft ? $draft->body : $article?->body);
    $source = is_string($source) ? $source : '';
@endphp
<input type="hidden" name="body" id="body" value="{{ $source }}">
<input type="file" id="article-image" hidden accept="image/png,image/jpeg,image/webp">
<div id="visual-editor" data-prefix="{{ \App\Services\ArticleContent::BLOCKS }}"
     data-upload="{{ route('knowledge.images.store', [], false) }}" data-preview="{{ route('knowledge.preview', [], false) }}">
    <p class="form-text" id="editor-status" role="status">Éditeur en attente du chargement des ressources locales.</p>
    <div id="editor-error" role="alert" class="text-danger"></div>
    <div id="blocks" class="prose"><h1 data-article-title>{{ old('title', $draft?->title ?? $article?->title) }}</h1>{!! \App\Models\Article::renderBody($source) !!}</div>
    <div class="prose" id="preview" hidden></div>
    <div id="table-actions" class="sticky-bottom bg-body border-top pt-2 pb-1" role="group" aria-label="Modifier le tableau" hidden>
        @foreach (['addRowAfter'=>'+ Ligne','addColumnAfter'=>'+ Colonne','deleteRow'=>'Retirer la ligne','deleteColumn'=>'Retirer la colonne','deleteTable'=>'Supprimer le tableau'] as $command=>$label)
            <button type="button" class="btn btn-sm btn-outline-secondary mb-1" data-command="{{ $command }}">{{ $label }}</button>
        @endforeach
    </div>
</div>
<div hidden>
    <div id="format-menu" class="bg-body text-body border rounded-3 shadow p-1" role="toolbar" aria-label="Mise en forme">
        <select id="block-type" aria-label="Type de bloc" class="form-select form-select-sm">
            <option value="p">Paragraphe</option>
            <option value="h2">Titre</option>
            <option value="h3">Sous-titre</option>
            <option value="blockquote">Citation</option>
        </select>
        @foreach (['bold'=>'Gras','italic'=>'Italique','underline'=>'Souligner','strike'=>'Barrer','bulletList'=>'Liste à puces','orderedList'=>'Liste numérotée','link'=>'Lien','unlink'=>'Retirer le lien','clear'=>'Effacer la mise en forme'] as $command=>$label)
            <button type="button" class="btn btn-sm" data-command="{{ $command }}" title="{{ $label }}" aria-label="{{ $label }}">
                @switch($command)
                    @case('bold') <b>G</b> @break
                    @case('italic') <i>I</i> @break
                    @case('underline') <u>S</u> @break
                    @case('strike') <s>B</s> @break
                    @case('bulletList') <i class="far fa-list-ul"></i> @break
                    @case('orderedList') <i class="far fa-list-ol"></i> @break
                    @case('link') <i class="far fa-link"></i> @break
                    @case('unlink') <i class="far fa-link-slash"></i> @break
                    @case('clear') <i class="far fa-eraser"></i> @break
                @endswitch
            </button>
        @endforeach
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
