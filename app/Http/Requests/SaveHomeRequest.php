<?php

namespace App\Http\Requests;

use App\Models\Home;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Creates a home, or changes an existing one's name, time zone or location
 */
class SaveHomeRequest extends FormRequest
{
	/**
	 * Determine if the user is authorized to make this request.
	 */
	public function authorize(): bool
	{
		/** @var Home|null */
		$home = $this->route('home');

		return !$home || $this->user()->can('update', $home);
	}

	/**
	 * Get the validation rules that apply to the request.
	 *
	 * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
	 */
	public function rules(): array
	{
		return [
			'name'		=> [$this->route('home') ? 'sometimes' : 'required', 'string', 'max:255'],
			'timezone'	=> ['sometimes', 'required', 'timezone:all'],

			//* Both or neither
			'latitude'	=> ['sometimes', 'nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
			'longitude'	=> ['sometimes', 'nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
		];
	}
}
