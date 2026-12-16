<?php

namespace App\Policies;

use App\Models\{Automation, User};

class AutomationPolicy
{
	/**
	 * Determine whether the user can see the automation
	 *
	 * @param User $user
	 * @param Automation $automation
	 * @return bool
	 */
	public function view(User $user, Automation $automation): bool
	{
		return $user->belongs_to_home($automation->home);
	}

	/**
	 * Determine whether the user can change or remove the automation: only the home's owners
	 *
	 * @param User $user
	 * @param Automation $automation
	 * @return bool
	 */
	public function update(User $user, Automation $automation): bool
	{
		return $user->owns_home($automation->home);
	}
}
