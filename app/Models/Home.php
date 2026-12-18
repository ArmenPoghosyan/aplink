<?php

namespace App\Models;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsToMany, HasMany, HasManyThrough};

class Home extends Model
{
	use HasUuids;

	protected $fillable = [
		'name',
		'timezone',
		'latitude',
		'longitude',
	];

	protected $casts = [
		'latitude'	=> 'float',
		'longitude'	=> 'float',
	];

	//* Until it's set, the server's
	protected $attributes = [
		'timezone'	=> 'UTC',
	];

	/**
	 * The uuid names it outside, in the routes too; the id stays the key
	 *
	 * @return array<int, string>
	 */
	public function uniqueIds(): array
	{
		return ['uuid'];
	}

	public function getRouteKeyName(): string
	{
		return 'uuid';
	}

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

	/**
	 * Get its dashboard groups of devices and scenes
	 *
	 * @return HasMany
	 */
	public function groups()
	{
		return $this->hasMany(TileGroup::class);
	}

	/** @return HasMany */
	public function boards()
	{
		return $this->hasMany(Board::class);
	}

	/** @return HasMany */
	public function automations()
	{
		return $this->hasMany(Automation::class);
	}

	/**
	 * Get its automations that are scenes, set only by hand
	 *
	 * @return HasMany
	 */
	public function scenes()
	{
		return $this->automations()->where('is_scene', true);
	}

	/** @return HasManyThrough */
	public function devices()
	{
		return $this->hasManyThrough(Device::class, Board::class);
	}

	/**
	 * Get the channel that tells everyone in the home about its rooms, boards and devices
	 *
	 * @return PrivateChannel
	 */
	public function broadcast_channel(): PrivateChannel
	{
		return new PrivateChannel("homes.{$this->uuid}");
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
