<?php

namespace App\Events;

use App\Models\Automation;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\{ShouldBroadcastNow, ShouldRescue};

//* Tells the automation's open board what was at work in a run: the blocks that acted
//* light up, and the wires along which it went. With when its waiting blocks fire next,
//* which a scene's home hears too: its tile has a Stop while it's at work. A failed
//* broadcast is reported and doesn't stop the run.
class AutomationRan implements ShouldBroadcastNow, ShouldRescue
{
	use InteractsWithSockets;

	/**
	 * @param Automation $automation with its timers loaded
	 * @param array<int, string> $acted the ids of the blocks that acted
	 * @param array<int, string> $passed the outputs it went along, as "<block id>.<output>"
	 */
	public function __construct(private Automation $automation, private array $acted, private array $passed) {}

	public function broadcastOn(): array
	{
		return [
			$this->automation->broadcast_channel(),
			...$this->automation->is_scene ? [$this->automation->home->broadcast_channel()] : [],
		];
	}

	public function broadcastAs(): string
	{
		return 'automation.ran';
	}

	public function broadcastWith(): array
	{
		return [
			'uuid'		=> $this->automation->uuid,
			'acted'		=> $this->acted,
			'passed'	=> $this->passed,
			'timers'	=> $this->automation->due_times(),
		];
	}
}
