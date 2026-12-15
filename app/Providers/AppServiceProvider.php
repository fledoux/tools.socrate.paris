<?php

namespace App\Providers;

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
        Gate::define('manage-xerox-catalog', fn (User $user): bool => $user->belongsToGroup(Group::ADMIN));
        Gate::define('manage-xerox-orders', fn (User $user): bool => $user->belongsToGroup(Group::ADMIN));

        View::composer('partials.navigation', function (BladeView $view): void {
            $user = request()->user();
            $view->with('navigationSuffix', $user === null ? '' : ($user->belongsToGroup(Group::ADMIN) ? ' — Admin' : ' — '.$user->first_name));
        });
    }
}
