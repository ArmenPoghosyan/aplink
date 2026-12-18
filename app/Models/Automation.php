<?php

namespace App\Models;

use App\Events\AutomationRan;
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
 * A scene is a board that only runs when it's set: from the dashboard, through Google
 * Home, or by a Scene block, as Run now runs an automation, but with the blocks that
 * nothing is wired into acting in place of Start blocks. A change of a device's state
 * and the clock don't set it off, so it has no Start, Every or At blocks, and its
 * Between blocks decide only when it's set. On the dashboard it's shown among the devices,
 * in a room or in none, at its position. Set while it's not at work, it saves the states
 * its Set State and Adjust blocks change, as they are then; stopped while its Sleeps or
 * Loops are still at work, it puts them back.
 *
 * Blocks: [{id, type: "device", position: {x, y}, data: {device: <uuid>}},
 *          {id, type: "start", position, data: {}},
 *          {id, type: "condition", position, data: {operator: ">", value: 25}},
 *          {id, type: "switch", position, data: {cases: [{id, operator: "<", value: 16}, ...]}},
 *          {id, type: "and", "or" or "not", position, data: {}},
 *          {id, type: "set_state", position, data: {devices: [<uuid>, ...], state: {on: true}}},
 *          {id, type: "adjust", position, data: {devices: [<uuid>, ...], by: {brightness: -10}, toggle: ["on_off"]}},
 *          {id, type: "scene", position, data: {scene: <a scene's uuid>}},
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

	//* The scenes being set right now, one inside the other, by id
	private static array $setting = [];

	protected $fillable = [
		'home_id',
		'is_scene',
		'room_id',
		'tile_group_id',
		'position',
		'name',
		'is_enabled',
		'blocks',
		'wires',
		'viewport',
		'snap',
		'saved_states',
	];

	protected $casts = [
		'is_scene'		=> 'boolean',
		'is_enabled'	=> 'boolean',
		'blocks'		=> 'array',
		'wires'			=> 'array',
		'viewport'		=> 'array',
		'snap'			=> 'boolean',
		'saved_states'	=> 'array',
		'place'			=> 'array',
	];

	//* A new automation is on, with an empty board whose blocks snap to the grid
	protected $attributes = [
		'is_scene'		=> false,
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

	/** @return BelongsTo */
	public function room()
	{
		return $this->belongsTo(Room::class);
	}

	/**
	 * Get the dashboard group a scene is shown in, if any
	 *
	 * @return BelongsTo
	 */
	public function tile_group()
	{
		return $this->belongsTo(TileGroup::class);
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
	 * A scene never runs for a change: only being set sets it off.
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
	 * Run the automation by hand, or set the scene, as the devices are now: its Start blocks fire too
	 *
	 * A scene that's being set already, as one that sets another that sets it back, isn't set again.
	 *
	 * @param User|null $user who ran it; none when a Scene block set the scene
	 * @return void
	 */
	public function run_now(?User $user): void
	{
		if (in_array($this->id, self::$setting)) {
			return;
		}

		self::$setting[] = $this->id;

		try {
			(new AutomationRun($this))->run_now($user);
		} finally {
			array_pop(self::$setting);
		}
	}

	/**
	 * Check whether a Sleep or a Loop of its board is still at work: waiting, or repeating
	 *
	 * @return bool
	 */
	public function is_at_work(): bool
	{
		return $this->timers()->exists();
	}

	/**
	 * Stop a scene that's still at work: its Sleeps and Loops stop, and the states it
	 * changed go back to what they were before it was set
	 *
	 * Goes into its run history, with the states put back.
	 *
	 * @param User $user who stopped it
	 * @return void
	 */
	public function stop(User $user): void
	{
		$saved = $this->saved_states ?? [];

		$this->timers()->delete();
		$this->update(['saved_states' => null]);

		$this->logs()->create([
			'cause'		=> AutomationLog::CAUSE_STOPPED,
			'user_id'	=> $user->id,
			'acted'		=> [],
			'states'	=> $saved ?: null,
		]);

		if ($saved) {
			$this->set_states($saved, ChangedBy::app($user));
		}

		broadcast(new AutomationRan($this->load('timers'), [], []));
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
		//* A scene's Loops start only when it's set
		if ($this->is_enabled && !$this->is_scene && collect($this->blocks)->contains('type', 'loop')) {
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
	 * @param ChangedBy|null $by who set them, for the devices' history; the automation when not given
	 * @return void
	 */
	public function set_states(array $states, ?ChangedBy $by = null): void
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

			Device::push_states(
				$devices->filter(fn(Device $device) => $states->has($device->uuid)),
				$states->all(),
				$by ?? ChangedBy::automation($this),
			);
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
	 * removed. Switched off, it has none. A scene has only those of its Sleeps and Loops.
	 *
	 * @return void
	 */
	public function set_timers(): void
	{
		$blocks	= collect($this->is_enabled ? $this->blocks : []);
		//* A scene doesn't go by the clock
		$due	= $blocks->whereIn('type', $this->is_scene ? [] : self::CLOCK_BLOCKS)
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
	 * Get the home's enabled automations, not its scenes, cached until one of them changes
	 *
	 * @param int $home_id
	 * @return Collection<int, Automation>
	 */
	private static function enabled_in_home(int $home_id): Collection
	{
		return Cache::rememberForever(self::cache_key($home_id), fn() => self::where('home_id', $home_id)
			->where('is_scene', false)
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
