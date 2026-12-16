<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Blocks on a board, wired together. A Device block gives each state of a device, a
 * Condition block compares the state wired to it with a value. The moment that turns
 * true, the Set State blocks wired to the condition's "then" output set their device's
 * states; the moment it turns false, those wired to its "else" output.
 *
 * Groups only outline blocks on the board, with a title and a description.
 *
 * Blocks: [{id, type: "device", position: {x, y}, data: {device: <uuid>}},
 *          {id, type: "condition", position, data: {operator: ">", value: 25}},
 *          {id, type: "set_state", position, data: {device: <uuid>, state: {on: true}}},
 *          {id, type: "group", position, data: {title, description, width, height}}]
 * Wires: [{id, source: <block id>, sourceHandle: <state field>, "out" (then) or "else", target: <block id>, targetHandle: "in"}]
 */
class Automation extends Model
{
	use HasUuids;

	//* What a Condition block can compare with
	const OPERATORS = ['=', '!=', '>', '<', '>=', '<='];

	//* How many automations can set each other off in a row: one that switches a light on
	//* can set off another, but two that keep switching each other stop here
	const MAX_DEPTH = 3;

	//* How many automations are setting states right now, one inside the other
	private static int $depth = 0;

	protected $fillable = [
		'home_id',
		'name',
		'is_enabled',
		'blocks',
		'wires',
		'viewport',
		'snap',
	];

	protected $casts = [
		'is_enabled'	=> 'boolean',
		'blocks'		=> 'array',
		'wires'			=> 'array',
		'viewport'		=> 'array',
		'snap'			=> 'boolean',
	];

	//* A new automation is on, with an empty board whose blocks snap to the grid
	protected $attributes = [
		'is_enabled'	=> true,
		'blocks'		=> '[]',
		'wires'			=> '[]',
		'snap'			=> true,
	];

	/**
	 * The uuid names it outside, in the routes too; the id stays the key
	 *
	 * @return array<int, string>
	 */
	public function uniqueIds(): array
	{
		return ['uuid'];
	}

	public function getRouteKeyName(): string
	{
		return 'uuid';
	}

	protected static function booted(): void
	{
		static::saved(fn(Automation $automation) => Cache::forget(self::cache_key($automation->home_id)));
		static::deleted(fn(Automation $automation) => Cache::forget(self::cache_key($automation->home_id)));
	}

	/** @return BelongsTo */
	public function home()
	{
		return $this->belongsTo(Home::class);
	}

	/**
	 * Get the enabled automations of the device's home that read its states
	 *
	 * @param Device $device
	 * @return Collection<int, Automation>
	 */
	public static function watching(Device $device): Collection
	{
		$home_id = $device->board?->home_id;

		if (!$home_id || self::$depth >= self::MAX_DEPTH) {
			return collect();
		}

		return self::enabled_in_home($home_id)->filter(fn(Automation $automation) => $automation->reads($device));
	}

	/**
	 * Check whether an automation is setting states right now
	 *
	 * @return bool
	 */
	public static function is_running(): bool
	{
		return self::$depth > 0;
	}

	/**
	 * Run the automation for a change of the device's state
	 *
	 * Each condition that the change turns true has the Set State blocks of its "then"
	 * output set their device's states, and each one it turns false those of its "else"
	 * output. A board that can't be reached doesn't stop the change itself.
	 *
	 * @param Device $device
	 * @param Collection<string, mixed> $before the device's states before the change
	 * @param Collection<string, mixed> $changed the fields that were saved, e.g. ['temperature' => 26.5]
	 * @return void
	 */
	public function run(Device $device, Collection $before, Collection $changed): void
	{
		$states = $this->states_to_set($device, $before, $changed);

		if (!$states) {
			return;
		}

		self::$depth++;

		try {
			$this->set_states($states);
		} catch (\Throwable $th) {
			report($th);
		} finally {
			self::$depth--;
		}
	}

	/**
	 * Check whether the automation has a block of the device's states
	 *
	 * @param Device $device
	 * @return bool
	 */
	private function reads(Device $device): bool
	{
		return collect($this->blocks)->contains(
			fn($block) => ($block['type'] ?? null) === 'device' && ($block['data']['device'] ?? null) === $device->uuid
		);
	}

