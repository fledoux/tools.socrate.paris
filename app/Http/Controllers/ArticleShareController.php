<?php

namespace App\Http\Controllers;

use App\Mail\ArticleInvitation;
use App\Models\Article;
use App\Services\ArticleSharing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class ArticleShareController extends Controller
{
    public function store(Request $request, Article $article): RedirectResponse|JsonResponse
    {
        $sender = $request->user();
        abort_unless(ArticleSharing::allowed($article, $sender), 403);
        $data = $request->validate([
            'email' => 'required|string|email:rfc|max:254',
            'duration' => ['required', 'string', Rule::in(array_keys(ArticleSharing::DURATIONS))],
        ], [
            'email.required' => 'Indiquez une adresse e-mail.',
            'email.email' => 'Vérifiez l’adresse e-mail du destinataire.',
            'duration.required' => 'Choisissez une durée.',
            'duration.in' => 'Choisissez une durée proposée.',
        ]);

        $created = now();
        $expires = match ($data['duration']) {
            '1h' => $created->copy()->addHour(),
            '1d' => $created->copy()->addDay(),
            '7d' => $created->copy()->addDays(7),
            '15d' => $created->copy()->addDays(15),
            'never' => null,
        };
        $token = (string) Str::uuid();
        $link = rtrim(config('app.url'), '/').route('shared-article.show', $token, false);
        $id = DB::table('article_shares')->insertGetId([
            'article_id' => $article->id,
            'user_id' => $sender->id,
            'sender_email' => $sender->email,
            'recipient_email' => $data['email'],
            'token_hash' => hash('sha256', $token),
            'created_at' => $created,
            'expires_at' => $expires,
        ]);

        try {
            Mail::to($data['email'])->send(new ArticleInvitation($article->title, $sender->email, $link, $expires));
        } catch (Throwable $exception) {
            DB::table('article_shares')->where('id', $id)->delete();
            report($exception);

            $error = 'Envoi impossible. Vérifiez l’adresse ou réessayez plus tard.';
            if ($request->expectsJson()) {
                return response()->json(['errors' => ['email' => [$error]]], 502);
            }

            return to_route('knowledge.show', $article)->withInput($data)->withErrors(['email' => $error]);
        }

        $status = 'Lien envoyé à '.$data['email'].'.';
        if ($request->expectsJson()) {
            return response()->json(['message' => $status], 201);
        }

        return to_route('knowledge.show', $article)->with('share_status', $status);
    }

    public function destroy(Request $request, Article $article, int $share): RedirectResponse
    {
        $admin = $request->user()->can('publish', Article::class);
        $query = DB::table('article_shares')->where('article_id', $article->id)->where('id', $share);
        if (! $admin) {
            $query->where('user_id', $request->user()->id);
        }
        abort_unless($query->whereNull('revoked_at')->update(['revoked_at' => now()]), 404);

        return $this->backToHistory($request, $article, 'Lien révoqué.');
    }

    public function purge(Request $request, Article $article, int $share): RedirectResponse
    {
        $deleted = DB::table('article_shares')->where('article_id', $article->id)
            ->where('id', $share)->whereNotNull('revoked_at')->delete();
        abort_unless($deleted, 404);

        return $this->backToHistory($request, $article, 'Lien révoqué supprimé de l’historique.');
    }

    private function backToHistory(Request $request, Article $article, string $message): RedirectResponse
    {
        $page = $request->integer('shares', 1);
        $params = $page > 1 ? ['shares' => $page] : [];
        if ($request->boolean('from_article') && $request->user()->can('publish', Article::class) && ! $article->archived) {
            if (! $request->boolean('history', true)) {
                $params = ['history' => 0];
            }

            return to_route('knowledge.show', ['article' => $article, ...$params])->with('share_status', $message);
        }

        return to_route('knowledge.settings', $params)->with('status', $message);
    }
}
