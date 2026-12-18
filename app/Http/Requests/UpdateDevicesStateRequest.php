<?php

namespace App\Http\Requests;

use App\Models\Device;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;

/**
 * Validates state changes of several devices, each against its own abilities
 *
 * Takes {"devices": {"<uuid>": {"on_off": false, ...}, ...}}.
 */
class UpdateDevicesStateRequest extends FormRequest
{
	/** @var Collection<string, Device>|null */
	private ?Collection $changed_devices = null;

	/**
	 * Determine if the user is authorized to make this request.
	 */
	public function authorize(): bool
	{
		$devices = $this->devices();

		//* Every device must exist and be the user's to control
		return $devices->count() === count((array) $this->input('devices'))
			&& $devices->every(fn(Device $device) => $this->user()->can('control', $device));
	}

	/**
	 * Get the validation rules that apply to the request.
	 *
	 * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
	 */
	public function rules(): array
	{
		return $this->devices()->reduce(
			fn(array $rules, Device $device) => $rules + UpdateDeviceStateRequest::state_rules($device, "devices.{$device->uuid}"),
			['devices' => ['required', 'array']],
		);
	}

	/**
	 * The devices the request changes, keyed by uuid
	 *
	 * Loaded with what the rules, the policy and the response read.
	 *
	 * @return Collection<string, Device>
	 */
	public function devices(): Collection
	{
		return $this->changed_devices ??= Device::whereIn('uuid', array_keys((array) $this->input('devices')))
			->with('abilities', 'states', 'room', 'tile_group', 'board.home', 'board.channel')
			->get()
			->keyBy('uuid');
	}
}
