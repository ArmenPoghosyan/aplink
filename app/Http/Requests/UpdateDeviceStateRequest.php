<?php

namespace App\Http\Requests;

use App\Models\{Ability, Device};
use Illuminate\Foundation\Http\FormRequest;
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
		/** @var Device */
		$device = $this->route('device');
		$fields	= $device->abilities->mapWithKeys(fn(Ability $ability) => [
			$ability->id => Ability::get_ability_field($ability->id),
		]);

		//* Only the fields of the device's own abilities are accepted
		$rules = [
			'state'	=> ['required', 'array:' . $fields->implode(',')],
		];

		foreach ($fields as $ability_id => $field) {
			$rules["state.{$field}"] = ['sometimes', ...Ability::get_rules($ability_id)];

			//* A mode takes only the settings the board supports (all of them until it has said)
			if ($settings = config("modes.{$field}")) {
				$rules["state.{$field}"][] = Rule::in($device->modes[$field] ?? array_keys($settings));
			}
		}

		return $rules;
	}
}
