<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
	->withRouting(
		web: __DIR__ . '/../routes/web.php',
		api: __DIR__ . '/../routes/api.php',
		commands: __DIR__ . '/../routes/console.php',
		channels: __DIR__ . '/../routes/channels.php',
		health: '/up',
		then: function () {
			Route::domain(config('app.devices_domain'))
				->middleware('device')
				->name('device.')
				->group(base_path('routes/device.php'));

			Route::middleware(['api', 'auth:api'])
				->prefix('cloud')
				->group(base_path('routes/cloud.php'));
		},
	)
	->withMiddleware(function (Middleware $middleware): void {
		$middleware->web(append: [
			\App\Http\Middleware\HandleInertiaRequests::class,
			\Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
		]);

		$middleware->alias([
			'device' => \App\Http\Middleware\AuthenticateDevice::class,
			'has_home' => \App\Http\Middleware\EnsureUserHasHome::class,
		]);
	})
	->withExceptions(function (Exceptions $exceptions): void {
		//* The boards' routes, not their whole domain: the website may share it, and its
		//* visitors who aren't logged in are sent to the login page
		$exceptions->shouldRenderJsonWhen(
			fn(Request $request) => $request->is('api/*', 'cloud/*') || $request->routeIs('device.*') || $request->expectsJson(),
		);
	})->create();
