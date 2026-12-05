<?php

namespace App\Providers;

use App\Services\Workspace;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::define('admin', fn ($user) => $user->role === 'admin');
        Paginator::defaultView('pagination');
        Paginator::defaultSimpleView('pagination');
        Blade::directive('money', fn ($value) => "<?php echo e(\\App\\Services\\Workspace::money($value)); ?>");
        Blade::directive('qty', fn ($value) => "<?php echo e(\\App\\Services\\Workspace::quantity($value)); ?>");
        view()->composer('layout', function ($view) {
            if (auth()->check()) {
                $view->with('workspace', Workspace::settings());
            }
        });
    }
}
