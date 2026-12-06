<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveHomeRequest;
use App\Http\Resources\DeviceResource;
use App\Models\{Device, Home, User};
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Arr;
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
	 * @return RedirectResponse
	 */
	public function store(SaveHomeRequest $request): RedirectResponse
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

		return redirect()->route('homes.show', $home);
	}

	/**
	 * Show the home's devices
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
			'home'			=> $this->home_props($request, $home),
			'homes'			=> $request->user()->homes()->orderBy('homes.name')->get(['homes.id', 'homes.name']),
			'rooms'			=> fn() => $home->rooms()->orderBy('name')->get(['id', 'name']),
			'devices'		=> fn() => DeviceResource::collection(
				$home->devices()->with('abilities', 'states', 'board.channel')->orderBy('devices.name')->get()
			)->resolve($request),
			'device_types'	=> $this->device_types(),
			'abilities'		=> $this->abilities(),
		]);
	}

	/**
	 * Show the home's settings: its name and rooms
	 *
	 * @param Request $request
	 * @param Home $home
	 * @return Response
	 */
	public function edit(Request $request, Home $home): Response
	{
		Gate::authorize('view', $home);

		return Inertia::render('Homes/Edit', [
			'home'			=> $this->home_props($request, $home),
			'rooms'			=> $home->rooms()->orderBy('name')->get(['id', 'name']),
			'devices'		=> $home->devices()->orderBy('devices.name')->get()->map(fn(Device $device) => [
				'uuid'		=> $device->uuid,
				'name'		=> $device->name,
				'type'		=> $device->type,
				'room_id'	=> $device->room_id,
			]),
			'device_types'	=> $this->device_types(),
		]);
	}

	/**
	 * Rename the home
	 *
	 * @param SaveHomeRequest $request
	 * @param Home $home
	 * @return RedirectResponse
	 */
	public function update(SaveHomeRequest $request, Home $home): RedirectResponse
	{
		$home->update($request->validated());

		return back();
	}

	/**
	 * Get the home as the pages see it
	 *
	 * @param Request $request
	 * @param Home $home
	 * @return array{id: int, name: string, can_manage: bool}
	 */
	private function home_props(Request $request, Home $home): array
	{
		return [
			'id'			=> $home->id,
			'name'			=> $home->name,
			'can_manage'	=> $request->user()->can('update', $home),
		];
	}

	/**
	 * Get how each device type is shown, keyed by the type
	 *
	 * @return array<int, array{name: string, group: string, icon: string, tone: string}>
	 */
	private function device_types(): array
	{
		return array_map(fn($type) => Arr::only($type, ['name', 'group', 'icon', 'tone']), config('device.types', []));
	}

	/**
	 * Get how each ability is controlled, keyed by its state field
	 *
	 * A mode ability also gets its settings, in order, to pick from.
	 *
	 * @return array<string, array{type: string, min?: int, max?: int, control: array, options?: array}>
	 */
	private function abilities(): array
	{
		return collect(config('device.abilities', []))
			->mapWithKeys(function ($ability) {
				$control	= Arr::only($ability, ['type', 'min', 'max', 'control']);
				$settings	= config("modes.{$ability['field']}");

				if ($settings) {
					$control['options'] = collect($settings)->map(fn($label, $value) => compact('value', 'label'))->values()->all();
				}

				return [$ability['field'] => $control];
			})
			->all();
	}
}
