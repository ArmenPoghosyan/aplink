<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Ability extends Model
{
	public $timestamps	= false;
	protected $fillable	= ['field'];

	/**
	 * Get Ability ID by the field name
	 *
	 * @param string $field
	 * @return int|string|false
	 */
	public static function get_ability_id(string $field)
	{
		$fields = array_map(fn($ability) => $ability['field'], config('device.abilities', []));
		return array_search($field, $fields, true);
	}

	/**
	 * Get Ability field by the ID
	 *
	 * @param int $id
	 * @return string
	 */
	public static function get_ability_field(int $id)
	{
		return config("device.abilities.{$id}.field");
	}

	/**
	 * Get the validation rules of a value for the ability
	 *
	 * @param string|int $field
	 * @return array<int, string>
	 */
	public static function get_rules(string|int $field): array
	{
		$ability_id	= is_string($field) ? self::get_ability_id($field) : $field;
		$config		= config("device.abilities.{$ability_id}", []);

		return array_values(array_filter([
			match ($config['type'] ?? null) {
				'bool', 'boolean'	=> 'boolean',
				'int', 'integer'	=> 'integer',
				'float', 'number'	=> 'numeric',
				'string'			=> 'string',
				default				=> null
			},
			isset($config['min']) ? "min:{$config['min']}" : null,
			isset($config['max']) ? "max:{$config['max']}" : null,
		]));
	}

	/**
	 * Get a number within the ability's bounds, e.g. a brightness from 0 to 100
	 *
	 * @param string $field
	 * @param int|float $value
	 * @return int|float
	 */
	public static function within_bounds(string $field, int|float $value): int|float
	{
		$config = config('device.abilities.' . self::get_ability_id($field), []);

		return min(max($value, $config['min'] ?? $value), $config['max'] ?? $value);
	}

	/**
	 * Check whether the field is a reading, like a temperature: measured by the device, never set
	 *
	 * @param string $field
	 * @return bool
	 */
	public static function is_reading(string $field): bool
	{
		return in_array($field, self::reading_fields(), true);
	}

	/**
	 * Get the fields that are readings, like temperature
	 *
	 * @return array<int, string>
	 */
	public static function reading_fields(): array
	{
		return collect(config('device.abilities', []))->where('control.type', 'reading')->pluck('field')->values()->all();
	}

	/**
	 * Get the fields that are settings, like on or off and brightness: all but the readings
	 *
	 * @return array<int, string>
	 */
	public static function setting_fields(): array
	{
		return collect(config('device.abilities', []))->pluck('field')->diff(self::reading_fields())->values()->all();
	}

	/**
	 * Get the ability value in the correct type representation
	 *
	 * @param string|int $field
	 * @param mixed $value
	 * @return mixed
	 */
	public static function convert_type(string|int $field, mixed $value)
	{
		$ability_id	= is_string($field) ? self::get_ability_id($field) : $field;
		$config		= config("device.abilities.{$ability_id}", null);

		if (!$config) return $value;

		return match ($config['type']) {
			'bool', 'boolean'	=> (bool)$value,
			'int', 'integer'	=> (int)$value,
			'float', 'number'	=> (float)$value,
			'string'			=> (string)$value,
			default				=> $value
		};
	}
}
