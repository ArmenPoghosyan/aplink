<?php

namespace App\Services;

use App\Models\{Automation, AutomationTimer, Device};
use Illuminate\Support\Collection;

/**
 * One run of an automation's board: what a change of a device's state, an Every
 * block's tick or the end of a Sleep sets off. It passes along the wires from block
 * to block. In the end the states its Set State blocks set are pushed together, and
 * the Sleeps it reached start waiting.
 *
 * Condition, AND and OR blocks are true or false. A Condition is true while the
 * state wired into it compares so with its value, an AND while all that's wired into
 * it is true, an OR while any of it is. Wired from a block's Then output, the block
 * counts as it is; from its Else output, as the opposite.
 *
 * The moment such a block turns true its Then output fires, and the moment it turns
 * false its Else output. One that another block fires into fires only when that one
 * does instead: Then if it's true at that moment, Else if not. Into a Condition,
 * anything but the device state it compares fires: so "else if", from one
 * Condition's Else into another. Into an AND or an OR, what isn't true or false
 * fires: an Every, a Set State or a Sleep. So "every hour, if the soil is dry, water it".
 *
 * An Every block fires every so many seconds, minutes or hours. A Set State block
 * sets its device's states and fires on. A Sleep block fires on after a while; fired
 * again while it waits, it starts over. So "switch the light off 5 minutes after the
 * last motion".
 */
class AutomationRun
{
	//* The blocks that are true or false
	const TRUTH_BLOCKS = ['condition', 'and', 'or'];

	//* The board's blocks, keyed by id
	private Collection $blocks;

	private Collection $wires;

	//* The states of the devices the board reads, keyed by their uuids, loaded once they're needed
	private array $values = [];

	//* The states to set, keyed by the device's uuid
	private array $states = [];

	//* The Sleep blocks to start, keyed by id
	private array $sleeps = [];

	//* The outputs fired, as "<block id>.<output>". Each fires once a run, so a loop on the board ends.
	private array $fired = [];

	public function __construct(private Automation $automation)
	{
		$this->blocks	= collect($automation->blocks)->keyBy('id');
		$this->wires	= collect($automation->wires);
	}

	/**
	 * Run for a change of the device's state: the blocks it turns true fire Then, those it turns false Else
	 *
	 * @param Device $device
	 * @param Collection<string, mixed> $before the device's states before the change
	 * @param Collection<string, mixed> $changed the fields that were saved, e.g. ['temperature' => 26.5]
	 * @return void
	 */
	public function after_change(Device $device, Collection $before, Collection $changed): void
	{
		$after	= $before->merge($changed);
		$turned	= [];

		foreach ($this->truth_blocks_reading($device, $changed->keys()) as $block) {
			[$was, $is] = $this->before_and_after($block, $device->uuid, $before, $after);

			if ($was !== $is && !$this->is_fired_into($block)) {
				$turned[$block['id']] = $is;
			}
		}

		//* The rest of the run sees the device as it is now
		$this->values[$device->uuid] = $after;

		foreach ($turned as $id => $is) {
			$this->fire($id, $is ? 'out' : 'else');
		}

		$this->finish();
	}

	/**
	 * Run from a block that fires on its own: an Every block's tick, or a Sleep's end
	 *
	 * @param string $block_id
	 * @return void
	 */
	public function from(string $block_id): void
	{
		$this->fire($block_id, 'out');
		$this->finish();
	}

	/**
	 * Fire a block's output into the blocks wired to it
	 *
	 * @param string $id
	 * @param string $output "out" (Then) or "else"
	 * @return void
	 */
	private function fire(string $id, string $output): void
	{
		if (isset($this->fired["{$id}.{$output}"])) {
			return;
		}

		$this->fired["{$id}.{$output}"] = true;

		foreach ($this->wires_from($id, $output) as $wire) {
			$next = $this->blocks->get($wire['target'] ?? null);

			switch ($next['type'] ?? null) {
				case 'set_state':
					$this->set_state($next);
					break;

				case 'sleep':
					$this->sleeps[$next['id']] = $next;
					break;

				case 'condition':
				case 'and':
				case 'or':
					if ($this->fires_into($wire, $next)) {
						$this->fire($next['id'], $this->is_true($next) ? 'out' : 'else');
					}
					break;
			}
		}
	}

	/**
	 * Take the states a Set State block sets, and fire on
	 *
	 * @param array $block
	 * @return void
	 */
	private function set_state(array $block): void
	{
		$uuid = $block['data']['device'] ?? null;

		if ($uuid && !empty($block['data']['state'])) {
			$this->states[$uuid] = [...$this->states[$uuid] ?? [], ...$block['data']['state']];
		}

		$this->fire($block['id'], 'out');
	}

