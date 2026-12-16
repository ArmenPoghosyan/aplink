<?php

namespace App\Http\Controllers;

use App\Events\DataChanged;
use App\Http\Requests\{OrderDevicesRequest, UpdateDeviceRequest, UpdateDeviceStateRequest, UpdateDevicesStateRequest};
use App\Http\Resources\DeviceResource;
use App\Models\{Device, Home};
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class DeviceController extends Controller
{
	/**
	 * Show the home's devices in the given order
	 *
	 * @param OrderDevicesRequest $request
	 * @param Home $home
	 * @return JsonResponse
	 */
	public function order(OrderDevicesRequest $request, Home $home): JsonResponse
	{
		DB::transaction(function () use ($request, $home) {
			foreach ($request->validated('devices') as $position => $uuid) {
				Device::inHome($home)->where('uuid', $uuid)->update(['position' => $position]);
			}
		});

		broadcast(new DataChanged($home->broadcast_channel()))->toOthers();

		return success();
	}

	/**
	 * Rename the device, move it to another room or give it another colour family
	 *
	 * @param UpdateDeviceRequest $request
	 * @param Device $device
	 * @return JsonResponse
	 */
	public function update(UpdateDeviceRequest $request, Device $device): JsonResponse
	{
		$device->update($request->changes());
		$device->load('abilities', 'states', 'room', 'board.home', 'board.channel');

		broadcast(new DataChanged($device->board->broadcast_channel()))->toOthers();

		return success([
			'device'	=> DeviceResource::make($device)->resolve($request),
		]);
	}

	/**
	 * Change the device's state and push it to the board
	 *
	 * @param UpdateDeviceStateRequest $request
	 * @param Device $device
	 * @return JsonResponse
	 */
	public function state(UpdateDeviceStateRequest $request, Device $device): JsonResponse
	{
		$device->load('abilities', 'states', 'room', 'board.home', 'board.channel');

		//* No channel until the board has announced itself with /iam
		if (!$device->board->channel) {
			return fail(['message' => "{$device->name} is offline."], 409);
		}

		try {
			$device->push_state($request->validated('state'));
		} catch (\Throwable $th) {
			report($th);
			return fail(['message' => "Couldn't reach {$device->name}. Try again."], 503);
		}

		//* push_state already updated the loaded states
		return success([
			'device'	=> DeviceResource::make($device)->resolve($request),
		]);
	}

	/**
	 * Change the state of several devices and push them to their boards
	 *
	 * Each board gets one message for all of its devices, so they switch together.
	 *
	 * @param UpdateDevicesStateRequest $request
	 * @return JsonResponse
	 */
	public function states(UpdateDevicesStateRequest $request): JsonResponse
	{
		$devices = $request->devices();

		//* No channel until the board has announced itself with /iam
		$offline = $devices->reject(fn(Device $device) => $device->board->channel);
		if ($offline->isNotEmpty()) {
			$verb = $offline->count() === 1 ? 'is' : 'are';
			return fail(['message' => $offline->pluck('name')->join(', ', ' and ') . " {$verb} offline."], 409);
		}

		try {
			Device::push_states($devices, $request->validated('devices'));
		} catch (\Throwable $th) {
			report($th);
			return fail(['message' => "Couldn't reach the devices. Try again."], 503);
		}

		//* save_command already updated the loaded states
		return success([
			'devices'	=> DeviceResource::collection($devices->values())->resolve($request),
		]);
	}
}
