<?php

namespace App\Services;

use App\Models\Article;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SupportRequestForm
{
    public function __construct(private ?Article $article = null) {}

    public static function fromSubmission(Request $request): self
    {
        if (! $request->query->has('article')) {
            return new self;
        }

        $id = filter_var($request->query('article'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);

        $article = Article::visibleTo($request->user())
            ->where('shared', true)->findOrFail($id);

        return new self($article);
    }

    public function isArticleQuestion(): bool
    {
        return $this->article !== null;
    }

    public function tokenKey(): string
    {
        return $this->article ? 'article_support_tokens.'.$this->article->id : 'support_request_token';
    }

    public function returnUrl(): string
    {
        return $this->article
            ? route('knowledge.show', $this->article).'#article-support'
            : route('support-request');
    }

    public function description(string $question): string
    {
        return $this->article
            ? $question."\n\nDocumentation : ".route('knowledge.show', $this->article)
            : $question;
    }

    /** @return array{supportAvailable: bool, requestToken: string, supportArticle: ?Article, supportAction: string} */
    public function viewData(): array
    {
        $parameters = $this->article ? ['article' => $this->article->id] : [];

        return [
            'supportAvailable' => app(OdooHelpdesk::class)->isConfigured(),
            'requestToken' => session()->remember($this->tokenKey(), fn (): string => Str::random(40)),
            'supportArticle' => $this->article,
            'supportAction' => route('support-request.store', $parameters),
        ];
    }
}
