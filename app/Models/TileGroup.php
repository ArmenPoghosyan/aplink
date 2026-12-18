<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/**
 * A named group of devices and scenes on the dashboard
 *
 * It's shown as one tile among them, in its room, and opens to show what's in it.
 * What's in it is in its room too: an item that moves to another room leaves it.
 */
class TileGroup extends Model
{
	use HasUuids;

	protected $fillable = [
		'home_id',
		'room_id',
		'name',
		'position',
		'place',
	];

	protected $casts = [
		'place'	=> 'array',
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

	/** @return BelongsTo */
	public function home()
	{
		return $this->belongsTo(Home::class);
	}

	/** @return BelongsTo */
	public function room()
	{
		return $this->belongsTo(Room::class);
	}

	/** @return HasMany */
	public function devices()
	{
		return $this->hasMany(Device::class);
	}

	/** @return HasMany */
	public function scenes()
	{
		return $this->hasMany(Automation::class)->where('is_scene', true);
	}
}
