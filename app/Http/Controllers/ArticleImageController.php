<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Services\ArticleImages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ArticleImageController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'image' => 'bail|required|file|max:5120|image|mimes:jpeg,png,webp|dimensions:max_width=4096,max_height=4096',
        ]);

        $id = (string) Str::uuid();
        $path = $request->file('image')->store('knowledge/images', 'local');
        abort_unless($path, 500);

        try {
            DB::table('article_images')->insert([
                'id' => $id,
                'user_id' => $request->user()->id,
                'path' => $path,
                'created_at' => now(),
            ]);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return response()->json(['url' => ArticleImages::url($id)], 201);
    }

    public function show(Request $request, string $image): StreamedResponse
    {
        $file = DB::table('article_images')->where('id', $image)->first();
        abort_unless($file, 404);
        if ($file->article_id === null) {
            abort_unless($file->user_id === $request->user()->id, 404);
        } else {
            $article = Article::findOrFail($file->article_id);
            abort_unless($request->user()->can('view', $article) && in_array($file->id, ArticleImages::ids($article->body), true), 404);
        }

        $disk = Storage::disk('local');
        abort_unless($disk->exists($file->path), 404);

        return $disk->response($file->path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
