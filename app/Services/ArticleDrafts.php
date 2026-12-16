<?php

namespace App\Services;

use App\Models\Article;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ArticleDrafts
{
    public static function ownedBy(User $user): Builder
    {
        return DB::table('article_drafts')->where('user_id', $user->id);
    }

    public static function editorUrl(object $draft): string
    {
        return $draft->article_id
            ? route('knowledge.edit', $draft->article_id)
            : route('knowledge.create', ['draft' => $draft->id]);
    }

    public static function locked(User $user, ?int $articleId, int $id, int $version): ?object
    {
        if (! $id && ! $articleId) {
            return null;
        }

        $query = self::ownedBy($user)->where('article_id', $articleId)->lockForUpdate();
        $draft = $id ? $query->where('id', $id)->first() : $query->first();
        abort_if($id && ! $draft, 404);
        if ($draft && (! $id || $draft->version !== $version)) {
            throw ValidationException::withMessages(['draft_version' => 'Le brouillon a changé dans un autre onglet. Copiez votre texte avant de recharger.']);
        }

        return $draft;
    }

    /** @return list<int> */
    public static function groupIds(?Article $article, ?object $draft): array
    {
        if ($draft) {
            return DB::table('article_draft_group')->where('article_draft_id', $draft->id)->pluck('group_id')->all();
        }

        return $article?->exists ? $article->groups()->pluck('groups.id')->all() : [];
    }

    /**
     * @param  list<int|string>  $applications
     * @param  list<int|string>  $groups
     */
    public static function save(User $user, Article $entry, array $applications, array $groups, ?object $draft): object
    {
        $data = [
            'title' => $entry->title,
            'menu_title' => $entry->menu_title,
            'body' => $entry->body,
            'parent_id' => $entry->parent_id,
            'ignore_parent_groups' => $entry->ignore_parent_groups,
            'featured_on_dashboard' => $entry->isDirty('featured_on_dashboard') ? $entry->featured_on_dashboard : null,
            'external_sharing' => $entry->external_sharing,
            'children_external_sharing' => $entry->children_external_sharing,
            'applications' => json_encode(array_values($applications), JSON_THROW_ON_ERROR),
            'updated_at' => now(),
            'version' => ($draft?->version ?? 0) + 1,
        ];

        if ($draft) {
            $id = $draft->id;
            self::ownedBy($user)->where('id', $id)->update($data);
        } else {
            $id = DB::table('article_drafts')->insertGetId($data + [
                'user_id' => $user->id,
                'article_id' => $entry->id,
                'article_version' => $entry->version,
                'created_at' => now(),
            ]);
        }

        DB::table('article_draft_group')->where('article_draft_id', $id)->delete();
        if ($groups) {
            DB::table('article_draft_group')->insert(array_map(
                fn (int|string $group): array => ['article_draft_id' => $id, 'group_id' => $group], $groups
            ));
        }

        return (object) ['id' => $id, 'article_id' => $entry->id, 'version' => $data['version']];
    }
}
