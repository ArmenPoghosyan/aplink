<?php

namespace App\Mcp\Tools;

use App\Helpers\ChangedBy;
use App\Http\Requests\UpdateDeviceStateRequest;
use App\Models\Device;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\{IsDestructive, IsIdempotent};

#[Description('Change the state of one or more devices: switch them on or off, set the brightness, colour, speed or effect. The devices of one board switch together. Gives back their new state.')]
#[IsDestructive(false)]
#[IsIdempotent]
class ControlDevices extends DeviceTool
{
	/**
	 * Handle the tool request.
	 */
	public function handle(Request $request): Response
	{
		$validated = $request->validate([
			'changes'			=> ['required', 'array', 'min:1'],
			'changes.*.device'	=> ['required', 'string', 'distinct'],
			'changes.*.state'	=> ['required', 'array'],
		]);

		$changes	= collect($validated['changes'])->mapWithKeys(fn(array $change) => [$change['device'] => $change['state']]);
		$devices	= $this->devices_of($request->user())->whereIn('uuid', $changes->keys())->get();

		if ($unknown = $changes->keys()->diff($devices->pluck('uuid'))->first()) {
			return Response::error("There is no device with the id {$unknown}. list-devices gives the ids.");
		}

		//* As the web interface checks them, each against its own abilities
		$states = [];

		foreach ($devices as $device) {
			if ($request->user()->cant('control', $device)) {
				return Response::error("{$device->name} only reports its state, it can't be controlled.");
			}

			if (!$this->is_online($device)) {
				return Response::error("{$device->name} is offline.");
			}

			$validator = Validator::make(
				['state' => $changes[$device->uuid]],
				UpdateDeviceStateRequest::state_rules($device, 'state'),
			);

			if ($validator->fails()) {
				return Response::error("{$device->name}: {$validator->errors()->first()}");
			}

			$states[$device->uuid] = $validator->validated()['state'];
		}

		try {
			Device::push_states($devices, $states, ChangedBy::assistant($request->user()));
		} catch (\Throwable $th) {
			report($th);
			return Response::error("Couldn't reach the devices. Try again.");
		}

		//* Pushing them already updated the loaded states
		return Response::json(['devices' => $devices->map($this->state_of(...))]);
	}

	/**
	 * Get the tool's input schema.
	 */
	public function schema(JsonSchema $schema): array
	{
		return [
			'changes'	=> $schema->array()
				->items($schema->object([
					'device'	=> $schema->string()
						->description('The id of the device, from list-devices')
						->required(),
					'state'		=> $schema->object()
						->description('The state fields to change, with their new values as list-devices describes them, e.g. {"on_off": true, "brightness": 40}')
						->required(),
				]))
				->min(1)
				->description('One change per device')
				->required(),
		];
	}
}
