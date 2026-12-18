<?php

namespace App\Http\Requests;

use App\Models\{Device, Room};
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDeviceRequest extends FormRequest
{
	/**
	 * Determine if the user is authorized to make this request.
	 */
	public function authorize(): bool
	{
		return $this->user()->can('update', $this->route('device'));
	}

	/**
	 * Get the validation rules that apply to the request.
	 *
	 * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
	 */
	public function rules(): array
	{
		/** @var Device */
		$device = $this->route('device');

		return [
			'name'		=> 'sometimes|required|string|max:255',

			//* Only a room of the device's own home
			'room_uuid'	=> [
				'sometimes',
				'nullable',
				'uuid',
				Rule::exists('rooms', 'uuid')->where('home_id', $device->board->home_id),
			],

			//* None: the colour of its type
			'tone'		=> ['sometimes', 'nullable', Rule::in(config('device.tones'))],
		];
	}

	/**
	 * Get the device's new values, with the room by its id
	 *
	 * Moved to another room, it leaves its dashboard group, which stays in the old one.
	 *
	 * @return array<string, mixed>
	 */
	public function changes(): array
	{
		$changes = $this->safe()->except('room_uuid');

		if ($this->safe()->has('room_uuid')) {
			$room_uuid			= $this->validated('room_uuid');
			$changes['room_id']	= $room_uuid ? Room::where('uuid', $room_uuid)->value('id') : null;

			if ($changes['room_id'] != $this->route('device')->room_id) {
				$changes['tile_group_id'] = null;
			}
		}

		return $changes;
	}
}
