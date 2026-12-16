<?php

namespace App\Events;

use App\Models\Board;
use Illuminate\Contracts\Broadcasting\{ShouldBroadcastNow, ShouldRescue};

//* Tells the open web pages that a board came online or went offline, with its devices.
//* A failed broadcast is reported and doesn't stop what changed the status.
class BoardStatusChanged implements ShouldBroadcastNow, ShouldRescue
{
	public function __construct(private Board $board) {}

	public function broadcastOn(): array
	{
		return array_filter([$this->board->broadcast_channel()]);
	}

	public function broadcastAs(): string
	{
		return 'board.status';
	}

	public function broadcastWith(): array
	{
		return [
			'uuid'			=> $this->board->uuid,
			'is_online'		=> $this->board->is_online,
			'last_active'	=> $this->board->last_active?->toIso8601String(),
		];
	}
}
