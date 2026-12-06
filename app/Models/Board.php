<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany, HasOne};

class Board extends Model
{
	protected $fillable = [
		'user_id',
		'home_id',
		'uuid',
		'fingerprint',
		'mac_address',
		'name',
		'board',
		'hw_version',
		'sw_version',
		'is_trusted'
	];

	protected $casts = [
		'is_online'		=> 'boolean',
		'last_active'	=> 'datetime',
	];

	protected static function booted(): void
	{
		//* Clear the owner's cached devices, and the previous owner's when the board moves
		static::saved(fn(Board $board) => User::forget_cached_devices($board->user_id, $board->getOriginal('user_id')));
		static::deleted(fn(Board $board) => User::forget_cached_devices($board->user_id));
	}

	/** @return HasMany */
	public function devices()
	{
		return $this->hasMany(Device::class);
	}

	/** @return HasOne */
	public function channel()
	{
		return $this->hasOne(BoardChannel::class);
	}

	/** @return BelongsTo */
	public function user()
	{
		return $this->belongsTo(User::class);
	}

	/** @return BelongsTo */
	public function home()
	{
		return $this->belongsTo(Home::class);
	}

	/**
	 * Get only trusted boards
	 *
	 * @param mixed $query
	 * @return mixed
	 */
	public function scopeTrusted(mixed $query)
	{
		return $query->where('is_trusted', true);
	}

	/**
	 * Generate channel
	 *
	 * @param string $type
	 * @return BoardChannel
	 */
	public function generate_channel(string $type = BoardChannel::TYPE_MQTT): BoardChannel
	{
		$channel = $this->channel;
		$channel_string = BoardChannel::generate_channel_string();

		if ($channel) {
			$channel->update([
				'type'		=> $type,
				'channel'	=> $channel_string
			]);
		} else {
			$channel = $this->channel()->create([
				'type'		=> $type,
				'channel'	=> $channel_string
			]);
		}

		return $channel;
	}

	/**
	 * Set last_active to now for the board with this certificate fingerprint
	 *
	 * A plain query: it runs on every /iam and /alive, and must neither bump
	 * updated_at nor fire saved, which would clear the owner's cached devices.
	 *
	 * @param string $fingerprint
	 * @return bool false when no board has this fingerprint
	 */
	public static function mark_active(string $fingerprint): bool
	{
		return static::where('fingerprint', $fingerprint)->toBase()->update(['last_active' => now()]) > 0;
	}

	/**
	 * The board with this certificate fingerprint connected to the MQTT broker
	 *
	 * A plain query, for the same reasons as mark_active().
	 *
	 * @param string $fingerprint
	 * @return void
	 */
	public static function mark_online(string $fingerprint): void
	{
		static::where('fingerprint', $fingerprint)->toBase()->update(['is_online' => true]);
	}

	/**
	 * The board with this certificate fingerprint lost or closed its MQTT connection
	 *
	 * A plain query, for the same reasons as mark_active().
	 *
	 * @param string $fingerprint
	 * @return void
	 */
	public static function mark_offline(string $fingerprint): void
	{
		static::where('fingerprint', $fingerprint)->toBase()->update(['is_online' => false]);
	}
}
