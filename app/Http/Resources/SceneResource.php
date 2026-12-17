<?php

namespace App\Http\Resources;

use App\Models\Scene;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A scene as the web interface sees it
 *
 * Expects home to be loaded.
 *
 * @mixin Scene
 */
class SceneResource extends JsonResource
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
			'name'		=> $this->name,
			//* Each device's states, keyed by its uuid
			'states'	=> (object) array_map(fn(array $state) => (object) $state, $this->states),
		];
	}
}
