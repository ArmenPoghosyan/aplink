<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\{IsIdempotent, IsReadOnly};

#[Description("Get the current state of devices: their state fields with the values, whether each is online and when its board was last heard from. Leave out `devices` to get every device in the user's homes.")]
#[IsReadOnly]
#[IsIdempotent]
class GetDeviceStates extends DeviceTool
{
	/**
	 * Handle the tool request.
	 */
	public function handle(Request $request): Response
	{
		$validated	= $request->validate([
			'devices'	=> ['sometimes', 'array'],
			'devices.*'	=> ['string'],
		]);
		$uuids		= $validated['devices'] ?? null;

		$devices = $this->devices_of($request->user())
			->when($uuids !== null, fn($query) => $query->whereIn('uuid', $uuids))
			->get();

		if ($uuids !== null && ($unknown = collect($uuids)->diff($devices->pluck('uuid'))->first())) {
			return Response::error("There is no device with the id {$unknown}. list-devices gives the ids.");
		}

		return Response::json(['devices' => $devices->map($this->state_of(...))]);
	}

	/**
	 * Get the tool's input schema.
	 */
	public function schema(JsonSchema $schema): array
	{
		return [
			'devices'	=> $schema->array()
				->items($schema->string())
				->description('The ids of the devices, from list-devices'),
		];
	}
}
