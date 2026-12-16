<?php

namespace App\Http\Resources;

use App\Models\Automation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An automation as the web interface sees it, with its board as it was left
 *
 * Expects home to be loaded.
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
			'name'			=> $this->name,
			'is_enabled'	=> $this->is_enabled,
			'blocks'		=> array_map($this->block(...), $this->blocks),
			'wires'			=> $this->wires,
			//* null until it's been scrolled or zoomed
			'viewport'		=> $this->viewport,
			'snap'			=> $this->snap,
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

		if (array_key_exists('state', $data)) {
			$data['state'] = (object) ($data['state'] ?? []);
		}

		return [...$block, 'data' => (object) $data];
	}
}
