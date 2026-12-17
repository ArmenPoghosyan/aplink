<?php

namespace App\Policies;

use App\Models\{Device, User};

class DevicePolicy
{
	/**
	 * Determine whether the user can see the device and its history
	 *
	 * @param User $user
	 * @param Device $device
	 * @return bool
	 */
	public function view(User $user, Device $device): bool
	{
		$home = $device->board->home;

		return $home && $user->belongs_to_home($home);
	}

	/**
	 * Determine whether the user can change the device's state
	 *
	 * Passive devices are never commanded.
	 *
	 * @param User $user
	 * @param Device $device
	 * @return bool
	 */
	public function control(User $user, Device $device): bool
	{
		$home = $device->board->home;

		return !$device->is_passive && $home && $user->belongs_to_home($home);
	}

	/**
	 * Determine whether the user can rename the device and move it between rooms
	 *
	 * @param User $user
	 * @param Device $device
	 * @return bool
	 */
	public function update(User $user, Device $device): bool
	{
		$home = $device->board->home;

		return $home && $user->owns_home($home);
	}
}
