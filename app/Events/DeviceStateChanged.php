<?php

namespace App\Events;

use App\Models\Device;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\{ShouldBroadcastNow, ShouldRescue};

//* Tells the open web pages a device's new state, wherever it was set: a page, Google
//* Assistant, an assistant over MCP or the board's own report. A failed broadcast is
//* reported and doesn't stop what saved the state.
class DeviceStateChanged implements ShouldBroadcastNow, ShouldRescue
{
	use InteractsWithSockets;

	/**
	 * @param Device $device
	 * @param array<string, mixed> $state the saved fields, e.g. ['brightness' => 20]
	 */
	public function __construct(private Device $device, private array $state) {}

	public function broadcastOn(): array
	{
		return array_filter([$this->device->board->broadcast_channel()]);
	}

	public function broadcastAs(): string
	{
		return 'device.state';
	}

	public function broadcastWith(): array
	{
		return [
			'uuid'	=> $this->device->uuid,
			'state'	=> (object) $this->state,
		];
	}
}
