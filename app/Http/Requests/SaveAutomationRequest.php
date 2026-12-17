<?php

namespace App\Http\Requests;

use App\Models\{Automation, Device, Home};
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Creates an automation, or saves its board as it was left: the blocks with their
 * settings and places, the wires, the view and the grid snap (see Automation)
 */
class SaveAutomationRequest extends FormRequest
{
	//* The kinds of blocks on a board. A group is an outline with a title around other blocks.
	const BLOCK_TYPES = ['device', 'condition', 'and', 'or', 'set_state', 'every', 'sleep', 'group'];

	/**
	 * Determine if the user is authorized to make this request.
	 */
	public function authorize(): bool
	{
		$automation = $this->automation();

		return $automation ? $this->user()->can('update', $automation) : $this->user()->can('update', $this->home());
	}

	/**
	 * Get the validation rules that apply to the request.
	 *
	 * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
	 */
	public function rules(): array
	{
		$devices	= $this->home()->devices()->with('abilities')->get()->keyBy('uuid');
		$blocks		= $this->input('blocks');

		//* Wires sent without blocks go between the blocks the board has
		$block_ids	= collect(is_array($blocks) ? $blocks : $this->automation()?->blocks ?? [])
			->pluck('id')
			->filter(fn($id) => is_string($id))
			->all();

		return [
			'name'					=> [$this->automation() ? 'sometimes' : 'required', 'string', 'max:255'],
			'is_enabled'			=> 'sometimes|boolean',
			'snap'					=> 'sometimes|boolean',

			'viewport'				=> 'sometimes|nullable|array:x,y,zoom',
			'viewport.x'			=> 'required_with:viewport|numeric',
			'viewport.y'			=> 'required_with:viewport|numeric',
			'viewport.zoom'			=> 'required_with:viewport|numeric|between:0.1,4',

			'blocks'				=> 'sometimes|array|max:200',
			'blocks.*'				=> 'array:id,type,position,data',
			'blocks.*.id'			=> 'required|string|max:64|distinct',
			'blocks.*.type'			=> ['required', Rule::in(self::BLOCK_TYPES)],
			'blocks.*.position'		=> 'required|array:x,y',
			'blocks.*.position.x'	=> 'required|numeric',
			'blocks.*.position.y'	=> 'required|numeric',
			'blocks.*.data'			=> 'present|array:device,operator,value,state,amount,unit,title,description,width,height',
			//* A Device block shows one of the home's devices. A Set State block may not have one yet.
			'blocks.*.data.device'	=> ['nullable', 'required_if:blocks.*.type,device', 'string', Rule::in($devices->keys())],
			'blocks.*.data.operator'	=> ['nullable', Rule::in(Automation::OPERATORS)],
			'blocks.*.data.value'	=> ['nullable', $this->switch_or_number(...)],
			'blocks.*.data.state'	=> 'nullable|array',
			//* How often an Every block fires, how long a Sleep waits
			'blocks.*.data.amount'	=> 'nullable|required_if:blocks.*.type,every,sleep|integer|between:1,999',
			'blocks.*.data.unit'	=> ['nullable', 'required_if:blocks.*.type,every,sleep', Rule::in(array_keys(Automation::UNITS))],
			//* A group's title, description and size
			'blocks.*.data.title'		=> 'nullable|string|max:255',
			'blocks.*.data.description'	=> 'nullable|string|max:2000',
			'blocks.*.data.width'		=> 'nullable|numeric|between:120,20000',
			'blocks.*.data.height'		=> 'nullable|numeric|between:120,20000',

			'wires'					=> 'sometimes|array|max:400',
			'wires.*'				=> 'array:id,source,sourceHandle,target,targetHandle',
			'wires.*.id'			=> 'required|string|max:200',
			'wires.*.source'		=> ['required', Rule::in($block_ids)],
			'wires.*.target'		=> ['required', Rule::in($block_ids)],
			'wires.*.sourceHandle'	=> 'nullable|string|max:64',
			'wires.*.targetHandle'	=> 'nullable|string|max:64',

			...$this->set_state_rules($blocks, $devices),
		];
	}

	/**
	 * Get the validated changes, with the blocks in the order they came in
	 *
	 * Validation puts the Set State blocks, which have rules of their own, first.
	 *
	 * @return array<string, mixed>
	 */
	public function changes(): array
	{
		$changes = $this->validated();

		if (isset($changes['blocks'])) {
			ksort($changes['blocks']);
			$changes['blocks'] = array_values($changes['blocks']);
		}

		return $changes;
	}

	/**
	 * Get the home of the automation
	 *
	 * @return Home
	 */
	public function home(): Home
	{
		return $this->route('home') ?? $this->automation()->home;
	}

	/**
	 * Get the automation being saved, null while it's being created
	 *
	 * @return Automation|null
	 */
	public function automation(): ?Automation
	{
		return $this->route('automation');
	}

	/**
	 * Get the rules of the states each Set State block sent sets: only its device's, with their values
	 *
	 * @param mixed $blocks
	 * @param Collection<string, Device> $devices the home's, keyed by uuid
	 * @return array<string, array<mixed>>
	 */
	private function set_state_rules(mixed $blocks, Collection $devices): array
	{
		$rules = [];

		foreach (is_array($blocks) ? $blocks : [] as $index => $block) {
			$uuid	= $block['data']['device'] ?? null;
			$device	= is_string($uuid) ? $devices->get($uuid) : null;

			if (($block['type'] ?? null) === 'set_state' && $device) {
				$rules = [...$rules, ...UpdateDeviceStateRequest::state_rules($device, "blocks.{$index}.data.state", required: false)];
			}
		}

		return $rules;
	}

	/**
	 * A condition compares with a switch's on or off, or with a number
	 *
	 * @param string $attribute
	 * @param mixed $value
	 * @param Closure $fail
	 * @return void
	 */
	private function switch_or_number(string $attribute, mixed $value, Closure $fail): void
	{
		if (!is_bool($value) && !is_int($value) && !is_float($value)) {
			$fail('The :attribute must be on, off or a number.');
		}
	}
}
