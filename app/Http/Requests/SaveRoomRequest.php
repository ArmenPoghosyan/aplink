<?php

namespace App\Http\Requests;

use App\Models\{Home, Room};
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Creates or edits a room, together with the devices and scenes placed in it
 */
class SaveRoomRequest extends FormRequest
{
	/**
	 * Determine if the user is authorized to make this request.
	 */
	public function authorize(): bool
	{
		return $this->user()->can('update', $this->home());
	}

	/**
	 * Get the validation rules that apply to the request.
	 *
	 * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
	 */
	public function rules(): array
	{
		/** @var Room|null */
		$room = $this->route('room');

		return [
			'name'		=> [
				'required',
				'string',
				'max:255',
				Rule::unique('rooms')->where('home_id', $this->home()->id)->ignore($room),
			],

			'devices'	=> 'array',
			'devices.*'	=> [
				'string',
				Rule::in($this->home()->devices()->pluck('devices.uuid')),
			],

			'scenes'	=> 'array',
			'scenes.*'	=> [
				'string',
				Rule::in($this->home()->scenes()->pluck('uuid')),
			],
		];
	}

	/**
	 * Get the home of the room
	 *
	 * @return Home
	 */
	public function home(): Home
	{
		return $this->route('home');
	}
}
