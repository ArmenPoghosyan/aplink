<?php

namespace App\Http\Resources;

use App\Models\AutomationLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One run in an automation's history: what set it off, and what it did
 *
 * Expects device and user to be loaded.
 *
 * @mixin AutomationLog
 */
class AutomationLogResource extends JsonResource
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
			'cause'		=> $this->cause,

			//* Null once the device or the person is gone
			'device'	=> $this->device?->only('uuid', 'name'),
			'changed'	=> (object) ($this->changed ?? []),
			'block_id'	=> $this->block_id,
			'user'		=> $this->user?->only('uuid', 'name'),

			'acted'		=> $this->acted,
			'states'	=> (object) ($this->states ?? []),
			'rounds'	=> $this->rounds,
			'started_at'=> $this->created_at->toIso8601String(),
			'at'		=> $this->updated_at->toIso8601String(),
		];
	}
}
