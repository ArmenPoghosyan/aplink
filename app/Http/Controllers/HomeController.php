<?php

namespace App\Http\Controllers;

use App\Events\DataChanged;
use App\Http\Requests\{LayoutTilesRequest, SaveHomeRequest};
use App\Http\Resources\HomeResource;
use App\Models\{Automation, Device, Home, User};
use Illuminate\Http\{JsonResponse, RedirectResponse, Request};
use Illuminate\Support\Facades\{DB, Gate};
use Inertia\{Inertia, Response};

class HomeController extends Controller
{
	/**
	 * Open the home the user looked at last
	 *
	 * @param Request $request
	 * @return RedirectResponse
	 */
	public function index(Request $request): RedirectResponse
	{
		$home = $request->user()->current_home($request->session()->get('home_id'));

		return redirect()->route('homes.show', $home);
	}

	/**
	 * Show the form to create a home
	 *
	 * @param Request $request
	 * @return Response
	 */
	public function create(Request $request): Response
	{
		return Inertia::render('Homes/Create', [
			'is_first_home'	=> !$request->user()->homes()->exists(),
		]);
	}

	/**
	 * Create a home owned by the user
	 *
	 * @param SaveHomeRequest $request
	 * @return JsonResponse
	 */
	public function store(SaveHomeRequest $request): JsonResponse
	{
		$user = $request->user();

		$home = DB::transaction(function () use ($request, $user) {
			$home = Home::create($request->validated());
			$home->users()->attach($user->id, ['is_owner' => true]);

			//* Every device lives in a home, so a new home takes in the boards that have none
			$user->boards()->whereNull('home_id')->update(['home_id' => $home->id]);

			return $home;
		});

		//* The mass update fires no Board events
		User::forget_cached_devices($user->id);

		//* The user's other pages take in the home and the boards it took in
		broadcast(new DataChanged($user->broadcast_channel()))->toOthers();

		return success([
			'home'	=> HomeResource::make($home)->resolve($request),
		]);
	}

	/**
	 * Show the home's devices
	 *
	 * The page finds the home, its rooms and devices in the stores /init fills.
	 *
	 * @param Request $request
	 * @param Home $home
	 * @return Response
	 */
	public function show(Request $request, Home $home): Response
	{
		Gate::authorize('view', $home);

		$request->session()->put('home_id', $home->id);

		return Inertia::render('Homes/Show', [
			'home_uuid'	=> $home->uuid,
		]);
	}

	/**
	 * Show the home's settings: its name and rooms
	 *
	 * The page finds the home, its rooms and devices in the stores /init fills.
	 *
	 * @param Home $home
	 * @return Response
	 */
	public function edit(Home $home): Response
	{
		Gate::authorize('view', $home);

		return Inertia::render('Homes/Edit', [
			'home_uuid'	=> $home->uuid,
		]);
	}

	/**
	 * Rename the home, or set its time zone or location
	 *
	 * The automations' At and Between blocks then go by the new time of day.
	 *
	 * @param SaveHomeRequest $request
	 * @param Home $home
	 * @return JsonResponse
	 */
	public function update(SaveHomeRequest $request, Home $home): JsonResponse
	{
		$home->update($request->validated());

		if ($home->wasChanged(['timezone', 'latitude', 'longitude'])) {
			$home->automations()->get()->each(fn(Automation $automation) => $automation->setRelation('home', $home)->set_timers());
		}

		broadcast(new DataChanged($home->broadcast_channel()))->toOthers();

		return success([
			'home'	=> HomeResource::make($home)->resolve($request),
		]);
	}

	/**
	 * Put a room's devices, scenes and groups, or what's in a group, in their places on its
	 * grid, the same for everyone in the home
	 *
	 * @param LayoutTilesRequest $request
	 * @param Home $home
	 * @return JsonResponse
	 */
	public function layout(LayoutTilesRequest $request, Home $home): JsonResponse
	{
		$scene_uuids = $home->scenes()->pluck('uuid')->flip();
		$group_uuids = $home->groups()->pluck('uuid')->flip();

		DB::transaction(function () use ($request, $home, $scene_uuids, $group_uuids) {
			foreach ($request->places() as $uuid => $place) {
				$tiles = match (true) {
					$scene_uuids->has($uuid)	=> $home->scenes(),
					$group_uuids->has($uuid)	=> $home->groups(),
					default						=> Device::inHome($home),
				};

				//* A mass update leaves the json to be made here
				$tiles->where('uuid', $uuid)->update(['place' => json_encode($place)]);
			}
		});

		broadcast(new DataChanged($home->broadcast_channel()))->toOthers();

		return success();
	}
}
