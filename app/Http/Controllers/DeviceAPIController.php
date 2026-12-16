<?php

namespace App\Http\Controllers;

use App\Events\DataChanged;
use App\Models\{Board, BoardChannel, Device, User};
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\{Arr, Str};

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

			//* The settings each mode ability supports: {"effect": [1, 2, ...]}, 16-bit numbers
			'devices.*.modes'		=> 'sometimes|array',
			'devices.*.modes.*'		=> 'array',
			'devices.*.modes.*.*'	=> 'integer|between:1,65535',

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

		//* The certificate is the board's identity: one pasted into a second board would make
		//* the two share this board's devices and channel, each /iam cutting the other off
		if ($board->mac_address !== $board_details['mac_address']) {
			return fail(['message' => 'Invalid certificate'], 409);
		}

		//* The board is alive, trusted or not
		$board->set_online(true);

		if ($board->is_trusted) {
			//* Generate the communication channel
			$board_channel	= $board->generate_channel(BoardChannel::TYPE_MQTT);

			//* The broker login that goes with it: the board's uuid, accepted only with the channel as client id
			$mqtt_password	= $board->issue_mqtt_password($board_channel->channel);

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

				//* Its board names the channel of the state broadcasts
				$device->setRelation('board', $board);

				// * Sync the abilities, and the settings of its modes: both follow the firmware
				$device->abilities()->sync($device_details['abilities']);
				$device->update(['modes' => $device_details['modes'] ?? null]);

				if ($device->is_passive) {
					//* A passive device (a sensor) knows its state: keep what it reports
					$device->save_states($device_details['state']);
				} else {
					//* Every other device is changed through the server, which keeps its state across
					//* the board's restarts. The board only fills in what isn't kept yet (a new device
					//* or ability), and gets the whole state back to apply.
					$kept = $device->states->pluck('field')->all();
					$device->save_states(Arr::except($device_details['state'], $kept));
					$current_state[$device->internal_id] = $device->get_states();
				}
			}

			//* Ability syncs fire no model events, and the cache may have been rebuilt mid-sync
			User::forget_cached_devices($board->user_id);

			//* The open pages take in new devices, abilities and modes
			broadcast(new DataChanged($board->broadcast_channel()));

			return success([
				'state'		=> $current_state,
				'channel'	=> $board_channel->channel,
				'mqtt'		=> [
					'username'	=> $board->uuid,
					'password'	=> $mqtt_password,
				],
			]);
		}

		return fail(['message' => 'Unknown board.'], 403);
	}
}
