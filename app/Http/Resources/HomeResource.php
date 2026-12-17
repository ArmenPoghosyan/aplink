<?php

namespace App\Http\Resources;

use App\Models\Home;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A home as the web interface sees it
 *
 * @mixin Home
 */
class HomeResource extends JsonResource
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
			'name'			=> $this->name,
			//* The automations' times of day are in it, and their sunrise and sunset are where it is
			'timezone'		=> $this->timezone,
			'latitude'		=> $this->latitude,
			'longitude'		=> $this->longitude,
			//* Renames the home and arranges its rooms and devices
			'can_manage'	=> $request->user()->can('update', $this->resource),
		];
	}
}
