<?php

namespace App\Http\Resources;

use App\Models\Room;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A room as the web interface sees it
 *
 * @mixin Room
 */
class RoomResource extends JsonResource
{
	/**
	 * Transform the resource into an array.
	 *
	 * @return array<string, mixed>
	 */
	public function toArray(Request $request): array
	{
		return [
			'id'		=> $this->id,
			'home_id'	=> $this->home_id,
			'name'		=> $this->name,
		];
	}
}
