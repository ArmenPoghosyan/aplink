<?php

namespace App\Mcp\Tools;

use App\Helpers\DeviceCatalog;
use App\Models\Device;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\{IsIdempotent, IsReadOnly};

#[Description("List the devices in the user's homes: the id of each, its name, type, home and room, whether it's online and can be controlled, and the state fields it takes with their values.")]
#[IsReadOnly]
#[IsIdempotent]
class ListDevices extends DeviceTool
{
	/**
	 * Handle the tool request.
	 */
	public function handle(Request $request): Response
	{
		$types		= DeviceCatalog::types();
		$abilities	= DeviceCatalog::abilities();

		$devices = $this->devices_of($request->user())->get()->map(fn(Device $device) => [
			'id'			=> $device->uuid,
			'name'			=> $device->name,
			'type'			=> $types[$device->type]['name'] ?? 'Device',
			'home'			=> $device->board->home->name,
			'room'			=> $device->room?->name,
			'online'		=> $this->is_online($device),
			//* A passive device, like a sensor, only reports its state
			'controllable'	=> !$device->is_passive,
			'fields'		=> $this->fields($device)->mapWithKeys(fn(string $field) => [
				$field => $this->describe_field($device, $field, $abilities[$field]),
			]),
		]);

		return Response::json(['devices' => $devices]);
	}

	/**
	 * Tell what a state field takes, e.g. {"label": "Brightness", "type": "integer", "min": 0, "max": 100, "unit": "%"}
	 *
	 * @param Device $device
	 * @param string $field
	 * @param array<string, mixed> $ability as DeviceCatalog::abilities() gives it
	 * @return array<string, mixed>
	 */
	private function describe_field(Device $device, string $field, array $ability): array
	{
		//* A mode takes one of its settings: those the board supports, or all of them until it has said
		$supported	= $device->modes[$field] ?? null;
		$options	= isset($ability['options'])
			? collect($ability['options'])->filter(fn(array $option) => !$supported || in_array($option['value'], $supported))->values()->all()
			: null;

		return array_filter([
			'label'		=> $ability['control']['label'] ?? $field,
			'type'		=> $ability['type'],
			'min'		=> $ability['min'] ?? null,
			'max'		=> $ability['max'] ?? null,
			'unit'		=> $ability['control']['unit'] ?? null,
			'options'	=> $options,
			//* Measured by the device, like the temperature
			'read_only'	=> ($ability['control']['type'] ?? null) === 'reading' ?: null,
		], fn($value) => $value !== null);
	}
}
