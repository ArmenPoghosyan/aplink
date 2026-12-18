<?php

namespace App\Http\Resources;

use App\Models\{Ability, Device};
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A device as the web interface sees it
 *
 * Expects abilities, states, room, tile_group and board.channel to be loaded.
 *
 * @mixin Device
 */
class DeviceResource extends JsonResource
{
	/**
	 * Transform the resource into an array.
	 *
	 * @return array<string, mixed>
	 */
	public function toArray(Request $request): array
	{
		//* The controls follow the config order, e.g. power before brightness
		$abilities	= $this->abilities->sortBy('id')->map(fn(Ability $ability) => Ability::get_ability_field($ability->id))->filter()->values();
		$states		= $this->get_states()->only($abilities);

		return [
			'uuid'			=> $this->uuid,
			'name'			=> $this->name,
			'type'			=> $this->type,
			//* Its own colour family; null for its type's
			'tone'			=> $this->tone,
			//* Its board's home; null while the board is in none
			'home_uuid'		=> $this->board->home?->uuid,
			'room_uuid'		=> $this->room?->uuid,
			//* The dashboard group it's shown in, in its room: null for none
			'group_uuid'	=> $this->tile_group?->uuid,
			//* Its place among the home's devices and scenes: null until it's dragged
			'position'		=> $this->position,
			//* Where it is on its room's grid, or its group's: {grid, x, y, w, h}, null until it's
			//* moved or resized there, or moot once it's in another room or group
			'place'			=> $this->place,
			'is_passive'	=> $this->is_passive,
			//* No channel until the board has announced itself with /iam, and mqtt:listen
			//* follows its connection from then on
			'is_online'		=> $this->board->channel !== null && $this->board->is_online,
			'abilities'		=> $abilities,
			//* The settings its mode abilities support, as the board reported them: {"effect": [1, 2, ...]}
			'modes'			=> (object) ($this->modes ?? []),
			'state'			=> (object) $states->all(),

			//* The fingerprint authenticates the board, so it stays out
			'board'			=> [
				'uuid'			=> $this->board->uuid,
				'name'			=> $this->board->name,
				'model'			=> $this->board->board,
				'hw_version'	=> $this->board->hw_version,
				'sw_version'	=> $this->board->sw_version,
				'mac_address'	=> $this->board->mac_address,
				//* The last word from the board: /iam, an alive message or a report
				'last_active'	=> $this->board->last_active?->toIso8601String(),
			],
		];
	}
}
