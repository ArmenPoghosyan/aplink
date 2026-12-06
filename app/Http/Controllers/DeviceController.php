<?php

namespace App\Http\Controllers;

use App\Http\Requests\{UpdateDeviceRequest, UpdateDeviceStateRequest};
use App\Http\Resources\DeviceResource;
use App\Models\Device;
use Illuminate\Http\{JsonResponse, RedirectResponse};

class DeviceController extends Controller
{
	/**
	 * Rename the device or move it to another room
	 *
	 * @param UpdateDeviceRequest $request
	 * @param Device $device
	 * @return RedirectResponse
	 */
	public function update(UpdateDeviceRequest $request, Device $device): RedirectResponse
	{
		$device->update($request->validated());

		return back();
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
		$device->load('abilities', 'states', 'board.channel');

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
}
