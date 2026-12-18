<?php

namespace App\Http\Requests;

use App\Models\{Home, Room, TileGroup};
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Creates or edits a dashboard group, together with the devices and scenes in it
 */
class SaveTileGroupRequest extends FormRequest
{
	/**
	 * Determine if the user is authorized to make this request.
	 */
	public function authorize(): bool
	{
		//* Everyone in the home sees the same dashboard, so those who arrange the rooms group it
		return $this->user()->can('update', $this->home());
	}

	/**
	 * Get the validation rules that apply to the request.
	 *
	 * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
	 */
	public function rules(): array
	{
		$home		= $this->home();
		$creating	= !$this->group();

		return [
			'name'		=> [$creating ? 'required' : 'sometimes', 'string', 'max:255'],

			//* The room it's shown in, one of its home's, or none. What's in it moves there too.
			'room_uuid'	=> [
				$creating ? 'present' : 'sometimes',
				'nullable',
				'uuid',
				Rule::exists('rooms', 'uuid')->where('home_id', $home->id),
			],

			//* Exactly the devices and scenes in it, by uuid
			'items'		=> [$creating ? 'required' : 'sometimes', 'array', 'min:1'],
			'items.*'	=> [
				'string',
				'distinct',
				Rule::in($home->devices()->pluck('devices.uuid')->concat($home->scenes()->pluck('uuid'))),
			],
		];
	}

	/**
	 * Get the group's new name and room, with the room by its id
	 *
	 * @return array<string, mixed>
	 */
	public function changes(): array
	{
		$changes = $this->safe()->only('name');

		if ($this->safe()->has('room_uuid')) {
			$room_uuid			= $this->validated('room_uuid');
			$changes['room_id']	= $room_uuid ? Room::where('uuid', $room_uuid)->value('id') : null;
		}

		return $changes;
	}

	/**
	 * Get the home of the group
	 *
	 * @return Home
	 */
	public function home(): Home
	{
		return $this->route('home');
	}

	/**
	 * Get the group being edited, none while it's being made
	 *
	 * @return TileGroup|null
	 */
	public function group(): ?TileGroup
	{
		return $this->route('group');
	}
}
