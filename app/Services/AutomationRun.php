<?php

namespace App\Services;

use App\Events\AutomationRan;
use App\Models\{Ability, Automation, AutomationLog, AutomationTimer, Device, User};
use Illuminate\Support\{Carbon, Collection};

/**
 * One run of an automation's board: what a change of a device's state, an Every
 * block's tick, the end of a Sleep or a Loop's next round sets off. In the end the
 * states its Set State blocks set are pushed together, and the Sleeps and Loop
 * rounds it reached start waiting.
 *
 * Deciding blocks: one of their outputs is on, for the states the devices have, or
 * the time of day.
 *  - A Between's Then is on within its window of the day, like 22:00 to 06:00, and
 *    Else outside it (see TimeOfDay). The moment its window opens or closes, it
 *    turns like a device's state changing.
 *  - A Condition compares a state with a value: Then is on while it holds, Else
 *    while it doesn't. A Switch has a case for each value, the first that holds is
 *    on, or else Default. The state is the one wired into the block, or else the
 *    one the block before it compares, passed along. So "if warmer than 22, else
 *    if colder than 16" is a Condition wired from another one's Else. An AND or an
 *    OR passes along the state of the first block wired into it that has one.
 *  - Wired after a deciding block, a Condition, a Switch or a Loop counts only
 *    while that block's output is on: none of its outputs is on otherwise.
 *  - An AND's Then is on while all the outputs wired into it are, an OR's while any
 *    is, and Else otherwise. A NOT's output is on while what's wired into it is
 *    off: an output, or a device's on or off.
 *
 * The moment an output turns on, the blocks after it that do something run: a Set
 * State sets its devices' states and fires on, an Adjust raises or lowers them by
 * an amount or toggles them and fires on, a Scene sets its scene (runs its board, see
 * Automation) and fires on, a Sleep waits and fires on. A Loop repeats: while it
 * counts and its state is known and doesn't hold, its Do fires every so often, and
 * once the state holds, its Done. One without "until" repeats on and on while it
 * counts, and has no Done. It starts the moment it has to repeat, or once its board
 * is saved or a state it reads changes while it has to and isn't. So "every 5
 * seconds, lower the brightness by 10, until it's 0" is a Loop whose Do is wired
 * into an Adjust. Wired after an AND or an OR, a Loop with "until" is also done the
 * moment that turns off.
 *
 * Blocks that fire (a Start when the automation is run by hand, an Every on the clock,
 * an At at its time of day, a Sleep, a Set State, an Adjust, a Scene, a Loop) make the deciding block they fire into
 * check right then, and fire its output that's on. Such a block, and the Conditions,
 * Switches and Loops after it, act only then. So "every hour, if the soil is dry,
 * water it".
 *
 * One block acts after the other: what comes after a Set State or an Adjust sees the
 * states they set, though they're sent to the devices only once the run is over. So a
 * scene that switches the lights on at full brightness and then dims them in a Loop
 * "until the brightness is 0" starts dimming from full, not from off.
 *
 * Run by hand, besides its Start blocks firing, the outputs that are on as the
 * devices are now run the blocks after them, as if they had just turned on. A scene
 * has no Start blocks: when it's set, its Set State, Adjust, Scene, Sleep and Loop
 * blocks that nothing is wired into act, as if a Start had fired into them.
 *
 * A Sleep or a Loop started again while it waits starts over.
 *
 * A run in which blocks acted tells the automation's open board which, and along which
 * outputs it went (see AutomationRan), and goes into the automation's run history
 * (see AutomationLog).
 */
class AutomationRun
{
	//* The blocks of which one output is on, for the states the devices have
	const DECIDING = ['condition', 'switch', 'and', 'or', 'not', 'between'];

	//* The blocks that compare a state: the one wired into them, or the one passed along
	const COMPARING = ['condition', 'switch', 'loop'];

	//* The blocks that fire on their own, or once they've done something
	const FIRING = ['start', 'every', 'at', 'sleep', 'set_state', 'adjust', 'scene', 'loop'];

	//* The blocks that do something the moment an output wired into them turns on
	const DOING = ['set_state', 'adjust', 'scene', 'sleep'];

