<?php

namespace App\Http\Requests;

use App\Models\Article;
use Illuminate\Foundation\Http\FormRequest;

class SaveArticleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $article = $this->route('article');
        if ($article) {
            return ! $article->archived && $this->user()->can('update', $article);
        }

        return ! $this->boolean('shared') || $this->user()->can('publish', Article::class);
    }

    public function rules(): array
    {
        $shared = $this->route('article')?->shared ?? $this->boolean('shared');

        return [
            'title' => 'required|string|max:180',
            'menu_title' => 'nullable|string|max:60',
            'body' => 'nullable|string',
            'parent_id' => 'nullable|integer|min:1',
            'shared' => $this->route('article') ? 'prohibited' : 'sometimes|boolean',
            'intent' => 'sometimes|in:draft,publish',
            'draft_id' => 'nullable|integer|min:1',
            'draft_version' => 'required_with:draft_id|nullable|integer|min:1',
            'original_parent_id' => 'nullable|integer|min:1',
            'version' => $this->route('article') ? 'required|integer|min:1' : 'prohibited',
            'applications' => 'sometimes|array|max:100',
            'applications.*' => 'integer|distinct|min:1',
            'audience' => $shared ? 'sometimes|in:all,groups' : 'prohibited',
            'ignore_parent_groups' => $shared ? 'sometimes|boolean' : 'prohibited',
            'featured_on_dashboard' => $shared ? 'sometimes|boolean' : 'prohibited',
            'original_featured_on_dashboard' => $shared ? 'sometimes|boolean' : 'prohibited',
            'external_sharing' => $shared ? 'sometimes|required|string|in:inherit,allow,deny' : 'prohibited',
            'children_external_sharing' => $shared ? 'sometimes|required|string|in:inherit,allow,deny' : 'prohibited',
            'groups' => $shared ? 'required_if:audience,groups|prohibited_if:audience,all|array|min:1' : 'prohibited',
            'groups.*' => 'integer|distinct|exists:groups,id,knowledge_only,1',
        ];
    }

    public function messages(): array
    {
        return [
            'menu_title.max' => 'Le titre du menu est limité à 60 caractères.',
            'groups.required_if' => 'Sélectionnez au moins un groupe ou choisissez Tous.',
            'groups.*.exists' => 'Ce groupe de lecture est introuvable. Actualisez la liste.',
        ];
    }
}
