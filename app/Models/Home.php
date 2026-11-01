<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsToMany, HasMany};

class Home extends Model
{
	protected $fillable = [
		'name',
	];

	/** @return BelongsToMany */
	public function users()
	{
		return $this->belongsToMany(User::class, 'home_users')
			->using(HomeUser::class)
			->withPivot('is_owner')
			->withTimestamps();
	}

	/** @return BelongsToMany */
	public function owners()
	{
		return $this->users()->withPivotValue('is_owner', true);
	}

	/** @return BelongsToMany */
	public function guests()
	{
		return $this->users()->withPivotValue('is_owner', false);
	}

	/** @return HasMany */
	public function rooms()
	{
		return $this->hasMany(Room::class);
	}

	/** @return HasMany */
	public function boards()
	{
		return $this->hasMany(Board::class);
	}
}
