<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user(),
            ],
            'current_home' => fn () => $request->user()
                ?->current_home($request->session()->get('home_id'))
                ?->only('id', 'name'),
            // The header switches between them, each shown with its counts
            'homes' => fn () => $request->user()
                ?->homes()
                ->select(['homes.id', 'homes.name'])
                ->withCount([
                    'rooms',
                    'devices',
                    'devices as offline_devices_count' => fn ($query) => $query->where('boards.is_online', false),
                ])
                ->orderBy('homes.name')
                ->get() ?? [],
        ];
    }
}
