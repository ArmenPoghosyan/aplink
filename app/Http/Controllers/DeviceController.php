<?php

namespace App\Http\Controllers;

use App\Events\DataChanged;
use App\Helpers\ChangedBy;
use App\Http\Requests\{OrderDevicesRequest, UpdateDeviceRequest, UpdateDeviceStateRequest, UpdateDevicesStateRequest};
use App\Http\Resources\{DeviceResource, DeviceStateChangeResource};
use App\Models\{Ability, Device, Home};
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{DB, Gate};
use Illuminate\Validation\Rule;

class DeviceController extends Controller
{
	//* How many changes of a device's history one request gets
	private const HISTORY_PAGE = 30;

	//* How far back a reading's chart goes, and how many minutes each of its points averages
	private const CHART_RANGES = [
		'day'	=> ['hours' => 24, 'minutes' => 10],
		'week'	=> ['hours' => 24 * 7, 'minutes' => 60],
	];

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
			$device->push_state($request->validated('state'), ChangedBy::app($request->user()));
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
			Device::push_states($devices, $request->validated('devices'), ChangedBy::app($request->user()));
		} catch (\Throwable $th) {
			report($th);
			return fail(['message' => "Couldn't reach the devices. Try again."], 503);
		}

		//* save_command already updated the loaded states
		return success([
			'devices'	=> DeviceResource::collection($devices->values())->resolve($request),
		]);
	}

	/**
	 * Get the device's history, newest first, a page at a time
	 *
	 * Readings are left out: their charts show them.
	 *
	 * @param Request $request with the cursor of the page before, to get the next one
	 * @param Device $device
	 * @return JsonResponse
	 */
	public function history(Request $request, Device $device): JsonResponse
	{
		Gate::authorize('view', $device);

		$page = $device->state_changes()
			->whereNotIn('field', Ability::reading_fields())
			->with('user:id,uuid,name', 'automation:id,uuid,name,is_scene')
			->orderByDesc('created_at')
			->orderByDesc('id')
			->cursorPaginate(self::HISTORY_PAGE);

		return success([
			'changes'	=> DeviceStateChangeResource::collection($page->items())->resolve($request),
			'cursor'	=> $page->nextCursor()?->encode(),
		]);
	}

	/**
	 * Get a reading's chart: its average over each stretch of the last day or week
	 *
	 * Readings are kept about a minute apart. A point averages those of 10 minutes
	 * (an hour, over a week); a stretch the device didn't report in has no point.
	 *
	 * @param Request $request with the field, e.g. temperature, and the range: day or week
	 * @param Device $device
	 * @return JsonResponse
	 */
	public function readings(Request $request, Device $device): JsonResponse
	{
		Gate::authorize('view', $device);

		$validated = $request->validate([
			'field'	=> ['required', 'string', Rule::in(Ability::reading_fields())],
			'range'	=> ['required', 'string', Rule::in(array_keys(self::CHART_RANGES))],
		]);

		$range	= self::CHART_RANGES[$validated['range']];
		$step	= $range['minutes'] * 60;
		$to		= now();
		$from	= $to->copy()->subHours($range['hours']);

		$readings = $device->state_changes()
			->where('field', $validated['field'])
			->where('created_at', '>=', $from)
			->orderBy('created_at')
			->toBase()
			->get(['created_at', 'value'])
			->map(fn($reading) => ['time' => strtotime($reading->created_at), 'value' => (float) $reading->value]);

		$points = $readings
			->groupBy(fn($reading) => intdiv($reading['time'], $step))
			->map(fn($stretch, $index) => [
				'at'	=> Carbon::createFromTimestamp($index * $step)->toIso8601String(),
				'value'	=> round($stretch->avg('value'), 1),
			])
			->values();

		return success([
			'from'		=> $from->toIso8601String(),
			'to'		=> $to->toIso8601String(),
			'step'		=> $step,
			'points'	=> $points,
			'low'		=> $readings->min('value'),
			'high'		=> $readings->max('value'),
		]);
	}
}
