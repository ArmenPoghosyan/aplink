<?php

namespace App\Providers;

use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;
use Laravel\Passport\Passport;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        if ($this->app->environment('local') && class_exists(\Laravel\Telescope\TelescopeServiceProvider::class)) {
            $this->app->register(\Laravel\Telescope\TelescopeServiceProvider::class);
            $this->app->register(TelescopeServiceProvider::class);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        // The access an assistant like Claude asks for through the MCP server (routes/ai.php)
        Passport::tokensCan([
            'mcp:use' => 'See and control the devices in your homes',
        ]);

        Passport::authorizationView(
            fn (array $parameters) => Inertia::render('Auth/Authorize', [
                'client' => $parameters['client'],
                'user' => $parameters['user'],
                'scopes' => $parameters['scopes'],
                'authToken' => $parameters['authToken'],
                'state' => $parameters['request']->query('state', ''),
                'csrfToken' => csrf_token(),
                // Any app may register itself for MCP, so the user sees where the access goes
                'redirect_host' => parse_url(
                    $parameters['request']->query('redirect_uri') ?? $parameters['client']->redirect_uris[0] ?? '',
                    PHP_URL_HOST,
                ),
            ])
        );
    }
}
