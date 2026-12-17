<?php

namespace App\Policies;

use App\Models\{Scene, User};

class ScenePolicy
{
	/**
	 * Determine whether the user can set the scene: anyone in the home, who can set the
	 * devices anyway
	 *
	 * @param User $user
	 * @param Scene $scene
	 * @return bool
	 */
	public function activate(User $user, Scene $scene): bool
	{
		return $user->belongs_to_home($scene->home);
	}

	/**
	 * Determine whether the user can change or remove the scene: only the home's owners
	 *
	 * @param User $user
	 * @param Scene $scene
	 * @return bool
	 */
	public function update(User $user, Scene $scene): bool
	{
		return $user->owns_home($scene->home);
	}
}
