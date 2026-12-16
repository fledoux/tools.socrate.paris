<ul class="list-unstyled mb-0 {{ $level ? 'ms-3 border-start ps-1' : '' }}">
    @foreach ($nodes as $node)
        @php
            $children = $byParent->get($node->id, collect());
            $groupNames = $node->groups->implode('name', ', ');
            $childLocks = $node->ignore_parent_groups ? [] : $inheritedLocks;
            $lockLines = $childLocks;
            if ($groupNames !== '') {
                $lockLines[] = "Groupes : {$groupNames}";
                $childLocks[] = "Hérité de {$node->title} · Groupes : {$groupNames}";
            }
            $lockTitle = implode("\n", $lockLines);
            $isEditing = $editing && $article?->id === $node->id;
            if ($isEditing) {
                $statusLabel = $node->shared ? 'Édition en cours · La version publiée reste visible' : 'Édition en cours';
            } else {
                $statusLabel = $draftsByArticle->has($node->id) ? 'Article publié · Vous avez un brouillon' : 'Article publié';
            }
        @endphp
        <li data-node="{{ $node->id }}" data-space="{{ (int) $node->shared }}"
            @if ($editing && $canPublish && $node->shared)
                @if ($childLocks) data-reader-groups="{{ implode(' · ', $childLocks) }}" @endif
                @if (($node->children_external_sharing ?? $node->external_sharing) !== null)
                    data-share-children="{{ (int) ($node->children_external_sharing ?? $node->external_sharing) }}"
                @endif
            @endif
            @if ($groupNames !== '') data-restricted @endif @if ($node->ignore_parent_groups) data-independent @endif>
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
                   class="tree-link text-truncate flex-grow-1 px-2 py-1 rounded text-decoration-none">{{ $node->menu_title ?? $node->title }}</a>
                @if (isset($activeShares[$node->id]))
                    @php($count = array_sum($activeShares[$node->id]))
                    @php($shareLabel = $count.($count === 1 ? ' lien actif' : ' liens actifs'))
                    <i class="far fa-share-nodes small text-info" role="img" title="{{ $shareLabel }}" aria-label="{{ $shareLabel }}"></i>
                @endif
                @if ($isEditing)
                    <i class="far fa-pen-to-square small text-warning" role="img" title="{{ $statusLabel }}" aria-label="{{ $statusLabel }}"></i>
                @elseif ($node->shared)
                    <i class="far fa-check small text-success" role="img" title="{{ $statusLabel }}" aria-label="{{ $statusLabel }}"></i>
                @endif
                @if ($node->shared)
                    <span class="tree-access small text-body-secondary">
                        @if ($lockTitle !== '')
                            <i class="far fa-lock text-danger" role="img"
                               title="{{ $lockTitle }}" aria-label="{{ $lockTitle }}"></i>
                        @elseif ($node->ignore_parent_groups && $canPublish)
                            <i class="far fa-lock-open text-success" role="img" title="Accessible à tous les collaborateurs" aria-label="Accessible à tous les collaborateurs"></i>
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
                    @include('knowledge.tree', ['nodes' => $children, 'level' => $level + 1, 'inheritedLocks' => $childLocks])
                </div>
            @endif
        </li>
    @endforeach
</ul>
