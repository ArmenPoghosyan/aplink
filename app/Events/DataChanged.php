<?php

namespace App\Events;

use Illuminate\Broadcasting\{InteractsWithSockets, PrivateChannel};
use Illuminate\Contracts\Broadcasting\{ShouldBroadcastNow, ShouldRescue};

//* Tells the open web pages that something /init gives has changed, e.g. a room was
//* added or a device renamed, so they load it again. A failed broadcast is reported
//* and doesn't stop the change.
class DataChanged implements ShouldBroadcastNow, ShouldRescue
{
	use InteractsWithSockets;

	/**
	 * @param PrivateChannel|null $channel whose listeners load again; none for a board no one has claimed
	 */
	public function __construct(private ?PrivateChannel $channel) {}

	public function broadcastOn(): array
	{
		return array_filter([$this->channel]);
	}

	public function broadcastAs(): string
	{
		return 'data.changed';
	}

	public function broadcastWith(): array
	{
		return [];
	}
}
