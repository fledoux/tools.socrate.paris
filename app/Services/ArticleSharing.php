<?php

namespace App\Services;

use App\Models\Article;
use App\Models\Group;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ArticleSharing
{
    public const DURATIONS = [
        '1h' => '1 heure',
        '1d' => '1 jour',
        '7d' => '7 jours',
        '15d' => '15 jours',
        'never' => 'Indéfiniment',
    ];

    public static function allowed(Article $article, User $sender): bool
    {
        if (! $article->shared || $article->archived) {
            return false;
        }

        return $sender->can('publish', Article::class) || self::allowsReaders($article);
    }

    private static function allowsReaders(Article $article, ?Collection $nodes = null): bool
    {
        $rule = $article->external_sharing;
        $seen = [$article->id => true];
        while ($rule === null && $article->parent_id !== null) {
            if (isset($seen[$article->parent_id])) {
                return false;
            }
            $article = $nodes ? $nodes->get($article->parent_id) : Article::query()->where('archived', false)
                ->find($article->parent_id, ['id', 'shared', 'parent_id', 'external_sharing', 'children_external_sharing']);
            if (! $article?->shared) {
                return false;
            }
            $seen[$article->id] = true;
            $rule = $article->children_external_sharing ?? $article->external_sharing;
        }

        return (bool) $rule;
    }

    private static function unexpired(Builder $query): Builder
    {
        return $query->whereNull('s.revoked_at')->whereNotNull('s.user_id')
            ->where(fn (Builder $query): Builder => $query->whereNull('s.expires_at')->orWhere('s.expires_at', '>', now()));
    }

    public static function resolve(string $token, bool $withContent = true, bool $recordRevokedAttempt = false): Article
    {
        $hash = hash('sha256', $token);
        $share = self::unexpired(DB::table('article_shares as s'))
            ->where('s.token_hash', $hash)->first(['article_id', 'user_id']);
        if (! $share && $recordRevokedAttempt) {
            DB::table('article_share_views')->insertUsing(
                ['article_share_id', 'viewed_at', 'revoked'],
                DB::table('article_shares')->where('token_hash', $hash)->whereNotNull('revoked_at')
                    ->selectRaw('id, ?, 1', [now()])
            );
        }
        abort_unless($share, 404);

        $columns = ['id', 'shared', 'archived', 'parent_id', 'external_sharing'];
        if ($withContent) {
            $columns = [...$columns, 'title', 'body'];
        }
        $article = Article::query()->findOrFail($share->article_id, $columns);
        $sender = User::find($share->user_id);
        abort_unless($sender?->can('view', $article) && self::allowed($article, $sender), 404);

        return $article;
    }

    /**
     * @param  Collection<int, Article>  $nodes  Published tree with reader groups, indexed by article.
     * @return array<int, array<int, int>> Active link counts by article and sender.
     */
    public static function activeByArticle(Collection $nodes): array
    {
        $counts = self::unexpired(DB::table('article_shares as s'))
            ->select('s.article_id', 's.user_id')->selectRaw('count(*) as total')
            ->groupBy('s.article_id', 's.user_id')->get();
        if ($counts->isEmpty()) {
            return [];
        }

        $senders = User::query()->with('groups:id,slug')->whereKey($counts->pluck('user_id')->unique()->all())
            ->get(['id'])->keyBy('id');
        $active = [];
        foreach ($counts as $count) {
            $article = $nodes->get($count->article_id);
            $sender = $senders->get($count->user_id);
            if (! $article?->shared || ! $sender) {
                continue;
            }
            if ($sender->groups->contains('slug', Group::ADMIN)
                || (self::allowsReaders($article, $nodes) && self::hasGroupAccess($article, $sender, $nodes))) {
                $active[$article->id][$sender->id] = (int) $count->total;
            }
        }

        return $active;
    }

    private static function hasGroupAccess(Article $article, User $sender, Collection $nodes): bool
    {
        $seen = [];
        while ($article?->shared && ! isset($seen[$article->id])) {
            if ($article->groups->isNotEmpty() && $article->groups->intersect($sender->groups)->isEmpty()) {
                return false;
            }
            if ($article->ignore_parent_groups || $article->parent_id === null) {
                return true;
            }
            $seen[$article->id] = true;
            $article = $nodes->get($article->parent_id);
        }

        return false;
    }

    /** @param  list<int>|null  $activeSenders */
    public static function history(User $user, ?Article $article = null, ?array $activeSenders = null): Paginator
    {
        $query = DB::table('article_shares as s')
            ->join('articles as a', 's.article_id', '=', 'a.id')
            ->leftJoin('users as u', 's.user_id', '=', 'u.id')
            ->select(['s.id', 's.article_id', 's.user_id', 's.recipient_email', 's.sender_email', 's.created_at',
                's.expires_at', 's.revoked_at', 's.views',
                'a.title', 'a.archived', 'u.name as sender_name']);
        if (! $user->can('publish', Article::class)) {
            $query->where('s.user_id', $user->id)->whereIn('s.article_id', Article::visibleTo($user)->select('id'));
        }
        if ($article) {
            $query->where('s.article_id', $article->id);
            if ($activeSenders !== null) {
                self::unexpired($query)->whereIn('s.user_id', $activeSenders);
            }
        }

        $shares = $query->orderByDesc('s.id')->simplePaginate(20, ['*'], 'shares')->fragment('share-history');
        if ($shares->isNotEmpty()) {
            $views = DB::table('article_share_views')
                ->whereIn('article_share_id', $shares->getCollection()->pluck('id'))
                ->orderByDesc('viewed_at')->orderByDesc('id')
                ->get(['article_share_id', 'viewed_at', 'revoked'])
                ->groupBy('article_share_id');
            foreach ($shares as $share) {
                [$denied, $successful] = $views->get($share->id, collect())->partition('revoked');
                $share->deniedTimes = $denied->pluck('viewed_at');
                $share->viewTimes = $successful->pluck('viewed_at');
                $share->views = max((int) $share->views, $share->viewTimes->count());
            }
        }
        if ($activeSenders !== null) {
            $shares->appends(['history' => 0]);
        }

        return $shares;
    }
}
