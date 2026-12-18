<?php

namespace App\Http\Resources;

use App\Models\Automation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An automation as the web interface sees it, with its board as it was left
 *
 * Expects home to be loaded, and room, tile_group and timers when there are several.
 *
 * @mixin Automation
 */
class AutomationResource extends JsonResource
{
	/**
	 * Transform the resource into an array.
	 *
	 * @return array<string, mixed>
	 */
	public function toArray(Request $request): array
	{
		return [
			'uuid'			=> $this->uuid,
			'home_uuid'		=> $this->home->uuid,
			//* Set only by hand: from the dashboard, through Google Home or by a Scene block
			'is_scene'		=> $this->is_scene,
			//* Where a scene is shown on the dashboard, among the devices: null for none,
			//* or until it's dragged. Automations have neither.
			'room_uuid'		=> $this->room?->uuid,
			//* The dashboard group a scene is shown in, in its room: null for none
			'group_uuid'	=> $this->tile_group?->uuid,
			'position'		=> $this->position,
			//* Where it is on its room's grid, or its group's: {grid, x, y, w, h}, null until it's
			//* moved or resized there, or moot once it's in another room or group
			'place'			=> $this->place,
			'name'			=> $this->name,
			'is_enabled'	=> $this->is_enabled,
			'blocks'		=> array_map($this->block(...), $this->blocks),
			'wires'			=> $this->wires,
			//* null until it's been scrolled or zoomed
			'viewport'		=> $this->viewport,
			'snap'			=> $this->snap,
			//* When its waiting blocks fire next, by block id
			'timers'		=> $this->due_times(),
		];
	}

	/**
	 * A block with its settings as objects, also when they're empty, as the editor adds to them
	 *
	 * @param array<string, mixed> $block
	 * @return array<string, mixed>
	 */
	private function block(array $block): array
	{
		$data = $block['data'] ?? [];

		foreach (['state', 'by'] as $key) {
			if (array_key_exists($key, $data)) {
				$data[$key] = (object) ($data[$key] ?? []);
			}
		}

		return [...$block, 'data' => (object) $data];
	}
}
