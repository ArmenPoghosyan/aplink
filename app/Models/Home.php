<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsToMany, HasMany, HasManyThrough};

class Home extends Model
{
	protected $fillable = [
		'name',
	];

	protected static function booted(): void
	{
		//* Deleting a home removes its rooms in the database, without Room events
		static::deleting(fn(Home $home) => $home->forget_cached_devices());
	}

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

	/** @return HasManyThrough */
	public function devices()
	{
		return $this->hasManyThrough(Device::class, Board::class);
	}

	/**
	 * Drop the cached devices of everyone whose boards are in the home
	 *
	 * Needed after mass updates of the home's devices, which fire no model events.
	 *
	 * @return void
	 */
	public function forget_cached_devices(): void
	{
		User::forget_cached_devices(...$this->boards()->pluck('user_id')->all());
	}
}
