<?php

namespace App\Http\Requests;

use App\Models\Home;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Puts a home's devices, scenes and groups in the order they are shown in on the dashboard
 */
class OrderTilesRequest extends FormRequest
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
		$home = $this->home();

		return [
			//* The uuids of the home's devices, scenes and groups, mixed, in their new order
			'tiles'		=> 'required|array',
			'tiles.*'	=> [
				'string',
				'distinct',
				Rule::in(
					$home->devices()->pluck('devices.uuid')
						->concat($home->scenes()->pluck('uuid'))
						->concat($home->groups()->pluck('uuid'))
				),
			],
		];
	}

	/**
	 * Get the home of the devices and scenes
	 *
	 * @return Home
	 */
	public function home(): Home
	{
		return $this->route('home');
	}
}
