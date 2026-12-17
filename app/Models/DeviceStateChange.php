<?php

namespace App\Models;

use Illuminate\Database\Eloquent\{MassPrunable, Model};
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One change in a device's history, see App\Helpers\ChangedBy for who made it
 */
class DeviceStateChange extends Model
{
	use MassPrunable;

	//* How long the history goes back
	public const KEPT_DAYS = 90;

	public const UPDATED_AT = null;

	protected $fillable = [
		'device_id',
		'field',
		'value',
		'via',
		'user_id',
		'automation_id',
		'created_at',
	];

	protected $casts = [
		'created_at' => 'datetime',
	];

	/** @return BelongsTo */
	public function device()
	{
		return $this->belongsTo(Device::class);
	}

	/** @return BelongsTo */
	public function user()
	{
		return $this->belongsTo(User::class);
	}

	/** @return BelongsTo */
	public function automation()
	{
		return $this->belongsTo(Automation::class);
	}

	/**
	 * Get the changes older than the history keeps, for model:prune
	 *
	 * @return \Illuminate\Database\Eloquent\Builder
	 */
	public function prunable()
	{
		return static::where('created_at', '<', now()->subDays(self::KEPT_DAYS));
	}
}
