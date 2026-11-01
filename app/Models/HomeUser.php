<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

class HomeUser extends Pivot
{
	protected $table = 'home_users';

	protected $casts = [
		'is_owner'	=> 'boolean',
	];
}
