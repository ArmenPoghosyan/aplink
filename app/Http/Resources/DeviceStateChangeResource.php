<?php

namespace App\Http\Resources;

use App\Models\{Ability, DeviceStateChange};
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One change in a device's history: what changed, when, and who changed it
 *
 * Expects user and automation to be loaded.
 *
 * @mixin DeviceStateChange
 */
class DeviceStateChangeResource extends JsonResource
{
	/**
	 * Transform the resource into an array.
	 *
	 * @return array<string, mixed>
	 */
	public function toArray(Request $request): array
	{
		return [
			//* In a home's activity, which device changed
			'device'		=> $this->whenLoaded('device', fn() => $this->device->only('uuid', 'name')),
			'field'			=> $this->field,
			'value'			=> Ability::convert_type($this->field, $this->value),
			'via'			=> $this->via,

			//* Null once the person or the automation is gone
			'user'			=> $this->user?->only('uuid', 'name'),
			'automation'	=> $this->automation?->only('uuid', 'name', 'is_scene'),

			'at'			=> $this->created_at->toIso8601String(),
		];
	}
}