	//* The blocks that combine outputs, and pass along the state of the first block wired into them that has one
	const LOGIC = ['and', 'or'];

	//* The blocks a scene sets off when it's set, those of them nothing is wired into:
	//* a scene has no Start blocks
	const SCENE_ROOTS = ['set_state', 'adjust', 'scene', 'sleep', 'loop'];

	//* The board's blocks, keyed by id
	private Collection $blocks;

	private Collection $wires;

	//* The states of the devices the board reads, keyed by their uuids, loaded once they're needed
	private array $values = [];

	//* The states to set, keyed by the device's uuid
	private array $states = [];

	//* When the Sleeps and Loop rounds started fire on, keyed by the block's id
	private array $timers = [];

	//* The Loops that are done, keyed by id
	private array $done = [];

	//* The outputs fired, as "<block id>.<output>". Each fires once a run, so a ring of blocks ends.
	private array $fired = [];

	//* For the open board: the blocks that acted, keyed by id, and the outputs the run went along,
	//* keyed as "<block id>.<output>"
	private array $acted = [];
	private array $passed = [];

	//* What set the run off, for its log: the cause and what goes with it, see AutomationLog
	private array $cause = [];

	//* The moment the Between blocks decide for: now, unless it's a moment before a window turned
	private ?Carbon $clock = null;

	public function __construct(private Automation $automation)
	{
		$this->blocks	= collect($automation->blocks)->keyBy('id');
		$this->wires	= collect($automation->wires);
	}

	/**
	 * Run for a change of a device's state: the outputs it turns on run the blocks after them
	 *
	 * @param Device $device
	 * @param Collection<string, mixed> $before the device's states before the change
	 * @param Collection<string, mixed> $changed the fields that were saved, e.g. ['temperature' => 26.5]
	 * @return void
	 */
	public function after_change(Device $device, Collection $before, Collection $changed): void
	{
		$blocks = $this->blocks_reading($device, $changed->keys());

		if (!$blocks) {
			return;
		}

		$this->values[$device->uuid] = $before;
		$was = $this->outputs_on($blocks);

		//* The rest of the run sees the device as it is now
		$this->values[$device->uuid] = $before->merge($changed);
		$is = $this->outputs_on($blocks);

		$this->turn($blocks, $was, $is);

		//* What set it off: the device's changed states, wired into the blocks that acted
		$set_off = [];

		foreach ($this->wires as $wire) {
			$source = $this->block($wire['source'] ?? null);

			if (
				isset($this->acted[$wire['target'] ?? ''])
				&& $this->is_type($source, ['device'])
				&& ($source['data']['device'] ?? null) === $device->uuid
				&& $changed->has($wire['sourceHandle'] ?? '')
			) {
				$this->pass($source['id'], $wire['sourceHandle']);
				$set_off[$wire['sourceHandle']] = $changed[$wire['sourceHandle']];
			}
		}

		$this->cause = ['cause' => AutomationLog::CAUSE_CHANGE, 'device_id' => $device->id, 'changed' => $set_off ?: $changed->all()];

		$this->finish();
	}

	/**
	 * Run from a block whose timer went off: an Every block's tick, an At block's time, a
	 * Between's window opening or closing, a Sleep's end, a Loop's next round
	 *
	 * @param string $block_id
	 * @param Carbon $due_at when the timer was due
	 * @return void
	 */
	public function wake(string $block_id, Carbon $due_at): void
	{
		$block = $this->block($block_id);
		$this->cause = ['cause' => AutomationLog::CAUSE_TIMER, 'block_id' => $block_id];

		match ($block['type'] ?? null) {
			'loop'		=> $this->loop_round($block),
			'between'	=> $this->window_turned($block, $due_at),
			default		=> $this->fire($block_id, 'out'),
		};

		$this->finish();
	}

