<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

class SaveApplicationRequest extends FormRequest
{
    public function shared(): bool
    {
        return $this->routeIs('applications.admin.*') || ($this->route('application') && $this->route('application')->visibility !== 'personal');
    }

    public function authorize(): bool
    {
        return ! $this->shared() || $this->user()->can('manage-applications');
    }

    public function rules(): array
    {
        $url = ['bail', 'string', 'max:2048', 'url:http,https', function (string $attribute, mixed $value, Closure $fail): void {
            if (! parse_url($value, PHP_URL_HOST) || parse_url($value, PHP_URL_USER) !== null || str_contains($value, '\\') || preg_match('/(?:[?&#])(?:password|passwd|token|access_token|api_key)=/i', urldecode($value))) {
                $fail('Utilisez une adresse sans identifiants ni jetons.');
            }
        }];
        $rules = [
            'name' => 'required|string|max:120', 'description' => 'required|string|max:255', 'details' => 'nullable|string|max:5000',
            'url' => [$this->shared() && $this->input('status') === 'draft' ? 'nullable' : 'required', ...$url],
            'documentation' => ['nullable', ...$url], 'category_id' => 'required|integer|exists:application_categories,id',
            'logo' => 'nullable|image|mimes:jpg,png,webp|max:256|dimensions:max_width=1024,max_height=1024',
            'favicon' => 'sometimes|boolean', 'remove_logo' => 'sometimes|boolean',
        ];
        if ($this->shared()) {
            $current = $this->route('application')?->status;
            $statuses = match ($current) {
                'pending' => 'pending,published,rejected',
                'rejected' => 'published,archived',
                default => 'draft,published,archived',
            };
            $rules += [
                'visibility' => 'required|in:agency,group',
                'status' => 'required|in:'.$statuses,
                'reason' => 'nullable|required_if:status,rejected|string|max:1000',
                'forced_favorite' => 'sometimes|boolean',
                'active' => 'sometimes|boolean', 'position' => 'required|integer|min:0|max:1000000',
                'agencies' => 'required_if:visibility,agency|array', 'agencies.*' => 'integer|distinct|exists:agencies,id',
                'groups' => 'sometimes|array', 'groups.*' => 'integer|distinct|exists:groups,id,knowledge_only,0',
            ];
        }

        return $rules;
    }
}
