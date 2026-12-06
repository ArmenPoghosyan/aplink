<?php

namespace App\Http\Requests;

use App\Models\Home;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Creates a home, or renames an existing one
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
			'name'	=> 'required|string|max:255',
		];
	}
}
