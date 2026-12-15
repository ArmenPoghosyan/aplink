<?php

namespace App\Helpers;

use Illuminate\Support\Arr;

/**
 * How the web interface shows devices: their types and how each ability is
 * controlled, from config/device.php and config/modes.php
 */
class DeviceCatalog
{
	/**
	 * Get how each device type is shown, keyed by the type
	 *
	 * @return array<int, array{name: string, group: string, icon: string, tone: string}>
	 */
	public static function types(): array
	{
		return array_map(fn($type) => Arr::only($type, ['name', 'group', 'icon', 'tone']), config('device.types', []));
	}

	/**
	 * Get how each ability is controlled, keyed by its state field
	 *
	 * A mode ability also gets its settings, in order, to pick from.
	 *
	 * @return array<string, array{type: string, min?: int, max?: int, control: array, options?: array}>
	 */
	public static function abilities(): array
	{
		return collect(config('device.abilities', []))
			->mapWithKeys(function ($ability) {
				$control	= Arr::only($ability, ['type', 'min', 'max', 'control']);
				$settings	= config("modes.{$ability['field']}");

				if ($settings) {
					$control['options'] = collect($settings)->map(fn($label, $value) => compact('value', 'label'))->values()->all();
				}

				return [$ability['field'] => $control];
			})
			->all();
	}
}
