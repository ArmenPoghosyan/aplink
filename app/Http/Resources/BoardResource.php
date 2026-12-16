<?php

namespace App\Http\Resources;

use App\Models\Board;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One of the user's boards as the web interface sees it, without its devices
 *
 * Expects channel to be loaded.
 *
 * @mixin Board
 */
class BoardResource extends JsonResource
{
	/**
	 * Transform the resource into an array.
	 *
	 * @return array<string, mixed>
	 */
	public function toArray(Request $request): array
	{
		//* The fingerprint authenticates the board, so it stays out
		return [
			'uuid'			=> $this->uuid,
			'name'			=> $this->name,
			'model'			=> $this->board,
			'hw_version'	=> $this->hw_version,
			'sw_version'	=> $this->sw_version,
			'mac_address'	=> $this->mac_address,
			//* As DeviceResource tells it for the board's devices
			'is_online'		=> $this->channel !== null && $this->is_online,
			'last_active'	=> $this->last_active?->toIso8601String(),
			'home_uuid'		=> $this->home?->uuid,
			//* Pings, asks for the status and restarts it
			'can_manage'	=> $request->user()->can('manage', $this->resource),
		];
	}
}
