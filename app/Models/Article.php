<?php

namespace App\Models;

use App\Services\ArticleContent;
use Database\Factories\ArticleFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Schema;

class Article extends Model
{
    /** @use HasFactory<ArticleFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['shared' => 'boolean', 'archived' => 'boolean'];
    }

    public static function available(): bool
    {
        return once(fn (): bool => Schema::hasTable('articles'));
    }

    public static function visibleTo(User $user): Builder
    {
        return self::query()->where('archived', false)->where(function (Builder $query) use ($user): void {
            $query->where('shared', true)->orWhere('user_id', $user->id);
        });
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
