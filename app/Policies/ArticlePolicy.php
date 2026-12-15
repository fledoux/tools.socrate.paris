<?php

namespace App\Policies;

use App\Models\Article;
use App\Models\Group;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ArticlePolicy
{
    public function publish(User $user): bool
    {
        return $user->belongsToGroup(Group::ADMIN);
    }

    public function view(User $user, Article $article): Response
    {
        return ! $article->archived && ($article->shared || $article->user_id === $user->id)
            ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, Article $article): Response
    {
        if ($article->shared) {
            return $this->publish($user) ? Response::allow() : Response::deny();
        }

        return $article->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
