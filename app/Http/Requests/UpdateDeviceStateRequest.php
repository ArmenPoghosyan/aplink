<?php

namespace App\Http\Requests;

use App\Models\{Ability, Device};
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Validates a state change against the abilities of the device
 */
class UpdateDeviceStateRequest extends FormRequest
{
	/**
	 * Determine if the user is authorized to make this request.
	 */
	public function authorize(): bool
	{
		return $this->user()->can('control', $this->route('device'));
	}

	/**
	 * Get the validation rules that apply to the request.
	 *
	 * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
	 */
	public function rules(): array
	{
		return self::state_rules($this->route('device'), 'state');
	}

	/**
	 * The rules for a state change of the device, found at $key in the request
	 *
	 * Given several devices, the state can have the fields any of them has: each
	 * device takes those it has.
	 *
	 * @param Device|Collection<int, Device> $devices
	 * @param string $key e.g. "state"
	 * @param bool $required false to accept no fields at all
	 * @return array<string, array<mixed>>
	 */
	public static function state_rules(Device|Collection $devices, string $key, bool $required = true): array
	{
		$devices	= $devices instanceof Device ? collect([$devices]) : $devices;
		$fields		= $devices->flatMap(fn(Device $device) => $device->abilities)->mapWithKeys(fn(Ability $ability) => [
			$ability->id => Ability::get_ability_field($ability->id),
		]);

		//* Only the fields of the device's own abilities are accepted
		$rules = [
			$key	=> [$required ? 'required' : 'present', 'array:' . $fields->implode(',')],
		];

		foreach ($fields as $ability_id => $field) {
			$rules["{$key}.{$field}"] = ['sometimes', ...Ability::get_rules($ability_id)];

			//* A mode takes only the settings the board supports (all of them until it has said)
			if ($settings = config("modes.{$field}")) {
				$rules["{$key}.{$field}"][] = Rule::in(
					$devices->flatMap(fn(Device $device) => $device->modes[$field] ?? array_keys($settings))->unique()->values()->all()
				);
			}
		}

		return $rules;
	}
}
