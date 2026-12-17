<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * When an automation's Every or At block next fires, a Between block's window next
 * opens or closes, a Sleep block that's waiting fires on, or a Loop has its next
 * round. automations:timers sets them off once they're due: the timer of a block that
 * goes by the clock then waits for its next time, the others are done (a Loop's round
 * sets the next one).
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
	 * Wake the block, once: the timer of a block that goes by the clock moves on to its next time, the others are done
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
		$next	= $block ? $this->automation->next_time($block) : null;

		$taken = $next ? $timer->update(['due_at' => $next]) : $timer->delete();

		if ($taken && $block) {
			$this->automation->wake($this->block_id, $this->due_at);
		}
	}
}
