<?php

namespace App\Http\Requests;

use App\Models\Home;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Puts a home's devices in the order they are shown in
 */
class OrderDevicesRequest extends FormRequest
{
	/**
	 * Determine if the user is authorized to make this request.
	 */
	public function authorize(): bool
	{
		//* Everyone in the home sees the same order, so those who arrange the rooms set it
		return $this->user()->can('update', $this->home());
	}

	/**
	 * Get the validation rules that apply to the request.
	 *
	 * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
	 */
	public function rules(): array
	{
		return [
			'devices'	=> 'required|array',
			'devices.*'	=> [
				'string',
				'distinct',
				Rule::in($this->home()->devices()->pluck('devices.uuid')),
			],
		];
	}

	/**
	 * Get the home of the devices
	 *
	 * @return Home
	 */
	public function home(): Home
	{
		return $this->route('home');
	}
}
