<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\{ControlDevices, GetDeviceStates, ListDevices};
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\{Instructions, Name, Version};

#[Name('APLink')]
#[Version('1.0.0')]
#[Instructions(<<<'MARKDOWN'
	Controls the smart devices in the user's APLink homes: lights, LED strips, heaters, fans and sensors.

	Start with list-devices. It gives each device's id, its home and room, and the state fields it takes.
	Read the current state with get-device-states, and change it with control-devices.

	- on_off switches a device on (true) or off (false).
	- brightness is a percentage, 0 to 100.
	- color is a 24-bit RGB number, e.g. 16711680 (0xFF0000) for red, 16777215 for white. Setting a colour ends the running effect.
	- speed and effect take the value of one of the device's options.
	- temperature and humidity are measured, they can't be set.

	An offline device can't be controlled, and a device that only reports its state never can.
	MARKDOWN)]
class AplinkServer extends Server
{
	protected array $tools = [
		ListDevices::class,
		GetDeviceStates::class,
		ControlDevices::class,
	];
}
