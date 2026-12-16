<?php

namespace App\Http\Controllers;

use App\Helpers\DeviceCatalog;
use App\Http\Resources\{BoardResource, DeviceResource, HomeResource, RoomResource};
use App\Models\{Device, Room};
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
			'user'				=> $user->only('id', 'name', 'email'),
			//* The home the user looked at last
			'current_home_id'	=> $user->current_home($request->session()->get('home_id'))?->id,
			'homes'				=> HomeResource::collection($homes)->resolve($request),
			'rooms'				=> RoomResource::collection(
				Room::whereIn('home_id', $home_ids)->orderBy('name')->get()
			)->resolve($request),
			//* The devices of the user's homes and of the user's own boards, which may
			//* be in no home yet. In the order they were dragged into, then the new ones by name.
			'devices'			=> DeviceResource::collection(
				Device::whereHas('board', fn($query) => $query->where(
					fn($query) => $query->whereIn('home_id', $home_ids)->orWhere('user_id', $user->id)
				))
					->with('abilities', 'states', 'board.channel')
					->orderByRaw('devices.position IS NULL, devices.position, devices.name')
					->get()
			)->resolve($request),
			'boards'			=> BoardResource::collection(
				$user->boards()->with('channel')->orderBy('name')->get()
			)->resolve($request),
			'device_types'		=> DeviceCatalog::types(),
			'abilities'			=> DeviceCatalog::abilities(),
			//* The colour families a device can be shown in
			'tones'				=> config('device.tones'),
		]);
	}
}