	/**
	 * Run by hand, or set a scene: the Start blocks fire, or the blocks of a scene that
	 * nothing is wired into act, and the outputs that are on, as the devices are now, run
	 * the blocks after them as if they had just turned on
	 *
	 * @param User|null $user who ran it; none when a Scene block set the scene
	 * @return void
	 */
	public function run_now(?User $user): void
	{
		$this->cause = $user
			? ['cause' => AutomationLog::CAUSE_RUN_NOW, 'user_id' => $user->id]
			: ['cause' => AutomationLog::CAUSE_SCENE_BLOCK];

		//* Set again while at work, it keeps the states from before it was first set
		if ($this->automation->is_scene && !$this->automation->is_at_work()) {
			$this->automation->update(['saved_states' => $this->states_it_changes() ?: null]);
		}

		foreach ($this->blocks->where('type', 'start') as $start) {
			$this->fire($start['id'], 'out');
		}

		if ($this->automation->is_scene) {
			foreach ($this->blocks->whereIn('type', self::SCENE_ROOTS) as $block) {
				if ($this->wires_into($block['id'])->isEmpty()) {
					$this->reach($block);
				}
			}
		}

		//* What the devices and the time of day decide
		$betweens	= $this->blocks->where('type', 'between');
		$wires		= $this->wires_from_devices()->merge($this->wires->whereIn('source', $betweens->keys()));
		$blocks		= [...$betweens->values()->all(), ...$this->deciding_after($wires)];
		$is			= $this->outputs_on($blocks);

		$this->turn($blocks, array_map(fn() => [], $is), $is);

		$this->finish();
	}

	/**
	 * Get the states the Set State and Adjust blocks change, as the devices have them now
	 *
	 * @return array<string, array<string, mixed>> each device's, keyed by its uuid
	 */
	private function states_it_changes(): array
	{
		$states = [];

		foreach ($this->blocks->whereIn('type', ['set_state', 'adjust']) as $block) {
			$data	= $block['data'] ?? [];
			$fields	= [...array_keys($data['state'] ?? []), ...array_keys($data['by'] ?? []), ...$data['toggle'] ?? []];

			foreach (array_filter($data['devices'] ?? [$data['device'] ?? null]) as $uuid) {
				foreach ($fields as $field) {
					$value = $this->value_of($uuid, $field);

					if ($value !== null) {
						$states[$uuid][$field] = $value;
					}
				}
			}
		}

		return $states;
	}

	/**
	 * Start the Loops that have to repeat and aren't, as the devices are now: once the board is saved
	 *
	 * Those that act only when fired into wait for that.
	 *
	 * @return void
	 */
	public function start_loops(): void
	{
		$this->cause = ['cause' => AutomationLog::CAUSE_SAVED];

		foreach ($this->blocks->where('type', 'loop') as $loop) {
			if (!$this->acts_when_fired($loop) && $this->repeats($loop) && !$this->is_repeating($loop)) {
				$this->loop_round($loop);
			}
		}

		$this->finish();
	}

	/**
	 * A Between's window opened or closed: the outputs of it and of the blocks after it
	 * that turned on run the blocks after them
	 *
	 * @param array $between
	 * @param Carbon $due_at when it turned
	 * @return void
	 */
	private function window_turned(array $between, Carbon $due_at): void
	{
		$blocks = [$between, ...$this->deciding_after($this->wires_from($between['id']))];

		$this->clock	= $due_at->copy()->subSecond();
		$was			= $this->outputs_on($blocks);
		$this->clock	= null;
		$is				= $this->outputs_on($blocks);

		$this->turn($blocks, $was, $is);
	}

	/**
	 * The outputs of the blocks that turned on run the blocks after them, and the Loops
	 * that have to repeat start, and those that no longer have to stop
	 *
	 * @param array<int, array> $blocks
	 * @param array<string, array<int, string>> $was the outputs on before, keyed by the block's id
	 * @param array<string, array<int, string>> $is the outputs on now
	 * @return void
	 */
	private function turn(array $blocks, array $was, array $is): void
	{
		foreach ($blocks as $block) {
			$id = $block['id'];

			if ($block['type'] === 'loop') {
				$this->loop_turned($block, $was[$id], $is[$id]);
				continue;
			}

			foreach (array_diff($is[$id], $was[$id]) as $output) {
				$this->run_after($id, $output);
			}
		}
	}

