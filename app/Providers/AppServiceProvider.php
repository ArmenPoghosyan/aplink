<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\{URL, Vite};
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
        // In every environment while TELESCOPE_ENABLED is on. Outside local, only the users the
        // viewTelescope gate (TelescopeServiceProvider) lets in can open it.
        if (config('telescope.enabled') && class_exists(\Laravel\Telescope\TelescopeServiceProvider::class)) {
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

        // The link names the user by uuid, as every other request does
        VerifyEmail::createUrlUsing(fn (User $user) => URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(config('auth.verification.expire', 60)),
            ['uuid' => $user->uuid, 'hash' => sha1($user->getEmailForVerification())],
        ));

        // The access an assistant like Claude asks for through the MCP server (routes/ai.php)
        Passport::tokensCan([
            'mcp:use' => 'See and control the devices in your homes',
        ]);

        Passport::authorizationView(
            fn (array $parameters) => Inertia::render('Auth/Authorize', [
                'client' => $parameters['client'],
                'user' => $parameters['user']->only('uuid', 'name', 'email'),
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
