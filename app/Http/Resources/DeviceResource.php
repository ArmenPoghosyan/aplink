<?php

namespace App\Http\Resources;

use App\Models\{Ability, Device};
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A device as the web interface sees it
 *
 * Expects abilities, states and board.channel to be loaded.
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
			'room_id'		=> $this->room_id,
			'is_passive'	=> $this->is_passive,
			//* No channel until the board has announced itself with /iam
			'is_online'		=> $this->board->channel !== null,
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
				//* Every /iam renews the channel
				'connected_at'	=> $this->board->channel?->updated_at?->toIso8601String(),
			],
		];
	}
}
