<?php

namespace App\Http\Controllers;

use App\Models\{Ability, Board, BoardChannel, Device, User};
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Str;

class DeviceAPIController extends Controller
{
	/**
	 * Device is representing itself
	 *
	 * @param Request $request
	 * @return JsonResponse
	 */
	public function iam(Request $request)
	{
		$validated = $request->validate([
			'board'					=> 'required|array',
			'board.name'			=> 'required|string|max:255',
			'board.board'			=> 'required|string|max:255',
			'board.hw_version'		=> 'required|string|max:255',
			'board.sw_version'		=> 'required|string|max:255',
			'board.mac_address'		=> 'required|string|max:17',

			'devices'				=> 'required|array',
			'devices.*'				=> 'required|array',
			'devices.*.name'		=> 'required|string|max:255',
			'devices.*.type'		=> 'required|integer|gt:0',
			'devices.*.passive'		=> 'required|boolean',
			'devices.*.reportable'	=> 'required|boolean',

			'devices.*.abilities'	=> 'required|array',
			'devices.*.abilities.*'	=> 'required|integer|exists:abilities,id',

			//* The settings each mode ability supports: {"effect": [1, 2, ...]}
			'devices.*.modes'		=> 'sometimes|array',
			'devices.*.modes.*'		=> 'array',
			'devices.*.modes.*.*'	=> 'integer|between:1,255',

			'devices.*.state'		=> 'required|array',
		]);

		$board_details = $validated['board'];

		/** @var Board */
		$board = Board::firstOrCreate(
			['fingerprint' => $request->fingerprint,],
			[
				'uuid'			=> Str::orderedUuid(),
				'mac_address'	=> $board_details['mac_address'],
				'name'			=> $board_details['name'],
				'board'			=> $board_details['board'],
				'hw_version'	=> $board_details['hw_version'],
				'sw_version'	=> $board_details['sw_version'],
				'is_trusted'	=> false
			]
		);

		//* The board is alive, trusted or not
		$board->set_online(true);

		if ($board->is_trusted) {
			//* Generate the communication channel
			$board_channel	= $board->generate_channel(BoardChannel::TYPE_MQTT);

			//* State array to send back to board
			$current_state	= [];

			//* Sync each device
			foreach ($validated['devices'] as $device_id => $device_details) {
				/** @var Device */
				$device = $board->devices()->firstOrCreate(
					['internal_id'	=> $device_id],
					[
						'uuid'			=> Str::orderedUuid(),
						'name'			=> $device_details['name'],
						'is_passive'	=> $device_details['passive'],
						'is_reportable'	=> $device_details['reportable'],
						'type'			=> $device_details['type'],
					]
				);

				// * Sync the abilities, and the settings of its modes: both follow the firmware
				$device->abilities()->sync($device_details['abilities']);
				$device->update(['modes' => $device_details['modes'] ?? null]);

				// * If the device is not passive - update the states
				if (!$device->is_passive) {
					// * Sync the states
					$device->save_states($device_details['state']);
				} else {
					//* Give the current state to the device
					$current_state[$device->internal_id] = $device->get_states();
				}
			}

			//* Ability syncs fire no model events, and the cache may have been rebuilt mid-sync
			User::forget_cached_devices($board->user_id);

			return success([
				'state'		=> $current_state,
				'channel'	=> $board_channel->channel,
			]);
		}

		return fail(['message' => 'Unknown board.'], 403);
	}
}
