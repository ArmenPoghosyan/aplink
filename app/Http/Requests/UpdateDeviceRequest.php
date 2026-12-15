<?php

namespace App\Http\Requests;

use App\Models\Device;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDeviceRequest extends FormRequest
{
	/**
	 * Determine if the user is authorized to make this request.
	 */
	public function authorize(): bool
	{
		return $this->user()->can('update', $this->route('device'));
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

		return [
			'name'		=> 'sometimes|required|string|max:255',

			//* Only a room of the device's own home
			'room_id'	=> [
				'sometimes',
				'nullable',
				'integer',
				Rule::exists('rooms', 'id')->where('home_id', $device->board->home_id),
			],

			//* None: the colour of its type
			'tone'		=> ['sometimes', 'nullable', Rule::in(config('device.tones'))],
		];
	}
}
