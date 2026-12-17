<?php

namespace App\Models;

use App\Helpers\ChangedBy;
use App\Services\{AutomationRun, TimeOfDay};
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
 *          {id, type: "start", position, data: {}},
 *          {id, type: "condition", position, data: {operator: ">", value: 25}},
 *          {id, type: "switch", position, data: {cases: [{id, operator: "<", value: 16}, ...]}},
 *          {id, type: "and", "or" or "not", position, data: {}},
 *          {id, type: "set_state", position, data: {devices: [<uuid>, ...], state: {on: true}}},
 *          {id, type: "adjust", position, data: {devices: [<uuid>, ...], by: {brightness: -10}, toggle: ["on_off"]}},
 *          {id, type: "scene", position, data: {scene: <uuid>}},
 *          {id, type: "every" or "sleep", position, data: {amount: 5, unit: "minutes"}},
 *          {id, type: "at", position, data: {when: "time", time: "07:30", offset: 0, days: [1, 2, 3, 4, 5]}},
 *          {id, type: "between", position, data: {from: {when: "sunset", offset: -15}, to: {when: "time", time: "06:00"}, days}},
 *          {id, type: "loop", position, data: {until: true, operator: ">=", value: 20, amount: 1, unit: "minutes"}},
 *          {id, type: "group", position, data: {title, description, width, height}}]
 * Wires: [{id, source: <block id>, sourceHandle: <output>, target: <block id>, targetHandle: "in"}]
 *        The output is a Device block's state field, "out" (Then) or "else", a Switch
 *        case's id or "default", or a Loop's "do" or "done".
 *
 * The times of day of the At and Between blocks are in TimeOfDay.
 */
class Automation extends Model
{
	use HasUuids;

	//* What a Condition block can compare with
	const OPERATORS = ['=', '!=', '>', '<', '>=', '<='];

	//* What an Every or a Sleep block counts in, in seconds
	const UNITS = ['seconds' => 1, 'minutes' => 60, 'hours' => 3600];

	//* The blocks that go by the clock, each with a timer for its next time
	const CLOCK_BLOCKS = ['every', 'at', 'between'];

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

	/** @return HasMany */
	public function logs()
	{
		return $this->hasMany(AutomationLog::class);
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
	 * Run the automation by hand, as the devices are now: its Start blocks fire too
	 *
	 * @param User $user who ran it
	 * @return void
	 */
	public function run_now(User $user): void
	{
		(new AutomationRun($this))->run_now($user);
	}

	/**
	 * Run the automation from a block whose timer went off: an Every block's tick, an At
	 * block's time, a Between's window opening or closing, a Sleep's end, a Loop's next round
	 *
	 * @param string $block_id
	 * @param Carbon|null $due_at when the timer was due; now when it's not given
	 * @return void
	 */
	public function wake(string $block_id, ?Carbon $due_at = null): void
	{
		(new AutomationRun($this))->wake($block_id, $due_at ?? now());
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
			Device::set_home_states($this->home_id, $states, ChangedBy::automation($this));
		} catch (\Throwable $th) {
			report($th);
		} finally {
			self::$depth--;
		}
	}

	/**
	 * Keep the timers in step with the board
	 *
	 * While the automation is on, each Every and At block has a timer for its next
	 * time, and each Between block for when its window next opens or closes. A Sleep
	 * that's waiting and a Loop that's repeating go on, unless their block was
	 * removed. Switched off, it has none.
	 *
	 * @return void
	 */
	public function set_timers(): void
	{
		$blocks	= collect($this->is_enabled ? $this->blocks : []);
		$due	= $blocks->whereIn('type', self::CLOCK_BLOCKS)
			->mapWithKeys(fn(array $block) => [$block['id'] => $this->next_time($block)])
			->filter();

		$this->timers()->whereNotIn('block_id', $due->keys()->merge($blocks->whereIn('type', ['sleep', 'loop'])->pluck('id')))->delete();

		if ($due->isNotEmpty()) {
			AutomationTimer::upsert(
				$due->map(fn(Carbon $due_at, string $block_id) => [
					'automation_id'	=> $this->id,
					'block_id'		=> $block_id,
					'due_at'		=> $due_at,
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
	 * Get when a block that goes by the clock next fires: an Every or an At block, or a
	 * Between block's window next opens or closes
	 *
	 * @param array $block
	 * @return Carbon|null none for another block, or one with no time to come
	 */
	public function next_time(array $block): ?Carbon
	{
		$data = $block['data'] ?? [];

		return match ($block['type'] ?? null) {
			'every'		=> self::next_tick($data),
			'at'		=> $this->time_of_day()->next_at($data, now()),
			'between'	=> $this->time_of_day()->next_turn($data, now()),
			default		=> null,
		};
	}

	/**
	 * Get the home's times of day, which the At and Between blocks go by
	 *
	 * @return TimeOfDay
	 */
	public function time_of_day(): TimeOfDay
	{
		return new TimeOfDay($this->home);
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