	/**
	 * Get the states the Set State blocks set, for the conditions the change turns true or false
	 *
	 * @param Device $device
	 * @param Collection<string, mixed> $before
	 * @param Collection<string, mixed> $changed
	 * @return array<string, array<string, mixed>> each device's states, keyed by its uuid
	 */
	private function states_to_set(Device $device, Collection $before, Collection $changed): array
	{
		$blocks	= collect($this->blocks)->keyBy('id');
		$states	= [];

		foreach ($this->wires as $wire) {
			$source		= $blocks->get($wire['source'] ?? null);
			$condition	= $blocks->get($wire['target'] ?? null);
			$field		= $wire['sourceHandle'] ?? null;

			$reads_change = ($source['type'] ?? null) === 'device'
				&& ($source['data']['device'] ?? null) === $device->uuid
				&& $changed->has($field)
				&& ($condition['type'] ?? null) === 'condition';

			if (!$reads_change) {
				continue;
			}

			$held	= self::holds($condition['data'] ?? [], $before->get($field));
			$holds	= self::holds($condition['data'] ?? [], $changed->get($field));

			//* Only the moment it turns true or false, not while it stays so
			if ($held === $holds) {
				continue;
			}

			$output = $holds ? 'out' : 'else';

			foreach ($this->wires as $next) {
				$is_from_output	= ($next['source'] ?? null) === $condition['id'] && ($next['sourceHandle'] ?? null) === $output;
				$set_state		= $is_from_output ? $blocks->get($next['target'] ?? null) : null;
				$uuid			= $set_state['data']['device'] ?? null;

				if (($set_state['type'] ?? null) === 'set_state' && $uuid && !empty($set_state['data']['state'])) {
					$states[$uuid] = [...$states[$uuid] ?? [], ...$set_state['data']['state']];
				}
			}
		}

		return $states;
	}

	/**
	 * Set the devices' states and push them to their boards
	 *
	 * Only the home's devices that can be commanded and are online are set, and only
	 * with the states they still have.
	 *
	 * @param array<string, array<string, mixed>> $states each device's states, keyed by its uuid
	 * @return void
	 * @throws \Throwable when the broker can't be reached
	 */
	private function set_states(array $states): void
	{
		$devices = Device::inHome($this->home_id)
			->whereIn('uuid', array_keys($states))
			->where('is_passive', false)
			->with('abilities', 'states', 'board.channel')
			->get()
			//* No channel until the board has announced itself with /iam
			->filter(fn(Device $device) => $device->board->channel);

		$states = $devices->mapWithKeys(function (Device $device) use ($states) {
			$fields = $device->abilities->map(fn(Ability $ability) => Ability::get_ability_field($ability->id));

			return [$device->uuid => array_intersect_key($states[$device->uuid], $fields->flip()->all())];
		})->filter();

		Device::push_states($devices->filter(fn(Device $device) => $states->has($device->uuid)), $states->all());
	}

	/**
	 * Check whether a Condition block holds for the value
	 *
	 * @param array{operator?: string, value?: mixed} $condition
	 * @param mixed $value null when the device hasn't had the state yet
	 * @return bool
	 */
	private static function holds(array $condition, mixed $value): bool
	{
		$expected = $condition['value'] ?? null;

		if ($value === null || $expected === null) {
			return false;
		}

		return match ($condition['operator'] ?? null) {
			'='		=> $value == $expected,
			'!='	=> $value != $expected,
			'>'		=> $value > $expected,
			'<'		=> $value < $expected,
			'>='	=> $value >= $expected,
			'<='	=> $value <= $expected,
			default	=> false,
		};
	}

	/**
	 * Get the home's enabled automations, cached until one of them changes
	 *
	 * @param int $home_id
	 * @return Collection<int, Automation>
	 */
	private static function enabled_in_home(int $home_id): Collection
	{
		return Cache::rememberForever(self::cache_key($home_id), fn() => self::where('home_id', $home_id)
			->where('is_enabled', true)
			->get(['id', 'home_id', 'blocks', 'wires']));
	}

	/**
	 * Get the cache key of the home's enabled automations
	 *
	 * @param int $home_id
	 * @return string
	 */
	private static function cache_key(int $home_id): string
	{
		return "homes.{$home_id}.automations";
	}
}
