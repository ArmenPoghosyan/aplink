<?php

namespace App\Http\Requests;

use App\Models\Home;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Puts a room's devices, scenes and groups, or what's in a group, in their places on its grid
 */
class LayoutTilesRequest extends FormRequest
{
	//* The dashboard's grids are four cells wide, and a tile is at most four cells tall
	public const COLUMNS	= 4;
	public const MAX_HEIGHT	= 4;

	/**
	 * Determine if the user is authorized to make this request.
	 */
	public function authorize(): bool
	{
		//* Everyone in the home sees the same places, so those who arrange the rooms set them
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
			//* The tiles of one grid, each with its place on it
			'tiles'			=> 'required|array',
			'tiles.*.uuid'	=> [
				'required',
				'string',
				'distinct',
				Rule::in(
					$home->devices()->pluck('devices.uuid')
						->concat($home->scenes()->pluck('uuid'))
						->concat($home->groups()->pluck('uuid'))
				),
			],
			//* The room's or group's uuid, null for the grid of what's in no room
			'tiles.*.grid'	=> 'present|nullable|uuid',
			'tiles.*.x'		=> 'required|integer|min:0|max:' . (self::COLUMNS - 1),
			'tiles.*.y'		=> 'required|integer|min:0|max:9999',
			'tiles.*.w'		=> ['required', 'integer', 'min:1', 'max:' . self::COLUMNS, $this->inside_grid(...)],
			'tiles.*.h'		=> 'required|integer|min:1|max:' . self::MAX_HEIGHT,
		];
	}

	/**
	 * Get each tile's place, by its uuid
	 *
	 * @return array<string, array{grid: ?string, x: int, y: int, w: int, h: int}>
	 */
	public function places(): array
	{
		return collect($this->validated('tiles'))
			->mapWithKeys(fn(array $tile) => [$tile['uuid'] => [
				'grid'	=> $tile['grid'],
				'x'		=> (int) $tile['x'],
				'y'		=> (int) $tile['y'],
				'w'		=> (int) $tile['w'],
				'h'		=> (int) $tile['h'],
			]])
			->all();
	}

	/**
	 * Get the home of the tiles
	 *
	 * @return Home
	 */
	public function home(): Home
	{
		return $this->route('home');
	}

	/**
	 * A tile ends at the grid's right edge at most
	 *
	 * @param string $attribute tiles.N.w
	 * @param mixed $value
	 * @param Closure $fail
	 * @return void
	 */
	private function inside_grid(string $attribute, mixed $value, Closure $fail): void
	{
		$x = $this->input(preg_replace('/\.w$/', '.x', $attribute));

		if (is_numeric($x) && is_numeric($value) && $x + $value > self::COLUMNS) {
			$fail('The tile goes past the right edge of the grid.');
		}
	}
}
