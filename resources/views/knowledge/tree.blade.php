<ul class="list-unstyled mb-0 {{ $level ? 'ms-3 border-start ps-1' : '' }}">
    @foreach ($nodes as $node)
        @php
            $children = $byParent->get($node->id, collect());
            $groupNames = $node->groups->implode('name', ', ');
            $statusLabel = null;
            if ($editing && $article?->id === $node->id) {
                $statusLabel = $node->shared ? 'Édition en cours · La version publiée reste visible' : 'Édition en cours';
            } elseif ($draftsByArticle->has($node->id)) {
                $statusLabel = 'Article publié · Vous avez un brouillon';
            }
        @endphp
        <li data-node="{{ $node->id }}" data-space="{{ (int) $node->shared }}" @if ($groupNames !== '') data-restricted @endif>
            <div class="tree-row d-flex align-items-center gap-1">
                @if (!$node->shared || $canPublish)
                    <button type="button" class="btn btn-sm px-1 border-0 tree-grip" data-move="{{ route('knowledge.reorder', $node) }}"
                            aria-label="Déplacer {{ $node->title }}" title="Glisser pour déplacer · Flèches pour classer ou changer de niveau">
                        <i class="far fa-grip-vertical" aria-hidden="true"></i>
                    </button>
                @endif
                @if ($children->isNotEmpty())
                    <button class="btn btn-sm px-1 border-0 text-body-secondary branch"
                            aria-label="Sous-articles de {{ $node->title }}" aria-controls="children-{{ $node->id }}"
                            aria-expanded="{{ $path->has($node->id) ? 'true' : 'false' }}">
                        <i class="far fa-chevron-right" aria-hidden="true"></i>
                    </button>
                @else
                    <span class="px-1 text-body-tertiary"><i class="far fa-file-lines" aria-hidden="true"></i></span>
                @endif
                <a href="{{ route('knowledge.show', $node) }}" title="{{ $node->title }}" draggable="false"
                   @if (!$draft && $article?->id === $node->id) aria-current="page" @endif
                   class="tree-link text-truncate flex-grow-1 px-2 py-1 rounded text-decoration-none">{{ $node->title }}</a>
                @if ($statusLabel)
                    <i class="far fa-pen-to-square small text-warning-emphasis" role="img" title="{{ $statusLabel }}" aria-label="{{ $statusLabel }}"></i>
                @elseif ($node->shared)
                    <i class="far fa-check small text-success-emphasis" role="img" title="Article publié" aria-label="Article publié"></i>
                @endif
                @if ($node->shared)
                    <span class="tree-access small text-body-secondary">
                        @if ($groupNames !== '')
                            <i class="far fa-lock" role="img" title="Groupes : {{ $groupNames }}" aria-label="Groupes autorisés · {{ $groupNames }}"></i>
                        @endif
                    </span>
                @endif
                @if (!$node->shared || $canPublish)
                    <a class="tree-add btn btn-sm text-body-secondary px-1 fs-6" href="{{ route('knowledge.create', ['parent'=>$node->id]) }}"
                       title="Ajouter un sous-article" aria-label="Ajouter un sous-article à {{ $node->title }}">
                        <i class="far fa-plus" aria-hidden="true"></i>
                    </a>
                @endif
            </div>
            @if ($children->isNotEmpty())
                <div id="children-{{ $node->id }}" @if (!$path->has($node->id)) hidden @endif>
                    @include('knowledge.tree', ['nodes' => $children, 'level' => $level + 1])
                </div>
            @endif
        </li>
    @endforeach
</ul>