	/**
	 * Run the blocks after an output that turned on that do something
	 *
	 * The deciding blocks and Loops after it turn on by themselves.
	 *
	 * @param string $id
	 * @param string $output
	 * @return void
	 */
	private function run_after(string $id, string $output): void
	{
		$this->pass($id, $output);

		foreach ($this->wires_from($id, $output) as $wire) {
			$next = $this->block($wire['target'] ?? null);

			if ($this->is_type($next, self::DOING)) {
				$this->reach($next);
			}
		}
	}

	/**
	 * Fire a block's output into the blocks wired to it
	 *
	 * @param string $id
	 * @param string $output
	 * @return void
	 */
	private function fire(string $id, string $output): void
	{
		if (isset($this->fired["{$id}.{$output}"])) {
			return;
		}

		$this->fired["{$id}.{$output}"] = true;
		$this->pass($id, $output);

		foreach ($this->wires_from($id, $output) as $wire) {
			$this->reach($this->block($wire['target'] ?? null));
		}
	}

	/**
	 * Reach a block with what's fired into it: it does what it does, or checks right then
	 *
	 * @param array|null $block
	 * @return void
	 */
	private function reach(?array $block): void
	{
		if ($block) {
			$this->acted[$block['id']] = true;
		}

		switch ($block['type'] ?? null) {
			case 'set_state':
				$this->set_state($block);
				break;

			case 'adjust':
				$this->adjust($block);
				break;

			case 'scene':
				$this->scene($block);
				break;

			case 'sleep':
				$this->timers[$block['id']] = now()->addSeconds(Automation::seconds($block['data'] ?? []));
				break;

			case 'loop':
				$this->loop_round($block);
				break;

			case 'condition':
			case 'switch':
			case 'and':
			case 'or':
			case 'not':
				$output = $this->decision($block);

				if ($output !== null) {
					$this->fire($block['id'], $output);
				}
				break;
		}
	}

	/**
	 * Take the states a Set State block sets on its devices, and fire on
	 *
	 * Each device takes those it has (see Automation::set_states). A block saved before
	 * it could take more devices has one device instead.
	 *
	 * @param array $block
	 * @return void
	 */
	private function set_state(array $block): void
	{
		$uuids = $block['data']['devices'] ?? [$block['data']['device'] ?? null];

		foreach (array_filter($uuids) as $uuid) {
			if (!empty($block['data']['state'])) {
				$this->states[$uuid] = [...$this->states[$uuid] ?? [], ...$block['data']['state']];
			}
		}

		$this->fire($block['id'], 'out');
	}

	/**
	 * Raise or lower the numbers an Adjust block changes on its devices, toggle its on
	 * and offs, and fire on
	 *
	 * Each value changes from what the device has, or from what this run sets it to
	 * already. A number stays within the state's bounds: a brightness lowered by 10
	 * from 5 is 0. Each device toggles from its own: a lamp that's on goes off while
	 * one that's off goes on. A device that hasn't had the state yet is left as it is.
	 *
	 * @param array $block
	 * @return void
	 */
	private function adjust(array $block): void
	{
		foreach ($block['data']['devices'] ?? [] as $uuid) {
			foreach ($block['data']['by'] ?? [] as $field => $by) {
				$value = $this->value_of($uuid, $field);

				if (is_numeric($value) && is_numeric($by)) {
					$this->states[$uuid][$field] = Ability::within_bounds($field, $value + $by);
				}
			}

			foreach ($block['data']['toggle'] ?? [] as $field) {
				$value = $this->value_of($uuid, $field);

				if ($value !== null) {
					$this->states[$uuid][$field] = !$value;
				}
			}
		}

		$this->fire($block['id'], 'out');
	}

	/**
	 * Set a Scene block's scene, and fire on
	 *
	 * The scene is one of the home's, and sets its states right away, before those of
	 * this run. One that was removed, or not picked yet, sets nothing.
	 *
	 * @param array $block
	 * @return void
	 */
	private function scene(array $block): void
	{
		$uuid = $block['data']['scene'] ?? null;

		if ($uuid) {
			Automation::where('home_id', $this->automation->home_id)
				->where('is_scene', true)
				->where('uuid', $uuid)
				->first()
				?->run_now(null);
		}

		$this->fire($block['id'], 'out');
	}

