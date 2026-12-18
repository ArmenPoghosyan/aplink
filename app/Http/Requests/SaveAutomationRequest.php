<?php

namespace App\Http\Requests;

use App\Models\{Ability, Automation, Device, Home, Room};
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Creates an automation or a scene, or saves its board as it was left: the blocks with
 * their settings and places, the wires, the view and the grid snap (see Automation).
 * A scene is also moved to another room with it.
 */
class SaveAutomationRequest extends FormRequest
{
	//* The kinds of blocks on a board. A group is an outline with a title around other blocks.
	const BLOCK_TYPES = ['device', 'start', 'condition', 'switch', 'and', 'or', 'not', 'between', 'set_state', 'adjust', 'scene', 'every', 'at', 'sleep', 'loop', 'group'];

	//* The blocks that set an automation off, which a scene, set only by hand, doesn't have: when
	//* it's run by hand, and by the clock. Setting a scene sets off its blocks nothing is wired into.
	const TRIGGERS = ['start', 'every', 'at'];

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
			//* An automation stays one, and a scene a scene
			'is_scene'				=> $this->automation() ? 'prohibited' : 'sometimes|boolean',
			'is_enabled'			=> 'sometimes|boolean',
			'snap'					=> 'sometimes|boolean',
			//* The room a scene is shown in on the dashboard, one of its home's, or none
			'room_uuid'				=> [
				'sometimes',
				Rule::prohibitedIf(!$this->is_scene()),
				'nullable',
				'uuid',
				Rule::exists('rooms', 'uuid')->where('home_id', $this->home()->id),
			],

			'viewport'				=> 'sometimes|nullable|array:x,y,zoom',
			'viewport.x'			=> 'required_with:viewport|numeric',
			'viewport.y'			=> 'required_with:viewport|numeric',
			'viewport.zoom'			=> 'required_with:viewport|numeric|between:0.1,4',

			'blocks'				=> 'sometimes|array|max:200',
			'blocks.*'				=> 'array:id,type,position,data',
			'blocks.*.id'			=> 'required|string|max:64|distinct',
			'blocks.*.type'			=> ['required', Rule::in($this->is_scene() ? array_diff(self::BLOCK_TYPES, self::TRIGGERS) : self::BLOCK_TYPES)],
			'blocks.*.position'		=> 'required|array:x,y',
			'blocks.*.position.x'	=> 'required|numeric',
			'blocks.*.position.y'	=> 'required|numeric',
			'blocks.*.data'			=> 'present|array:device,devices,scene,until,operator,value,cases,state,by,toggle,amount,unit,when,time,offset,days,from,to,title,description,width,height',
			//* A Device block shows one of the home's devices. A Set State or an Adjust block changes the
			//* same states on some of them, maybe none yet (a Set State saved before it could take more
			//* has a device instead).
			'blocks.*.data.device'	=> ['nullable', 'required_if:blocks.*.type,device', 'string', Rule::in($devices->keys())],
			'blocks.*.data.devices'		=> 'nullable|array|max:50',
			//* A Scene block sets one of the home's scenes, none until one is picked, and a scene not itself
			'blocks.*.data.scene'		=> ['nullable', 'string', Rule::in($this->scene_uuids())],
			//* Whether a Loop repeats until its state holds, or on and on
			'blocks.*.data.until'		=> 'nullable|boolean',
			'blocks.*.data.operator'	=> ['nullable', Rule::in(Automation::OPERATORS)],
			'blocks.*.data.value'	=> ['nullable', $this->switch_or_number(...)],
			//* A Switch's cases, each with an output of its own
			'blocks.*.data.cases'				=> 'nullable|array|max:12',
			'blocks.*.data.cases.*'				=> 'array:id,operator,value',
			'blocks.*.data.cases.*.id'			=> 'required|string|max:64',
			'blocks.*.data.cases.*.operator'	=> ['required', Rule::in(Automation::OPERATORS)],
			'blocks.*.data.cases.*.value'		=> ['nullable', $this->switch_or_number(...)],
			'blocks.*.data.state'	=> 'nullable|array',
			'blocks.*.data.by'		=> 'nullable|array',
			'blocks.*.data.toggle'	=> 'nullable|array',
			//* How often an Every block fires, how long a Sleep waits, how long a Loop waits between rounds
			'blocks.*.data.amount'	=> 'nullable|required_if:blocks.*.type,every,sleep,loop|integer|between:1,999',
			'blocks.*.data.unit'	=> ['nullable', 'required_if:blocks.*.type,every,sleep,loop', Rule::in(array_keys(Automation::UNITS))],
			//* An At block's time of day, and the days of the week it fires on (also a Between's)
			...self::time_rules('blocks.*.data'),
			'blocks.*.data.days'	=> 'nullable|array|max:7',
			'blocks.*.data.days.*'	=> 'integer|between:1,7',
			//* When a Between block's window opens and closes
			'blocks.*.data.from'	=> 'nullable|required_if:blocks.*.type,between|array:when,time,offset',
			'blocks.*.data.to'		=> 'nullable|required_if:blocks.*.type,between|array:when,time,offset',
			...self::time_rules('blocks.*.data.from'),
			...self::time_rules('blocks.*.data.to'),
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

