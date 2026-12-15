<?php

namespace App\Services;

use App\Models\Article;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ArticleImages
{
    public static function response(string $path): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public static function url(string $id): string
    {
        return route('knowledge.images.show', ['image' => $id], false);
    }

    public static function isLocal(string $src): bool
    {
        $id = basename($src);

        return Str::isUuid($id) && $src === self::url($id);
    }

    /** @return list<string> */
    public static function ids(?string $body): array
    {
        preg_match_all('~<img src="([^"]+)"~', $body ?? '', $matches);

        return array_values(array_unique(array_map('basename', array_filter($matches[1], self::isLocal(...)))));
    }

    public static function checkAccess(Article $article, User $user): void
    {
        $ids = self::ids($article->body);
        if (! $ids) {
            return;
        }

        $images = DB::table('article_images')->whereIn('id', $ids)->lockForUpdate()->get();
        $allowed = $images->every(fn (object $image): bool => ($article->exists && $image->article_id === $article->id)
            || ($image->article_id === null && $image->user_id === $user->id));

        if (! $allowed || $images->count() !== count($ids)) {
            throw ValidationException::withMessages(['body' => 'Une image est indisponible pour cet article. Insérez-la de nouveau.']);
        }
    }

    public static function attach(Article $article, User $user): void
    {
        DB::table('article_images')->whereIn('id', self::ids($article->body))
            ->where('user_id', $user->id)->whereNull('article_id')->update(['article_id' => $article->id]);
    }
}