	/**
	 * A Loop's round: Done once its state holds, else Do, and another round in a while
	 *
	 * @param array $loop
	 * @return void
	 */
	private function loop_round(array $loop): void
	{
		if (self::has_until($loop) && $this->holds($loop)) {
			$this->done[$loop['id']] = true;
			$this->fire($loop['id'], 'done');

			return;
		}

		$this->fire($loop['id'], 'do');
		$this->timers[$loop['id']] = now()->addSeconds(Automation::seconds($loop['data'] ?? []));
	}

	/**
	 * After a change, start a Loop that has to repeat and isn't, and stop one the moment it no longer has to
	 *
	 * Stopped because its state holds, or because an AND or an OR it's wired after turned off, it fires Done.
	 *
	 * @param array $loop
	 * @param array<int, string> $was ["repeat"] when it had to repeat before the change
	 * @param array<int, string> $is
	 * @return void
	 */
	private function loop_turned(array $loop, array $was, array $is): void
	{
		if ($is && !$this->is_repeating($loop)) {
			$this->loop_round($loop);
		}

		//* Only a Loop that's repeating has a round to come
		if (
			$was && !$is
			&& $this->automation->timers()->where('block_id', $loop['id'])->delete()
			&& self::has_until($loop)
			&& ($this->holds($loop) || $this->logic_turned_off($loop))
		) {
			$this->fire($loop['id'], 'done');
		}
	}

	/**
	 * Check whether a Loop no longer counts because the ANDs and ORs it's wired after are off
	 *
	 * @param array $loop
	 * @return bool
	 */
	private function logic_turned_off(array $loop): bool
	{
		$after_logic = $this->wires_into($loop['id'])->contains(fn(array $wire) => $this->is_type($this->block($wire['source'] ?? null), self::LOGIC));

		return $after_logic && !$this->counts($loop, [$loop['id']]);
	}

	/**
	 * Check whether a Loop has to repeat: it counts, and its state is known and doesn't hold,
	 * or it has no "until"
	 *
	 * @param array $loop
	 * @return bool
	 */
	private function repeats(array $loop): bool
	{
		return $this->counts($loop, [$loop['id']])
			&& (!self::has_until($loop) || ($this->state_of($loop) !== null && !$this->holds($loop)));
	}

	/**
	 * Check whether a Loop repeats until its state holds, rather than on and on
	 *
	 * Saved before it could do without, it has "until".
	 *
	 * @param array $loop
	 * @return bool
	 */
	private static function has_until(array $loop): bool
	{
		return ($loop['data']['until'] ?? true) !== false;
	}

	/**
	 * Check whether a Loop is repeating: it has a round to come
	 *
	 * @param array $loop
	 * @return bool
	 */
	private function is_repeating(array $loop): bool
	{
		return isset($this->timers[$loop['id']]) || $this->automation->timers()->where('block_id', $loop['id'])->exists();
	}

	/**
	 * Start the Sleeps and Loop rounds the run reached, and set the states it took
	 *
	 * @return void
	 */
	private function finish(): void
	{
		$done = array_keys(array_diff_key($this->done, $this->timers));

		if ($done) {
			$this->automation->timers()->whereIn('block_id', $done)->delete();
		}

		//* A Sleep or a Loop started again while it waits starts over
		if ($this->timers) {
			AutomationTimer::upsert(
				collect($this->timers)->map(fn($due_at, $block_id) => [
					'automation_id'	=> $this->automation->id,
					'block_id'		=> $block_id,
					'due_at'		=> $due_at,
				])->values()->all(),
				['automation_id', 'block_id'],
				['due_at'],
			);
		}

		//* Before the states, so the runs they set off come after it
		if ($this->acted) {
			$this->log();
		}

		if ($this->states) {
			$this->automation->set_states($this->states);
		}

		//* After the states, as the runs they set off may change the timers too
		if ($this->acted) {
			broadcast(new AutomationRan($this->automation->load('timers'), array_keys($this->acted), array_keys($this->passed)));
		}
	}

