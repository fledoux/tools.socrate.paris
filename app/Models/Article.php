<?php

namespace App\Models;

use App\Services\ArticleContent;
use Database\Factories\ArticleFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Article extends Model
{
    /** @use HasFactory<ArticleFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'shared' => 'boolean', 'archived' => 'boolean', 'ignore_parent_groups' => 'boolean',
            'external_sharing' => 'boolean', 'children_external_sharing' => 'boolean',
            'featured_on_dashboard' => 'boolean',
        ];
    }

    public static function available(): bool
    {
        return once(fn (): bool => Schema::hasTable('articles'));
    }

    public static function supportsDashboard(): bool
    {
        return once(fn (): bool => Schema::hasColumn('articles', 'featured_on_dashboard'));
    }

    public static function visibleTo(User $user): Builder
    {
        $admin = $user->can('publish', self::class);

        return self::query()->where('archived', false)->where(function (Builder $query) use ($user, $admin): void {
            $query->where(['shared' => false, 'user_id' => $user->id]);
            if ($admin) {
                $query->orWhere('shared', true);
            } else {
                $query->orWhereIntegerInRaw('articles.id', self::readableBranchIds($user));
            }
        });
    }

    /** @return list<int> */
    private static function readableBranchIds(User $user): array
    {
        $memberships = DB::table('group_user')->where('user_id', $user->id)->select('group_id');
        $articles = self::query()->where('shared', true)->where('archived', false)
            ->where(function (Builder $query) use ($memberships): void {
                $query->whereNotIn('id', DB::table('article_group')->select('article_id'))
                    ->orWhereIn('id', DB::table('article_group')->whereIn('group_id', $memberships)->select('article_id'));
            })->get(['id', 'parent_id', 'ignore_parent_groups']);

        $children = [];
        foreach ($articles as $article) {
            $parentId = $article->ignore_parent_groups ? null : $article->parent_id;
            $children[$parentId ?? 0][] = $article->id;
        }

        $visible = $children[0] ?? [];
        for ($i = 0; $i < count($visible); $i++) {
            foreach ($children[$visible[$i]] ?? [] as $child) {
                $visible[] = $child;
            }
        }

        return $visible;
    }

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class);
    }

    public function applications(): BelongsToMany
    {
        return $this->belongsToMany(Application::class);
    }

    public static function renderBody(?string $body): string
    {
        return ArticleContent::render($body);
    }
}
