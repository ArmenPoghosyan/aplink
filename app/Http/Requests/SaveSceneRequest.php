<?php

namespace App\Http\Requests;

use App\Models\{Device, Home, Scene};
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a new scene, or the changes to one
 *
 * Takes {"name": "Movie night", "states": {"<device uuid>": {"on_off": true, ...}, ...}}.
 * Each device is one of the home's that can be set, and has some of its own fields.
 */
class SaveSceneRequest extends FormRequest
{
	//* How many devices a scene can set
	const MAX_DEVICES = 50;

	/**
	 * Determine if the user is authorized to make this request.
	 */
	public function authorize(): bool
	{
		$scene = $this->scene();

		return $scene ? $this->user()->can('update', $scene) : $this->user()->can('update', $this->home());
	}

	/**
	 * Get the validation rules that apply to the request.
	 *
	 * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
	 */
	public function rules(): array
	{
		$devices = $this->home()->devices()
			->where('devices.is_passive', false)
			->with('abilities')
			->get()
			->keyBy('uuid');

		//* Eloquent's only() goes by the models' ids: the base collection's by the uuids they're keyed by
		$sent = $devices->toBase()->only(array_keys((array) $this->input('states')));

		return $sent->reduce(
			fn(array $rules, Device $device) => $rules + UpdateDeviceStateRequest::state_rules($device, "states.{$device->uuid}"),
			[
				'name'		=> [$this->scene() ? 'sometimes' : 'required', 'string', 'max:255'],
				'states'	=> [$this->scene() ? 'sometimes' : 'required', 'array:' . $devices->keys()->implode(','), 'max:' . self::MAX_DEVICES],
			],
		);
	}

	/**
	 * Get the home of the scene
	 *
	 * @return Home
	 */
	public function home(): Home
	{
		return $this->route('home') ?? $this->scene()->home;
	}

	/**
	 * Get the scene being saved, null while it's being created
	 *
	 * @return Scene|null
	 */
	public function scene(): ?Scene
	{
		return $this->route('scene');
	}
}