	/**
	 * Keep what the run did in the automation's log
	 *
	 * A timer that goes off over and over, like a Loop's rounds, adds its rounds to
	 * the entry before, until something else runs the automation: the entry gets the
	 * blocks every round acted with, and the states as the last rounds left them.
	 *
	 * @return void
	 */
	private function log(): void
	{
		$acted	= array_keys($this->acted);
		$last	= $this->automation->logs()->latest('id')->first();

		$another_round = $this->cause['cause'] === AutomationLog::CAUSE_TIMER
			&& $last?->cause === AutomationLog::CAUSE_TIMER
			&& $last->block_id === $this->cause['block_id'];

		if ($another_round) {
			$last->update([
				'rounds'	=> $last->rounds + 1,
				'acted'		=> array_values(array_unique([...$last->acted, ...$acted])),
				'states'	=> array_replace_recursive($last->states ?? [], $this->states) ?: null,
			]);

			return;
		}

		$this->automation->logs()->create([
			...$this->cause,
			'acted'		=> $acted,
			'states'	=> $this->states ?: null,
		]);
	}

	/**
	 * Note that a block acted and passed what it did along one of its outputs, for the open board
	 *
	 * @param string $id
	 * @param string $output
	 * @return void
	 */
	private function pass(string $id, string $output): void
	{
		$this->acted[$id] = true;
		$this->passed["{$id}.{$output}"] = true;
	}

	/**
	 * Get the outputs that are on, of each of the blocks: of a Loop, "repeat" while it has to
	 *
	 * @param array<int, array> $blocks
	 * @return array<string, array<int, string>> keyed by the block's id
	 */
	private function outputs_on(array $blocks): array
	{
		$on = [];

		foreach ($blocks as $block) {
			$output = $block['type'] === 'loop'
				? ($this->repeats($block) ? 'repeat' : null)
				: $this->output_on($block);

			$on[$block['id']] = $output === null ? [] : [$output];
		}

		return $on;
	}

	/**
	 * Get the output of a deciding block that's on
	 *
	 * @param array $block
	 * @param array<int, string> $path the blocks it's asked for: a ring of blocks deciding for each other has none on
	 * @return string|null none while the block before it doesn't let it count
	 */
	private function output_on(array $block, array $path = []): ?string
	{
		if (in_array($block['id'], $path, true)) {
			return null;
		}

		$path[] = $block['id'];

		if ($this->is_type($block, self::COMPARING) && !$this->counts($block, $path)) {
			return null;
		}

		return $this->decision($block, $path);
	}

	/**
	 * Get the output a deciding block picks, whether it counts or not
	 *
	 * @param array $block
	 * @param array<int, string> $path
	 * @return string|null
	 */
	private function decision(array $block, array $path = []): ?string
	{
		return match ($block['type']) {
			'condition'	=> $this->holds($block) ? 'out' : 'else',
			'switch'	=> $this->matching_case($block),
			'and'		=> $this->inputs_on($block, $path)->every(fn(bool $on) => $on) ? 'out' : 'else',
			'or'		=> $this->inputs_on($block, $path)->contains(fn(bool $on) => $on) ? 'out' : 'else',
			'not'		=> $this->inputs_on($block, $path)->contains(fn(bool $on) => $on) ? null : 'out',
			'between'	=> $this->automation->time_of_day()->is_between($block['data'] ?? [], $this->clock ?? now()) ? 'out' : 'else',
			default		=> null,
		};
	}

	/**
	 * Check whether a Condition, a Switch or a Loop counts: wired after deciding
	 * blocks, only while an output of theirs that it's wired to is on
	 *
	 * @param array $block
	 * @param array<int, string> $path
	 * @return bool
	 */
	private function counts(array $block, array $path): bool
	{
		$after = $this->wires_into($block['id'])->filter(fn(array $wire) => $this->is_type($this->block($wire['source'] ?? null), self::DECIDING));

		return $after->isEmpty() || $after->contains(
			fn(array $wire) => $this->output_on($this->block($wire['source']), $path) === ($wire['sourceHandle'] ?? null)
		);
	}

