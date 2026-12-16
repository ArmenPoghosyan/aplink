<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

class Room extends Model
{
	use HasUuids;

	protected $fillable = [
		'home_id',
		'name',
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
		//* The room name is the roomHint of every device in it. On delete the database
		//* unlinks the devices, so collect their owners before that happens
		static::saved(fn(Room $room) => User::forget_cached_devices(...$room->owner_ids()));
		static::deleting(fn(Room $room) => User::forget_cached_devices(...$room->owner_ids()));
	}

	/** @return BelongsTo */
	public function home()
	{
		return $this->belongsTo(Home::class);
	}

	/** @return HasMany */
	public function devices()
	{
		return $this->hasMany(Device::class);
	}

	/**
	 * Get the owners of the boards that drive the room's devices
	 *
	 * @return array<int, int|null>
	 */
	private function owner_ids(): array
	{
		return Board::whereHas('devices', fn($query) => $query->where('room_id', $this->id))->pluck('user_id')->all();
	}
}
