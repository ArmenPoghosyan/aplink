<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo};

class BoardChannel extends Model
{
	const TYPE_MQTT		= 'mqtt';

	protected $fillable = [
		'board_id',
		'type',
		'channel',
	];

	protected static function booted(): void
	{
		//* The channel string is regenerated on every /iam
		static::saved(fn(BoardChannel $channel) => User::forget_cached_devices($channel->board?->user_id));
		static::deleted(fn(BoardChannel $channel) => User::forget_cached_devices($channel->board?->user_id));
	}

	/** @return BelongsTo */
	public function board()
	{
		return $this->belongsTo(Board::class);
	}

	/**
	 * Generate channel string
	 *
	 * @return string
	 */
	public static function generate_channel_string()
	{
		return \Illuminate\Support\Str::random(40);
	}
}