	/**
	 * Start the Sleeps the run reached, and set the states it took
	 *
	 * @return void
	 */
	private function finish(): void
	{
		//* A Sleep fired again while it waits starts over
		if ($this->sleeps) {
			AutomationTimer::upsert(
				array_map(fn(array $sleep) => [
					'automation_id'	=> $this->automation->id,
					'block_id'		=> $sleep['id'],
					'due_at'		=> now()->addSeconds(Automation::seconds($sleep['data'] ?? [])),
				], array_values($this->sleeps)),
				['automation_id', 'block_id'],
				['due_at'],
			);
		}

		if ($this->states) {
			$this->automation->set_states($this->states);
		}
	}

	/**
	 * Check whether a Condition, an AND or an OR block is true
	 *
	 * @param array $block
	 * @param array<int, string> $path the blocks this one is checked for: a loop of ANDs and ORs isn't true
	 * @return bool
	 */
	private function is_true(array $block, array $path = []): bool
	{
		if (in_array($block['id'], $path, true)) {
			return false;
		}

		$path[] = $block['id'];

		if ($block['type'] === 'condition') {
			$wire	= $this->wires_into($block['id'])->first(fn(array $wire) => !$this->fires_into($wire, $block));
			$device	= $this->blocks->get($wire['source'] ?? null);

			if (!$device) {
				return false;
			}

			return self::compares($block['data'] ?? [], $this->value_of($device['data']['device'] ?? '', $wire['sourceHandle'] ?? ''));
		}

		$inputs = $this->wires_into($block['id'])
			->reject(fn(array $wire) => $this->fires_into($wire, $block))
			->map(function (array $wire) use ($path) {
				$is_true = $this->is_true($this->blocks->get($wire['source']), $path);

				return ($wire['sourceHandle'] ?? null) === 'else' ? !$is_true : $is_true;
			});

		return $block['type'] === 'and'
			? $inputs->every(fn(bool $is_true) => $is_true)
			: $inputs->contains(fn(bool $is_true) => $is_true);
	}

	/**
	 * Check whether a block was true with the device's states before the change, and is with them after
	 *
	 * @param array $block
	 * @param string $uuid the device's
	 * @param Collection<string, mixed> $before
	 * @param Collection<string, mixed> $after
	 * @return array{0: bool, 1: bool}
	 */
	private function before_and_after(array $block, string $uuid, Collection $before, Collection $after): array
	{
		$this->values[$uuid] = $before;
		$was = $this->is_true($block);

		$this->values[$uuid] = $after;
		$is = $this->is_true($block);

		return [$was, $is];
	}

	/**
	 * Get the Condition blocks wired to the device's fields, then the AND and OR blocks
	 * they're wired into, and so on: the blocks a change of those fields can turn
	 *
	 * @param Device $device
	 * @param Collection<int, string> $fields
	 * @return array<int, array> the blocks
	 */
	private function truth_blocks_reading(Device $device, Collection $fields): array
	{
		$next = $this->wires
			->filter(function (array $wire) use ($device, $fields) {
				$source = $this->blocks->get($wire['source'] ?? null);

				return ($source['type'] ?? null) === 'device'
					&& ($source['data']['device'] ?? null) === $device->uuid
					&& $fields->contains($wire['sourceHandle'] ?? null);
			})
			->pluck('target')
			->all();

		$reached = [];

		while ($next) {
			$id		= array_shift($next);
			$block	= $this->blocks->get($id);

			if (isset($reached[$id]) || !in_array($block['type'] ?? null, self::TRUTH_BLOCKS, true)) {
				continue;
			}

			$reached[$id] = $block;

			foreach ($this->wires_from($id) as $wire) {
				$next[] = $wire['target'] ?? null;
			}
		}

		return array_values($reached);
	}

	/**
	 * Check whether another block fires into a block, so it fires only when that one does
	 *
	 * @param array $block
	 * @return bool
	 */
	private function is_fired_into(array $block): bool
	{
		return $this->wires_into($block['id'])->contains(fn(array $wire) => $this->fires_into($wire, $block));
	}

	/**
	 * Check whether a wire fires into the block it goes to, rather than telling it what to check
	 *
	 * A Condition checks the device state wired into it, an AND or an OR the blocks wired
	 * into it that are true or false. Anything else wired in fires into it.
	 *
	 * @param array $wire
	 * @param array $block the Condition, AND or OR block the wire goes to
	 * @return bool
	 */
	private function fires_into(array $wire, array $block): bool
	{
		$source = $this->blocks->get($wire['source'] ?? null)['type'] ?? null;

		return $block['type'] === 'condition'
			? $source !== 'device'
			: !in_array($source, self::TRUTH_BLOCKS, true);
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
	 * Get the value of a device's state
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
	 * Check whether a Condition block holds for the value
	 *
	 * @param array{operator?: string, value?: mixed} $condition
	 * @param mixed $value null when the device hasn't had the state yet
	 * @return bool
	 */
	private static function compares(array $condition, mixed $value): bool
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
}
