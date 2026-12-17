<?php

namespace App\Models;

use App\Services\AutomationRun;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Blocks on a board, wired together, that set devices' states. What the blocks do,
 * and how a change, a tick or the end of a wait passes along the wires, is in
 * AutomationRun.
 *
 * Groups only outline blocks on the board, with a title and a description.
 *
 * Blocks: [{id, type: "device", position: {x, y}, data: {device: <uuid>}},
 *          {id, type: "condition", position, data: {operator: ">", value: 25}},
 *          {id, type: "switch", position, data: {cases: [{id, operator: "<", value: 16}, ...]}},
 *          {id, type: "and", "or" or "not", position, data: {}},
 *          {id, type: "set_state", position, data: {devices: [<uuid>, ...], state: {on: true}}},
 *          {id, type: "adjust", position, data: {devices: [<uuid>, ...], by: {brightness: -10}, toggle: ["on_off"]}},
 *          {id, type: "every" or "sleep", position, data: {amount: 5, unit: "minutes"}},
 *          {id, type: "loop", position, data: {until: true, operator: ">=", value: 20, amount: 1, unit: "minutes"}},
 *          {id, type: "group", position, data: {title, description, width, height}}]
 * Wires: [{id, source: <block id>, sourceHandle: <output>, target: <block id>, targetHandle: "in"}]
 *        The output is a Device block's state field, "out" (Then) or "else", a Switch
 *        case's id or "default", or a Loop's "do" or "done".
 */
class Automation extends Model
{
	use HasUuids;

	//* What a Condition block can compare with
	const OPERATORS = ['=', '!=', '>', '<', '>=', '<='];

	//* What an Every or a Sleep block counts in, in seconds
	const UNITS = ['seconds' => 1, 'minutes' => 60, 'hours' => 3600];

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
		static::saved(function (Automation $automation) {
			Cache::forget(self::cache_key($automation->home_id));

			if ($automation->wasRecentlyCreated || $automation->wasChanged(['blocks', 'wires', 'is_enabled'])) {
				$automation->set_timers();
				$automation->start_loops();
			}
		});

		static::deleted(fn(Automation $automation) => Cache::forget(self::cache_key($automation->home_id)));
	}

	/** @return BelongsTo */
	public function home()
	{
		return $this->belongsTo(Home::class);
	}

	/** @return HasMany */
	public function timers()
	{
		return $this->hasMany(AutomationTimer::class);
	}

	/**
	 * Get the channel its open board listens on, to see it at work
	 *
	 * @return PrivateChannel
	 */
	public function broadcast_channel(): PrivateChannel
	{
		return new PrivateChannel("automations.{$this->uuid}");
	}

	/**
	 * Get when its waiting blocks fire next: an Every's next time, a Sleep's end, a Loop's next round
	 *
	 * @return object ISO 8601 times keyed by the block's id, an object also when there are none
	 */
	public function due_times(): object
	{
		return (object) $this->timers
			->mapWithKeys(fn(AutomationTimer $timer) => [$timer->block_id => $timer->due_at->toIso8601String()])
			->all();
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
	 * @param Device $device
	 * @param Collection<string, mixed> $before the device's states before the change
	 * @param Collection<string, mixed> $changed the fields that were saved, e.g. ['temperature' => 26.5]
	 * @return void
	 */
	public function run(Device $device, Collection $before, Collection $changed): void
	{
		(new AutomationRun($this))->after_change($device, $before, $changed);
	}

	/**
	 * Run the automation from a block whose timer went off: an Every block's tick, a Sleep's end, a Loop's next round
	 *
	 * @param string $block_id
	 * @return void
	 */
	public function wake(string $block_id): void
	{
		(new AutomationRun($this))->wake($block_id);
	}

	/**
	 * Start the Loops that have to repeat as the devices are now, while the automation is on
	 *
	 * @return void
	 */
	public function start_loops(): void
	{
		if ($this->is_enabled && collect($this->blocks)->contains('type', 'loop')) {
			(new AutomationRun($this))->start_loops();
		}
	}

	/**
	 * Set the devices' states and push them to their boards
	 *
	 * Only the home's devices that can be commanded and are online are set, and only
	 * with the states they still have. The automations that read them run in turn.
	 * A board that can't be reached doesn't stop what set the automation off.
	 *
	 * @param array<string, array<string, mixed>> $states each device's states, keyed by its uuid
	 * @return void
	 */
	public function set_states(array $states): void
	{
		self::$depth++;

		try {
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
		} catch (\Throwable $th) {
			report($th);
		} finally {
			self::$depth--;
		}
	}

	/**
	 * Keep the timers in step with the board
	 *
	 * While the automation is on, each Every block has a timer for its next time.
	 * A Sleep that's waiting and a Loop that's repeating go on, unless their block
	 * was removed. Switched off, it has none.
	 *
	 * @return void
	 */
	public function set_timers(): void
	{
		$blocks	= collect($this->is_enabled ? $this->blocks : []);
		$every	= $blocks->where('type', 'every');

		$this->timers()->whereNotIn('block_id', $blocks->whereIn('type', ['every', 'sleep', 'loop'])->pluck('id'))->delete();

		if ($every->isNotEmpty()) {
			AutomationTimer::upsert(
				$every->map(fn(array $block) => [
					'automation_id'	=> $this->id,
					'block_id'		=> $block['id'],
					'due_at'		=> self::next_tick($block['data']),
				])->values()->all(),
				['automation_id', 'block_id'],
				['due_at'],
			);
		}
	}

	/**
	 * Get how long an Every, a Sleep or a Loop block counts: its time, its wait, the time between its rounds
	 *
	 * @param array{amount?: int, unit?: string} $data
	 * @return int in seconds
	 */
	public static function seconds(array $data): int
	{
		return max(1, (int) ($data['amount'] ?? 1)) * (self::UNITS[$data['unit'] ?? ''] ?? 1);
	}

	/**
	 * Get an Every block's next time: on the clock, so every 5 minutes is at :00, :05, :10...
	 *
	 * @param array{amount?: int, unit?: string} $data
	 * @return Carbon
	 */
	public static function next_tick(array $data): Carbon
	{
		$seconds	= self::seconds($data);
		$now		= now();

		return $now->copy()->setTimestamp((intdiv($now->timestamp, $seconds) + 1) * $seconds);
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
	 * Get the home's enabled automations, cached until one of them changes
	 *
	 * @param int $home_id
	 * @return Collection<int, Automation>
	 */
	private static function enabled_in_home(int $home_id): Collection
	{
		return Cache::rememberForever(self::cache_key($home_id), fn() => self::where('home_id', $home_id)
			->where('is_enabled', true)
			->get(['id', 'uuid', 'home_id', 'blocks', 'wires']));
	}

	/**
	 * Get the cache key of the home's enabled automations
	 *
	 * @param int $home_id
	 * @return string
	 */
	private static function cache_key(int $home_id): string
	{
		return "homes.{$home_id}.enabled_automations";
	}
}