	/**
	 * Get whether each output or device's on or off wired into an AND, an OR or a NOT is on
	 *
	 * @param array $block
	 * @param array<int, string> $path
	 * @return Collection<int, bool>
	 */
	private function inputs_on(array $block, array $path): Collection
	{
		return $this->wires_into($block['id'])
			->map(function (array $wire) use ($path) {
				$source = $this->block($wire['source'] ?? null);
				$output = $wire['sourceHandle'] ?? '';

				return match (true) {
					$this->is_type($source, self::DECIDING)		=> $this->output_on($source, $path) === $output,
					$this->is_type($source, ['device'])			=> (bool) $this->value_of($source['data']['device'] ?? '', $output),
					//* What fires into it makes it check, it isn't on or off
					default										=> null,
				};
			})
			->filter(fn(?bool $on) => $on !== null)
			->values();
	}

	/**
	 * Get the id of a Switch's first case that holds, or "default"
	 *
	 * @param array $switch
	 * @return string
	 */
	private function matching_case(array $switch): string
	{
		$value = $this->state_of($switch);

		foreach ($switch['data']['cases'] ?? [] as $case) {
			if (self::compares($case, $value)) {
				return $case['id'];
			}
		}

		return 'default';
	}

	/**
	 * Check whether the state a Condition or a Loop compares holds
	 *
	 * @param array $block
	 * @return bool
	 */
	private function holds(array $block): bool
	{
		return self::compares($block['data'] ?? [], $this->state_of($block));
	}

	/**
	 * Get the value of the state a Condition, a Switch or a Loop compares
	 *
	 * @param array $block
	 * @return mixed null when there's none, or the device hasn't had it yet
	 */
	private function state_of(array $block): mixed
	{
		$state = $this->state_compared($block);

		return $state ? $this->value_of(...$state) : null;
	}

	/**
	 * Get the device state a Condition, a Switch or a Loop compares: the one wired
	 * into it, or else the one the block before it compares, passed along. An AND or
	 * an OR passes along the state of the first block wired into it that has one.
	 *
	 * @param array $block
	 * @param array<int, string> $path
	 * @return array{0: string, 1: string}|null the device's uuid and the state's field
	 */
	private function state_compared(array $block, array $path = []): ?array
	{
		if (in_array($block['id'], $path, true)) {
			return null;
		}

		$path[] = $block['id'];
		$inputs = $this->wires_into($block['id']);

		foreach ($inputs as $wire) {
			$source = $this->block($wire['source'] ?? null);

			if ($this->is_type($source, ['device'])) {
				return [$source['data']['device'] ?? '', $wire['sourceHandle'] ?? ''];
			}
		}

		foreach ($inputs as $wire) {
			$source = $this->block($wire['source'] ?? null);
			$state	= $this->is_type($source, [...self::COMPARING, ...self::LOGIC]) ? $this->state_compared($source, $path) : null;

			if ($state) {
				return $state;
			}
		}

		return null;
	}

	/**
	 * Get the deciding blocks and Loops that a change of the device's fields can turn:
	 * those wired to them, those wired after those, and so on
	 *
	 * Those that act only when fired into are left out.
	 *
	 * @param Device $device
	 * @param Collection<int, string> $fields
	 * @return array<int, array> the blocks
	 */
	private function blocks_reading(Device $device, Collection $fields): array
	{
		return $this->deciding_after($this->wires_from_devices()->filter(
			fn(array $wire) => ($this->block($wire['source'])['data']['device'] ?? null) === $device->uuid
				&& $fields->contains($wire['sourceHandle'] ?? null)
		));
	}

	/**
	 * Get the wires out of the Device blocks
	 *
	 * @return Collection<int, array>
	 */
	private function wires_from_devices(): Collection
	{
		return $this->wires->filter(fn(array $wire) => $this->is_type($this->block($wire['source'] ?? null), ['device']));
	}

	/**
	 * Get the deciding blocks and Loops the wires lead into: those wired to them, those
	 * wired after those, and so on
	 *
	 * Those that act only when fired into are left out.
	 *
	 * @param Collection<int, array> $wires
	 * @return array<int, array> the blocks
	 */
	private function deciding_after(Collection $wires): array
	{
		$next		= $wires->pluck('target')->all();
		$reached	= [];

		while ($next) {
			$id		= array_shift($next);
			$block	= $this->block($id);

			if (isset($reached[$id]) || !$this->is_type($block, [...self::DECIDING, 'loop'])) {
				continue;
			}

			$reached[$id] = $block;

			foreach ($this->wires_from($id) as $wire) {
				$next[] = $wire['target'] ?? null;
			}
		}

		return array_values(array_filter($reached, fn(array $block) => !$this->acts_when_fired($block)));
	}

