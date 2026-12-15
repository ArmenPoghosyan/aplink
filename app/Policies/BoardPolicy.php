<?php

namespace App\Policies;

use App\Models\{Board, User};

class BoardPolicy
{
	/**
	 * Determine whether the user can ping the board, ask for its status and restart it
	 *
	 * @param User $user
	 * @param Board $board
	 * @return bool
	 */
	public function manage(User $user, Board $board): bool
	{
		$home = $board->home;

		return $home && $user->owns_home($home);
	}
}
