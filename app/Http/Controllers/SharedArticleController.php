<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Services\ArticleImages;
use App\Services\ArticleSharing;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SharedArticleController extends Controller
{
    public function show(Request $request, string $token): Response
    {
        $article = ArticleSharing::resolve($token, recordRevokedAttempt: $request->isMethod('GET') && ! $request->prefetch());
        $body = Article::renderBody($article->body);
        $body = preg_replace_callback('~<img src="([^"]+)"~', static function (array $matches) use ($token): string {
            $url = route('shared-article.image', [$token, basename($matches[1])], false);

            return '<img src="'.e($url).'"';
        }, $body);

        return response()->view('knowledge.shared', compact('article', 'body', 'token'), 200, [
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
            'X-Frame-Options' => 'DENY',
        ]);
    }

    public function image(string $token, string $image): StreamedResponse
    {
        $article = ArticleSharing::resolve($token);
        abort_unless(in_array($image, ArticleImages::ids($article->body), true), 404);
        $path = DB::table('article_images')->where('article_id', $article->id)->where('id', $image)->value('path');
        abort_unless($path, 404);

        return ArticleImages::response($path);
    }

    public function viewed(string $token): Response
    {
        ArticleSharing::resolve($token, withContent: false);
        DB::transaction(function () use ($token): void {
            $time = now();
            $hash = hash('sha256', $token);
            $updated = DB::update('UPDATE article_shares SET views = views + 1,
                first_viewed_at = COALESCE(first_viewed_at, ?), last_viewed_at = ?
                WHERE token_hash = ? AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at > ?)',
                [$time, $time, $hash, $time]);
            abort_unless($updated, 404);

            DB::table('article_share_views')->insertUsing(
                ['article_share_id', 'viewed_at'],
                DB::table('article_shares')->select('id', 'last_viewed_at')->where('token_hash', $hash)
            );
        });

        return response()->noContent();
    }
}