	/**
	 * Check whether a block acts only when fired into: a block that fires is wired into
	 * it, or it's a Condition, a Switch or a Loop wired after such a block
	 *
	 * @param array $block
	 * @param array<int, string> $path
	 * @return bool
	 */
	private function acts_when_fired(array $block, array $path = []): bool
	{
		if (in_array($block['id'], $path, true)) {
			return false;
		}

		$path[] = $block['id'];

		return $this->wires_into($block['id'])->contains(function (array $wire) use ($block, $path) {
			$source = $this->block($wire['source'] ?? null);

			return $this->is_type($source, self::FIRING)
				|| ($this->is_type($block, self::COMPARING) && $this->is_type($source, self::DECIDING) && $this->acts_when_fired($source, $path));
		});
	}

	/**
	 * Get a block of the board
	 *
	 * @param string|null $id
	 * @return array|null
	 */
	private function block(?string $id): ?array
	{
		return $this->blocks->get($id ?? '');
	}

	/**
	 * Check whether a block is of one of the types
	 *
	 * @param array|null $block
	 * @param array<int, string> $types
	 * @return bool
	 */
	private function is_type(?array $block, array $types): bool
	{
		return in_array($block['type'] ?? null, $types, true);
	}

	/**
	 * Get the wires out of a block, or out of one of its outputs
	 *
	 * @param string $id
	 * @param string|null $output
	 * @return Collection<int, array>
	 */
	private function wires_from(string $id, ?string $output = null): Collection
	{
		return $this->wires->filter(
			fn(array $wire) => ($wire['source'] ?? null) === $id && ($output === null || ($wire['sourceHandle'] ?? null) === $output)
		);
	}

	/**
	 * Get the wires into a block
	 *
	 * @param string $id
	 * @return Collection<int, array>
	 */
	private function wires_into(string $id): Collection
	{
		return $this->wires->filter(fn(array $wire) => ($wire['target'] ?? null) === $id);
	}

	/**
	 * Get the value of a device's state, as the blocks that acted before in this run left it
	 *
	 * The first time a device is read, the states of all the devices the board reads
	 * are loaded together.
	 *
	 * @param string $uuid the device's
	 * @param string $field
	 * @return mixed null when the device hasn't had the state yet
	 */
	private function value_of(string $uuid, string $field): mixed
	{
		//* As the blocks before it in this run left it: what comes after a Set State sees what it set
		if (array_key_exists($field, $this->states[$uuid] ?? [])) {
			return $this->states[$uuid][$field];
		}

		if (!array_key_exists($uuid, $this->values)) {
			$uuids = $this->blocks->where('type', 'device')->pluck('data.device')->push($uuid)
				->filter()
				->unique()
				->diff(array_keys($this->values));

			Device::inHome($this->automation->home_id)
				->whereIn('uuid', $uuids)
				->with('states')
				->get()
				->each(fn(Device $device) => $this->values[$device->uuid] = $device->get_states());

			//* A device that has left the home has no states
			foreach ($uuids as $missing) {
				$this->values[$missing] ??= collect();
			}
		}

		return ($this->values[$uuid] ?? collect())->get($field);
	}

	/**
	 * Check whether a comparison holds for the value
	 *
	 * @param array{operator?: string, value?: mixed} $comparison a Condition's, a Loop's or a Switch case's
	 * @param mixed $value null when the device hasn't had the state yet
	 * @return bool
	 */
	private static function compares(array $comparison, mixed $value): bool
	{
		$expected = $comparison['value'] ?? null;

		if ($value === null || $expected === null) {
			return false;
		}

		return match ($comparison['operator'] ?? null) {
			'='		=> $value == $expected,
			'!='	=> $value != $expected,
			'>'		=> $value > $expected,
			'<'		=> $value < $expected,
			'>='	=> $value >= $expected,
			'<='	=> $value <= $expected,
			default	=> false,
		};
	}
}
