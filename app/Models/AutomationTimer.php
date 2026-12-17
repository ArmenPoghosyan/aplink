<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * When an automation's Every block next fires, or when a Sleep block that's waiting
 * fires on. automations:timers sets them off once they're due: an Every block's
 * timer then waits for its next time, a Sleep's is done.
 */
class AutomationTimer extends Model
{
	public $timestamps = false;

	protected $fillable = [
		'automation_id',
		'block_id',
		'due_at',
	];

	protected $casts = [
		'due_at' => 'datetime',
	];

	/** @return BelongsTo */
	public function automation()
	{
		return $this->belongsTo(Automation::class);
	}

	/**
	 * Set off the timers that are due
	 *
	 * @return void
	 */
	public static function go_off_due(): void
	{
		$timers = self::where('due_at', '<=', now())->with('automation')->get();

		foreach ($timers as $timer) {
			try {
				$timer->go_off();
			} catch (\Throwable $th) {
				report($th);
			}
		}
	}

	/**
	 * Fire the block on, once: an Every block's timer moves on to its next time, a Sleep's is done
	 *
	 * Taking the timer is what lets it go off, so one that's taken already (by another
	 * automations:timers, while a deploy restarts it) doesn't go off twice.
	 *
	 * @return void
	 */
	private function go_off(): void
	{
		$block	= collect($this->automation->blocks)->firstWhere('id', $this->block_id);
		$timer	= self::whereKey($this->id)->where('due_at', $this->due_at);

		$taken = ($block['type'] ?? null) === 'every'
			? $timer->update(['due_at' => Automation::next_tick($block['data'])])
			: $timer->delete();

		if ($taken && $block) {
			$this->automation->fire($this->block_id);
		}
	}
}
