<?php

namespace App\Http\Controllers;

use App\Http\Resources\DeviceStateChangeResource;
use App\Models\{Ability, DeviceStateChange, Home};
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\Gate;
use Inertia\{Inertia, Response};

class ActivityController extends Controller
{
	//* How many changes one request gets
	private const PAGE = 50;

	/**
	 * Show what happened in the home on show
	 *
	 * The page fetches the changes into its store.
	 *
	 * @return Response
	 */
	public function index(): Response
	{
		return Inertia::render('Activity/Index');
	}

	/**
	 * Get the changes of the home's devices, newest first, a page at a time: what
	 * changed, when, and who changed it
	 *
	 * Readings are left out: each device's charts show them.
	 *
	 * @param Request $request with the cursor of the page before, to get the next one
	 * @param Home $home
	 * @return JsonResponse
	 */
	public function changes(Request $request, Home $home): JsonResponse
	{
		Gate::authorize('view', $home);

		//* By the settings, not without the readings, so only their rows are read, through
		//* the (device, field, time) index, and not the readings sampled every minute
		$page = DeviceStateChange::whereIn('device_id', $home->devices()->pluck('devices.id'))
			->whereIn('field', Ability::setting_fields())
			->with('device:id,uuid,name', 'user:id,uuid,name', 'automation:id,uuid,name,is_scene')
			->orderByDesc('created_at')
			->orderByDesc('id')
			->cursorPaginate(self::PAGE);

		return success([
			'changes'	=> DeviceStateChangeResource::collection($page->items())->resolve($request),
			'cursor'	=> $page->nextCursor()?->encode(),
		]);
	}
}
