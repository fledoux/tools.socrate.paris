<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveArticleRequest;
use App\Models\Application;
use App\Models\Article;
use App\Models\Group;
use App\Services\ArticleContent;
use App\Services\ArticleDrafts;
use App\Services\ArticleImages;
use App\Services\ArticleSharing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ArticleController extends Controller
{
    public function index(Request $request, ?Article $article = null): View
    {
        $user = $request->user();
        $request->validate(['q' => 'nullable|string|max:150', 'parent' => 'nullable|integer', 'draft' => 'nullable|integer|min:1']);
        $search = trim($request->string('q')->toString());
        $editing = $request->routeIs('knowledge.edit', 'knowledge.create');
        $canPublish = $user->can('publish', Article::class);
        $drafts = $canPublish ? ArticleDrafts::ownedBy($user)->latest('updated_at')->get(['id', 'article_id', 'title', 'menu_title', 'version']) : collect();
        $draft = null;
        if ($editing && $request->filled('draft')) {
            abort_unless($canPublish, 404);
            $draft = ArticleDrafts::ownedBy($user)->where('article_id', $article?->id)->where('id', $request->integer('draft'))->first();
            abort_unless($draft, 404);
        } elseif ($editing && $article?->shared) {
            $draft = ArticleDrafts::ownedBy($user)->where('article_id', $article->id)->first();
        }
        $visible = Article::visibleTo($user);
        $settings = $request->routeIs('knowledge.settings');
        $columns = ['id', 'title', 'menu_title', 'parent_id', 'shared', 'ignore_parent_groups', 'updated_at'];
        if ($canPublish) {
            $columns = [...$columns, 'external_sharing', 'children_external_sharing'];
        }
        $nodes = (clone $visible)->select($columns)
            ->with(['groups' => fn (BelongsToMany $query): BelongsToMany => $query->select('groups.id', 'groups.name')->orderBy('groups.name')])
            ->orderBy('position')->orderBy('title')->orderBy('id')->get()->keyBy('id');
        $activeShares = $canPublish ? ArticleSharing::activeByArticle($nodes) : [];
        $shares = $settings ? ArticleSharing::history($user) : null;
        $showHistory = true;
        if ($canPublish && $article?->shared && ! $editing) {
            $senders = array_keys($activeShares[$article->id] ?? []);
            $showHistory = ! $senders || $request->boolean('history', true);
            $shares = ArticleSharing::history($user, $article, $showHistory ? null : $senders);
        }
        $path = collect();
        $parent = $nodes->get($draft ? $draft->parent_id : $request->integer('parent'));
        $current = $article ?? $parent;
        while ($current && ! $path->has($current->id)) {
            $path->prepend($current, (string) $current->id);
            $current = $draft && $current === $article ? $parent : $nodes->get($current->parent_id);
        }
        $results = $nodes;
        if ($search !== '') {
            $matches = $visible->where(function (Builder $query) use ($search): void {
                $query->where('title', 'like', '%'.$search.'%')
                    ->orWhere('menu_title', 'like', '%'.$search.'%')
                    ->orWhere('body', 'like', '%'.$search.'%');
            })->pluck('id');
            $results = $nodes->only($matches->all());
        }
        $archives = collect();
        if ($settings) {
            $archives = Article::query()->where('archived', true)
                ->where(function (Builder $query) use ($user, $canPublish): void {
                    $query->where('user_id', $user->id)->where('shared', false);
                    if ($canPublish) {
                        $query->orWhere('shared', true);
                    }
                })->latest('updated_at')->get(['id', 'title', 'version', 'shared']);
        }
        $linked = $article ? $article->applications()->pluck('applications.id')->all() : [];
        if ($draft) {
            $linked = json_decode($draft->applications, true, flags: JSON_THROW_ON_ERROR);
        }
        $applications = collect();
        if ($editing || $linked) {
            $query = Application::visibleTo($user);
            if (! $editing) {
                $query->whereKey($linked);
            } elseif ($article?->shared) {
                $query->where('visibility', '!=', 'personal');
            }
            $applications = $query->orderBy('name')->get(['id', 'name', 'url', 'visibility']);
        }

        return view('knowledge.index', compact('article', 'editing', 'parent', 'path', 'canPublish', 'nodes', 'search', 'results', 'archives', 'linked', 'applications') + [
            'canShare' => $article && ArticleSharing::allowed($article, $user),
            'shares' => $shares,
            'activeShares' => $activeShares,
            'showHistory' => $showHistory,
            'drafts' => $drafts,
            'draft' => $draft,
            'readerGroups' => $editing && $canPublish ? Group::knowledge()->orderBy('name')->get(['id', 'name']) : collect(),
            'selectedGroups' => $editing && $canPublish ? ArticleDrafts::groupIds($article, $draft) : [],
            'byParent' => $nodes->groupBy(fn (Article $node): int => $nodes->has($node->parent_id) ? $node->parent_id : 0),
        ]);
    }

    private function checkParent(Article $article, ?int $parentId): void
    {
        $seen = [];
        while ($parentId !== null) {
            $parent = Article::query()->lockForUpdate()->find($parentId);
            if (! $parent || $parent->archived || $parent->shared !== $article->shared
                || (! $article->shared && $parent->user_id !== $article->user_id)
                || $parent->id === $article->id || isset($seen[$parentId])) {
                throw ValidationException::withMessages(['parent_id' => 'Choisissez un parent du même espace, en dehors de cette branche.']);
            }
            $seen[$parentId] = true;
            $parentId = $parent->parent_id;
        }
    }

    public function updateFeatured(Request $request): RedirectResponse
    {
        abort_unless(Article::supportsDashboard(), 404);
        $validated = $request->validate([
            'articles' => 'sometimes|array|list',
            'articles.*' => 'integer|min:1|distinct',
        ]);
        $ids = $validated['articles'] ?? [];

        DB::transaction(function () use ($ids): void {
            $articles = DB::table('articles')->where('shared', true)->where('archived', false);
            $available = (clone $articles)->whereIn('id', $ids)->lockForUpdate()->pluck('id');
            if ($available->count() !== count($ids)) {
                throw ValidationException::withMessages(['articles' => 'Une fiche est indisponible. Vérifiez votre sélection.']);
            }

            (clone $articles)->where('featured_on_dashboard', true)->whereNotIn('id', $ids)->update(['featured_on_dashboard' => false]);
            $articles->whereIn('id', $ids)->update(['featured_on_dashboard' => true]);
        }, 3);

        return to_route('dashboard')->with('featured_status', 'Sélection enregistrée.');
    }

    public function archive(Request $request, Article $article): RedirectResponse
    {
        $request->validate(['version' => 'required|integer']);
        DB::transaction(function () use ($request, $article): void {
            $entry = Article::query()->lockForUpdate()->findOrFail($article->id);
            abort_if($entry->version !== $request->integer('version'), 409);
            if (Article::where('parent_id', $entry->id)->exists()) {
                throw ValidationException::withMessages(['parent_id' => 'Déplacez ou archivez les sous-articles avant de continuer.']);
            }
            $entry->parent_id = null;
            $entry->ignore_parent_groups = false;
            $entry->archived = ! $entry->archived;
            if ($entry->archived) {
                if ($entry->featured_on_dashboard) {
                    $entry->featured_on_dashboard = false;
                }
                DB::table('article_shares')->where('article_id', $entry->id)->whereNull('revoked_at')
                    ->update(['revoked_at' => now()]);
            }
            $entry->version++;
            $entry->save();
        });

        return to_route('knowledge.settings')->with('status', $article->archived ? 'Article restauré à la racine.' : 'Article archivé.');
    }

    public function read(Article $article): Response
    {
        return response()->view('knowledge.shared', [
            'article' => $article,
            'body' => Article::renderBody($article->body),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function preview(Request $request): Response
    {
        $request->validate(['body' => 'nullable|string']);

        return response(Article::renderBody($request->input('body')));
    }

    public function discard(Request $request, int $draft): RedirectResponse
    {
        $request->validate(['version' => 'required|integer|min:1']);
        $removed = ArticleDrafts::ownedBy($request->user())->where('id', $draft)
            ->where('version', $request->integer('version'))->delete();
        abort_unless($removed, 404);

        return to_route('knowledge.index')->with('status', 'Brouillon supprimé.');
    }

    public function reorder(Request $request, Article $article): Response
    {
        $request->validate([
            'placement' => 'required|in:before,after,inside,root',
            'target_id' => 'required_unless:placement,root|prohibited_if:placement,root|nullable|integer|min:1',
        ]);
        DB::transaction(function () use ($article, $request): void {
            $user = $request->user();
            $entry = Article::visibleTo($user)->lockForUpdate()->findOrFail($article->id);
            $placement = $request->input('placement');
            $target = null;
            if ($placement !== 'root') {
                $target = Article::visibleTo($user)->lockForUpdate()->findOrFail($request->integer('target_id'));
                if ($entry->is($target) || $target->shared !== $entry->shared) {
                    throw ValidationException::withMessages(['target_id' => 'Choisissez un autre article du même espace.']);
                }
            }

            $parentId = $placement === 'inside' ? $target->id : $target?->parent_id;
            $this->checkParent($entry, $parentId);
            $siblings = Article::visibleTo($user)->where('shared', $entry->shared)->where('parent_id', $parentId)
                ->whereKeyNot($entry->id)->orderBy('position')->orderBy('title')->orderBy('id')
                ->lockForUpdate()->pluck('position', 'id');
            $order = $siblings->keys()->all();
            $index = count($order);
            if (in_array($placement, ['before', 'after'], true)) {
                $index = array_search($target->id, $order, true);
                abort_if($index === false, 409);
                if ($placement === 'after') {
                    $index++;
                }
            }
            array_splice($order, $index, 0, [$entry->id]);
            $changes = ['parent_id' => $parentId];
            if ($parentId === null) {
                $changes['ignore_parent_groups'] = false;
            }
            if ($parentId !== $entry->parent_id) {
                DB::table('article_drafts')->where('article_id', $entry->id)->where('parent_id', $entry->parent_id)
                    ->update($changes);
            }
            foreach ($order as $position => $id) {
                if ($id === $entry->id || $siblings[$id] !== $position) {
                    DB::table('articles')->where('id', $id)->update(['position' => $position] + $changes);
                }
            }
        }, 3);

        return response()->noContent();
    }

    public function save(SaveArticleRequest $request, ?Article $article = null): RedirectResponse|JsonResponse
    {
        $savingDraft = $request->validated('intent') === 'draft'
            || ($request->filled('draft_id') && ! $request->has('intent'));
        $entry = DB::transaction(function () use ($request, $article, $savingDraft): object {
            $entry = $article ? Article::query()->lockForUpdate()->findOrFail($article->id) : new Article;
            $draft = null;
            if ($article?->shared ?? $request->boolean('shared')) {
                $draft = ArticleDrafts::locked($request->user(), $article?->id, $request->integer('draft_id'), $request->integer('draft_version'));
            } else {
                abort_if($savingDraft || $request->filled('draft_id'), 403);
            }
            if ($article) {
                if ($entry->archived || $entry->version !== $request->integer('version')
                    || ($draft && $draft->article_version !== $entry->version)) {
                    throw ValidationException::withMessages(['version' => 'Cet article a changé. Copiez votre texte avant de recharger la page.']);
                }
            } else {
                $entry->user_id = $request->user()->id;
                $entry->shared = $request->boolean('shared');
            }
            if ($request->missing('parent_id')) {
                $entry->parent_id = $draft ? $draft->parent_id : $entry->parent_id;
            } elseif (! $article || ! $request->has('original_parent_id') || $request->integer('original_parent_id') !== $request->integer('parent_id')) {
                $entry->parent_id = $request->integer('parent_id') ?: null;
            }
            $this->checkParent($entry, $entry->parent_id);
            $entry->ignore_parent_groups = $entry->shared && $entry->parent_id !== null
                && $request->validated('ignore_parent_groups', $draft?->ignore_parent_groups ?? $entry->ignore_parent_groups);
            if ($entry->shared) {
                if ($request->has('featured_on_dashboard')) {
                    $featured = $request->boolean('featured_on_dashboard');
                    if (! $request->has('original_featured_on_dashboard') || $featured !== $request->boolean('original_featured_on_dashboard')) {
                        $entry->featured_on_dashboard = $featured;
                    }
                } elseif (isset($draft->featured_on_dashboard)) {
                    $entry->featured_on_dashboard = $draft->featured_on_dashboard;
                }
                foreach (['external_sharing', 'children_external_sharing'] as $field) {
                    $entry->{$field} = match ($request->validated($field)) {
                        'allow' => true,
                        'deny' => false,
                        'inherit' => null,
                        default => $draft ? $draft->{$field} : $entry->{$field},
                    };
                }
            }
            $entry->title = $request->validated('title');
            $entry->menu_title = $request->validated('menu_title', $draft ? $draft->menu_title : $entry->menu_title);
            $entry->body = ArticleContent::forStorage($request->validated('body'));
            $ids = $request->validated('applications', []);
            $allowed = Application::visibleTo($request->user());
            if ($entry->shared) {
                $allowed->where('visibility', '!=', 'personal');
            }
            $available = $allowed->pluck('id');
            $newLinks = array_diff(ArticleContent::applicationLinks($entry->body), ArticleContent::applicationLinks($entry->getOriginal('body')));
            if (array_diff([...$ids, ...$newLinks], $available->all())) {
                throw ValidationException::withMessages(['applications' => 'Vérifiez les applications sélectionnées pour cet espace.']);
            }
            ArticleImages::checkAccess($entry, $request->user());
            $groupIds = $request->validated('audience') === 'all' ? [] :
                ($request->validated('groups') ?? ArticleDrafts::groupIds($entry, $draft));
            if ($groupIds && Group::knowledge()->whereKey($groupIds)->lockForUpdate()->get(['id'])->count() !== count($groupIds)) {
                throw ValidationException::withMessages(['groups' => 'Un groupe sélectionné est introuvable. Actualisez la liste.']);
            }
            if ($savingDraft) {
                return ArticleDrafts::save($request->user(), $entry, $ids, $groupIds, $draft);
            }
            if ($article) {
                $entry->version++;
            }
            if (! $article || $entry->isDirty('parent_id')) {
                $entry->position = (int) Article::visibleTo($request->user())->where('shared', $entry->shared)
                    ->where('parent_id', $entry->parent_id)->max('position') + 1;
            }
            $entry->save();
            if ($entry->shared) {
                $entry->groups()->sync($groupIds);
            }
            ArticleImages::attach($entry, $request->user());
            $existing = $entry->applications()->pluck('applications.id');
            $entry->applications()->sync($existing->diff($available)->concat($ids)->all());
            if ($draft) {
                ArticleDrafts::ownedBy($request->user())->where('id', $draft->id)->delete();
            }

            return $entry;
        }, 3);

        if ($savingDraft) {
            $url = ArticleDrafts::editorUrl($entry);

            return $request->expectsJson()
                ? response()->json(['id' => $entry->id, 'version' => $entry->version, 'url' => $url,
                    'discard' => route('knowledge.draft.discard', $entry->id)])
                : redirect($url)->with('status', 'Brouillon enregistré.');
        }

        return to_route('knowledge.show', $entry)->with('status', $entry->shared ? 'Article publié.' : 'Article enregistré.');
    }
}