			...$this->state_rules($blocks, $devices),
		];
	}

	/**
	 * Get the validated changes, with the blocks in the order they came in and the room by its id
	 *
	 * Validation puts the Set State and Adjust blocks, which have rules of their own, first.
	 * A scene moved to another room leaves its dashboard group, which stays in the old one.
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

		if (array_key_exists('room_uuid', $changes)) {
			$changes['room_id'] = $changes['room_uuid'] ? Room::where('uuid', $changes['room_uuid'])->value('id') : null;

			if ($changes['room_id'] != $this->automation()?->room_id) {
				$changes['tile_group_id'] = null;
			}

			unset($changes['room_uuid']);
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
	 * Check whether it's a scene that's being saved or created
	 *
	 * @return bool
	 */
	public function is_scene(): bool
	{
		return $this->automation()?->is_scene ?? $this->boolean('is_scene');
	}

	/**
	 * Get the uuids of the scenes its Scene blocks can set: the home's, but itself
	 *
	 * @return Collection<int, string>
	 */
	private function scene_uuids(): Collection
	{
		return $this->home()->automations()
			->where('is_scene', true)
			->when($this->automation(), fn($query, Automation $automation) => $query->whereKeyNot($automation->id))
			->pluck('uuid');
	}

	/**
	 * Get the rules of the devices each block sent changes, and of the states it changes: those its devices have
	 *
	 * A Set State block sets them to values, an Adjust block raises or lowers its devices'
	 * numbers (a brightness...) by an amount, at most from one end of the state to the other,
	 * and toggles their on and offs.
	 *
	 * @param mixed $blocks
	 * @param Collection<string, Device> $devices the home's, keyed by uuid
	 * @return array<string, array<mixed>>
	 */
	private function state_rules(mixed $blocks, Collection $devices): array
	{
		$rules = [];

		foreach (is_array($blocks) ? $blocks : [] as $index => $block) {
			//* A block takes each of the home's devices once, other blocks can take it too
			//* ("distinct" on blocks.*.data.devices.* would compare the devices of all the blocks)
			$rules["blocks.{$index}.data.devices.*"] = ['string', 'distinct', Rule::in($devices->keys())];

			$uuids	= $block['data']['devices'] ?? [$block['data']['device'] ?? null];
			$picked	= collect(is_array($uuids) ? $uuids : [])
				->map(fn($uuid) => is_string($uuid) ? $devices->get($uuid) : null)
				->filter()
				->values();

			if ($picked->isEmpty()) {
				continue;
			}

			$rules = [...$rules, ...match ($block['type'] ?? null) {
				'set_state'	=> UpdateDeviceStateRequest::state_rules($picked, "blocks.{$index}.data.state", required: false),
				'adjust'	=> self::adjust_rules($picked, "blocks.{$index}.data"),
				default		=> [],
			}];
		}

		return $rules;
	}

	/**
	 * Get the rules of what an Adjust block changes: by how much each number its devices have
	 * changes ("by"), and which of their on and offs it toggles ("toggle")
	 *
	 * @param Collection<int, Device> $devices
	 * @param string $key the block's data
	 * @return array<string, array<mixed>>
	 */
	private static function adjust_rules(Collection $devices, string $key): array
	{
		$states		= $devices->flatMap(fn(Device $device) => $device->abilities)
			->map(fn(Ability $ability) => config("device.abilities.{$ability->id}"))
			->keyBy('field');
		$numbers	= $states->filter(fn(?array $config) => ($config['control']['type'] ?? null) === 'slider');
		$switches	= $states->filter(fn(?array $config) => ($config['control']['type'] ?? null) === 'toggle');

		$rules = [
			"{$key}.by"			=> ['nullable', 'array:' . $numbers->keys()->implode(',')],
			"{$key}.toggle.*"	=> ['string', 'distinct', Rule::in($switches->keys())],
		];

		foreach ($numbers as $field => $config) {
			$range = isset($config['min'], $config['max']) ? $config['max'] - $config['min'] : null;

			$rules["{$key}.by.{$field}"] = [
				'sometimes',
				in_array($config['type'], ['int', 'integer'], true) ? 'integer' : 'numeric',
				'not_in:0',
				...($range === null ? [] : ["between:-{$range},{$range}"]),
			];
		}

		return $rules;
	}

	/**
	 * The rules for a time of day at $key: on the clock, or the sunrise or sunset give or
	 * take up to 12 hours (see TimeOfDay)
	 *
	 * @param string $key e.g. "blocks.*.data.from"
	 * @return array<string, mixed>
	 */
	private static function time_rules(string $key): array
	{
		return [
			"{$key}.when"	=> ['nullable', Rule::in(['time', 'sunrise', 'sunset'])],
			"{$key}.time"	=> ['nullable', "required_if:{$key}.when,time", 'date_format:H:i'],
			"{$key}.offset"	=> 'nullable|integer|between:-720,720',
		];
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
