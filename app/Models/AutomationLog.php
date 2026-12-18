<?php

namespace App\Models;

use Illuminate\Database\Eloquent\{MassPrunable, Model};
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One run of an automation that did something: what set it off, and what it did
 *
 * Kept by AutomationRun. A timer that goes off over and over, like a Loop's
 * rounds, adds its rounds to one entry until something else runs the automation.
 */
class AutomationLog extends Model
{
	use MassPrunable;

	//* What set a run off
	public const CAUSE_CHANGE	= 'change';
	public const CAUSE_TIMER	= 'timer';
	public const CAUSE_SAVED	= 'saved';
	public const CAUSE_RUN_NOW	= 'run_now';
	//* A scene set by another automation's or scene's Scene block
	public const CAUSE_SCENE_BLOCK	= 'scene_block';
	//* A scene stopped while still at work, its states put back
	public const CAUSE_STOPPED	= 'stopped';

	//* How long the run history goes back
	public const KEPT_DAYS = 30;

	protected $fillable = [
		'automation_id',
		'cause',
		'device_id',
		'changed',
		'block_id',
		'user_id',
		'acted',
		'states',
		'rounds',
	];

	protected $casts = [
		'changed'	=> 'array',
		'acted'		=> 'array',
		'states'	=> 'array',
		'rounds'	=> 'integer',
	];

	/** @return BelongsTo */
	public function automation()
	{
		return $this->belongsTo(Automation::class);
	}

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

	/**
	 * Get the entries older than the history keeps, for model:prune
	 *
	 * @return \Illuminate\Database\Eloquent\Builder
	 */
	public function prunable()
	{
		return static::where('updated_at', '<', now()->subDays(self::KEPT_DAYS));
	}
}
