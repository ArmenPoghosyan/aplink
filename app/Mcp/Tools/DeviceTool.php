<?php

namespace App\Mcp\Tools;

use App\Models\{Ability, Device, User};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Laravel\Mcp\Server\Tool;

/**
 * What the device tools share: finding the user's devices and telling their state
 */
abstract class DeviceTool extends Tool
{
	/**
	 * Start a query for the devices in the user's homes, by name
	 *
	 * Loaded with what the tools, the policy and pushing a state read.
	 *
	 * @param User $user
	 * @return Builder<Device>
	 */
	protected function devices_of(User $user): Builder
	{
		return Device::whereHas('board', fn($query) => $query->whereIn('home_id', $user->homes()->select('homes.id')))
			->with('abilities', 'states', 'room', 'board.home', 'board.channel')
			->orderBy('name');
	}

	/**
	 * Get the state fields of the device's abilities, in config order
	 *
	 * @param Device $device
	 * @return Collection<int, string> e.g. ["on_off", "brightness"]
	 */
	protected function fields(Device $device): Collection
	{
		return $device->abilities->sortBy('id')->map(fn(Ability $ability) => Ability::get_ability_field($ability->id))->filter()->values();
	}

	/**
	 * Tell whether the device's board is connected, as the web interface does
	 *
	 * @param Device $device
	 * @return bool
	 */
	protected function is_online(Device $device): bool
	{
		return $device->board->channel !== null && $device->board->is_online;
	}

	/**
	 * Get the device's state as the tools tell it
	 *
	 * @param Device $device
	 * @return array<string, mixed>
	 */
	protected function state_of(Device $device): array
	{
		return [
			'id'		=> $device->uuid,
			'name'		=> $device->name,
			'online'	=> $this->is_online($device),
			'state'		=> (object) $device->get_states()->only($this->fields($device))->all(),
			//* The last word from its board
			'last_seen'	=> $device->board->last_active?->toIso8601String(),
		];
	}
}
