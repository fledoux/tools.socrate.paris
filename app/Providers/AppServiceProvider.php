<?php

namespace App\Providers;

use App\Models\Application;
use App\Models\Article;
use App\Models\Group;
use App\Models\User;
use Aws\Ses\SesClient;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as BladeView;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(SesClient::class, function (): SesClient {
            $ses = config('services.ses');
            $options = [
                'version' => '2010-12-01',
                'region' => $ses['region'],
                'retries' => 0,
                'http' => ['connect_timeout' => 5, 'timeout' => 20],
            ];

            if (filled($ses['key']) && filled($ses['secret'])) {
                $options['credentials'] = [
                    'key' => $ses['key'],
                    'secret' => $ses['secret'],
                    'token' => $ses['token'] ?: null,
                ];
            }

            return new SesClient($options);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('manage-groups', fn (User $user): bool => $user->belongsToGroup(Group::ADMIN));
        Gate::define('manage-applications', fn (User $user): bool => $user->belongsToGroup(Group::ADMIN));
        Gate::define('edit-application', fn (User $user, Application $application): bool => $application->visibility === 'personal' ? $application->user_id === $user->id : $user->can('manage-applications'));
        Gate::define('view-application', fn (User $user, Application $application): bool => Application::visibleTo($user)->whereKey($application->id)->exists());
        Gate::define('manage-xerox-catalog', fn (User $user): bool => $user->belongsToGroup(Group::ADMIN));
        Gate::define('manage-xerox-orders', fn (User $user): bool => $user->belongsToGroup(Group::ADMIN));
        Gate::define('place-xerox-orders', fn (User $user): bool => config('xerox.orders_enabled', false) && $user->can('manage-xerox-orders'));

        View::composer('dashboard', function (BladeView $view): void {
            $user = request()->user();
            $ids = Application::favoriteIds($user);
            $favorites = $ids->isEmpty() ? collect() : Application::visibleTo($user)
                ->whereKey($ids->all())
                ->get()
                ->keyBy('id');

            $knowledgeAvailable = Article::available();
            $canManageFeatured = false;
            $dashboardArticles = collect();
            if ($knowledgeAvailable && Article::supportsDashboard()) {
                $canManageFeatured = $user->can('publish', Article::class);
                $articles = Article::visibleTo($user)->where('shared', true);
                if (! $canManageFeatured) {
                    $articles->where('featured_on_dashboard', true);
                }
                $dashboardArticles = $articles->orderBy('title')->orderBy('id')
                    ->get(['id', 'title', 'parent_id', 'featured_on_dashboard'])->keyBy('id');
            }

            $view->with(compact('knowledgeAvailable', 'canManageFeatured', 'dashboardArticles'));
            $view->with('featuredArticles', $dashboardArticles->where('featured_on_dashboard', true));
            $view->with('favoriteApplications', $ids->map(fn (int $id): ?Application => $favorites->get($id))->filter());
        });

        View::composer('partials.navigation', function (BladeView $view): void {
            $user = request()->user();
            $view->with('navigationSuffix', $user === null ? '' : ($user->belongsToGroup(Group::ADMIN) ? ' — Admin' : ' — '.$user->first_name));
        });
    }
}
