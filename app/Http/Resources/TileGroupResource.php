<?php

namespace App\Http\Resources;

use App\Models\TileGroup;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A dashboard group as the web interface sees it
 *
 * What's in it isn't listed: each device and scene names its group.
 * Expects home and room to be loaded.
 *
 * @mixin TileGroup
 */
class TileGroupResource extends JsonResource
{
	/**
	 * Transform the resource into an array.
	 *
	 * @return array<string, mixed>
	 */
	public function toArray(Request $request): array
	{
		return [
			'uuid'		=> $this->uuid,
			'home_uuid'	=> $this->home->uuid,
			'room_uuid'	=> $this->room?->uuid,
			'name'		=> $this->name,
			//* Its place among the home's devices and scenes: null until it's dragged
			'position'	=> $this->position,
			//* Where it is on its room's grid, or its group's: {grid, x, y, w, h}, null until it's
			//* moved or resized there, or moot once it's in another room or group
			'place'		=> $this->place,
			//* Shown among devices and scenes, it tells itself apart
			'is_group'	=> true,
		];
	}
}
