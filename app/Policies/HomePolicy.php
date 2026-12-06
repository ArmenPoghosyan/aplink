<?php

namespace App\Policies;

use App\Models\{Home, User};

class HomePolicy
{
	/**
	 * Determine whether the user can see the home and its devices
	 *
	 * @param User $user
	 * @param Home $home
	 * @return bool
	 */
	public function view(User $user, Home $home): bool
	{
		return $user->belongs_to_home($home);
	}

	/**
	 * Determine whether the user can rename the home and manage its rooms
	 *
	 * @param User $user
	 * @param Home $home
	 * @return bool
	 */
	public function update(User $user, Home $home): bool
	{
		return $user->owns_home($home);
	}
}
