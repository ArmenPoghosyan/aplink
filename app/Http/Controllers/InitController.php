<?php

namespace App\Http\Controllers;

use App\Helpers\DeviceCatalog;
use App\Http\Resources\{AutomationResource, BoardResource, DeviceResource, HomeResource, RoomResource, TileGroupResource};
use App\Models\{Automation, Device, Room, TileGroup};
use Illuminate\Http\{JsonResponse, Request};

class InitController extends Controller
{
	/**
	 * Get everything the pages show, so the web interface can keep it in its stores
	 *
	 * Asked for when the interface starts, then every few seconds for what changed
	 * elsewhere: states set from Google Assistant, boards going offline.
	 *
	 * @param Request $request
	 * @return JsonResponse
	 */
	public function __invoke(Request $request): JsonResponse
	{
		$user		= $request->user();
		$homes		= $user->homes()->orderBy('homes.name')->get();
		$home_ids	= $homes->modelKeys();

		return success([
			'user'				=> $user->only('uuid', 'name', 'email'),
			//* The home the user looked at last
			//* The app has no session: its first home
			'current_home_uuid'	=> $user->current_home($request->hasSession() ? $request->session()->get('home_id') : null)?->uuid,
			'homes'				=> HomeResource::collection($homes)->resolve($request),
			'rooms'				=> RoomResource::collection(
				Room::whereIn('home_id', $home_ids)->with('home')->orderBy('name')->get()
			)->resolve($request),
			//* The dashboard's groups of devices and scenes
			'groups'			=> TileGroupResource::collection(
				TileGroup::whereIn('home_id', $home_ids)->with('home', 'room')->orderBy('name')->get()
			)->resolve($request),
			//* The devices of the user's homes and of the user's own boards, which may
			//* be in no home yet. In the order they were dragged into, then the new ones by name.
			'devices'			=> DeviceResource::collection(
				Device::whereHas('board', fn($query) => $query->where(
					fn($query) => $query->whereIn('home_id', $home_ids)->orWhere('user_id', $user->id)
				))
					->with('abilities', 'states', 'room', 'tile_group', 'board.home', 'board.channel')
					->orderByRaw('devices.position IS NULL, devices.position, devices.name')
					->get()
			)->resolve($request),
			'automations'		=> AutomationResource::collection(
				Automation::whereIn('home_id', $home_ids)->with('home', 'room', 'tile_group', 'timers')->orderBy('name')->get()
			)->resolve($request),
			'boards'			=> BoardResource::collection(
				$user->boards()->with('home', 'channel')->orderBy('name')->get()
			)->resolve($request),
			'device_types'		=> DeviceCatalog::types(),
			'abilities'			=> DeviceCatalog::abilities(),
			//* The colour families a device can be shown in
			'tones'				=> config('device.tones'),
			'broadcasting'		=> $this->broadcasting(),
		]);
	}

	/**
	 * Get where the pages connect to hear about changes: Reverb, as the server's .env
	 * sets it, as the built pages can't know it
	 *
	 * @return array<string, mixed>|null null while nothing is broadcast
	 */
	private function broadcasting(): ?array
	{
		if (config('broadcasting.default') !== 'reverb') {
			return null;
		}

		$reverb = config('broadcasting.connections.reverb');

		return [
			'key'		=> $reverb['key'],
			'host'		=> $reverb['options']['host'],
			'port'		=> (int) $reverb['options']['port'],
			'scheme'	=> $reverb['options']['scheme'],
		];
	}
}
