<?php

namespace App\Models;

use App\Events\DeviceStateChanged;
use App\Helpers\{ChangedBy, Consts, Modes};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, BelongsToMany, HasMany};
use Illuminate\Support\Collection;

class Device extends Model
{
	protected $fillable = [
		'uuid',
		'board_id',
		'room_id',
		'position',
		'tone',
		'internal_id',
		'name',
		'is_passive',
		'is_reportable',
		'type',
		'modes',
	];

	protected $casts = [
		'is_passive'	=> 'boolean',
		'is_reportable'	=> 'boolean',
		'modes'			=> 'array',
	];

	protected $hidden = [
		'board_id',
		'internal_id',
		'is_passive',
		'is_reportable'
	];

	protected static function booted(): void
	{
		static::saved(fn(Device $device) => User::forget_cached_devices($device->board?->user_id));
		static::deleted(fn(Device $device) => User::forget_cached_devices($device->board?->user_id));
	}

	/** @return BelongsTo */
	public function board()
	{
		return $this->belongsTo(Board::class);
	}

	/** @return BelongsTo */
	public function room()
	{
		return $this->belongsTo(Room::class);
	}

	/** @return BelongsToMany */
	public function abilities()
	{
		return $this->belongsToMany(Ability::class, table: 'device_abilities');
	}

	/** @return HasMany */
	public function states()
	{
		return $this->hasMany(DeviceState::class);
	}

	/** @return HasMany */
	public function state_changes()
	{
		return $this->hasMany(DeviceStateChange::class);
	}

	/**
	 * Get only the devices of the given home
	 *
	 * @param mixed $query
	 * @param Home|int $home
	 * @return mixed
	 */
	public function scopeInHome(mixed $query, Home|int $home)
	{
		$home_id = $home instanceof Home ? $home->id : $home;

		return $query->whereHas('board', fn($query) => $query->where('home_id', $home_id));
	}

	/**
	 * Get State array
	 *
	 * @param bool $convert
	 * @return \Illuminate\Support\Collection
	 */
	public function get_states($convert = true)
	{
		$states = $this->states->pluck('value', 'field');

		if ($convert) {
			$states = $states->mapWithKeys(function ($value, $field) {
				return [$field => Ability::convert_type($field, $value)];
			});
		}

		return $states;
	}

	/**
	 * Save state fields in a single query
	 *
	 * If the states are already loaded they are updated in place,
	 * so reading them afterwards doesn't need another query. The changes
	 * go into the device's history. The open web pages, except the one that
	 * asked for it, are told. Then the home's automations that read the device run.
	 *
	 * @param array<string, mixed> $state e.g. ['brightness' => 20]
	 * @param ChangedBy|null $by who made the change; none when the device itself reported it
	 * @return \Illuminate\Support\Collection the saved state, converted to its types
	 */
	public function save_states(array $state, ?ChangedBy $by = null)
	{
		$state = collect($state)->mapWithKeys(fn($value, $field) => [$field => Ability::convert_type($field, $value)]);

		if ($state->isEmpty()) {
			return $state;
		}

		//* The history and the automations that read the device compare its states before and after
		$automations	= Automation::watching($this);
		$before			= $this->get_states();

		DeviceState::upsert(
			$state->map(fn($value, $field) => ['device_id' => $this->id, 'field' => $field, 'value' => $value])->values()->all(),
			['device_id', 'field'],
			['value'],
		);

		$this->record_changes($state, $before, $by ?? ChangedBy::device());

		if ($this->relationLoaded('states')) {
			$states = $this->states->keyBy('field');

			foreach ($state as $field => $value) {
				$model = $states->get($field) ?? new DeviceState(['device_id' => $this->id, 'field' => $field]);
				$states->put($field, $model->forceFill(['value' => $value]));
			}

			$this->setRelation('states', $states->values());
		}

		$event = new DeviceStateChanged($this, $state->all());

		//* The page that made a change shows it already, but not what an automation changed
		if (Automation::is_running()) {
			broadcast($event);
		} else {
			broadcast($event)->toOthers();
		}

		foreach ($automations as $automation) {
			$automation->run($this, $before, $state);
		}

		return $state;
	}

	/**
	 * Keep the changes in the device's history, in a single query
	 *
	 * A setting is kept when its value changed. A reading is kept as a sample, at most
	 * one a minute, so its chart has a point for each minute the device reported.
	 *
	 * @param Collection<string, mixed> $state the saved fields
	 * @param Collection<string, mixed> $before the device's states before they were saved
	 * @param ChangedBy $by
	 * @return void
	 */
	private function record_changes(Collection $state, Collection $before, ChangedBy $by): void
	{
		[$readings, $settings] = $state->partition(fn($value, $field) => Ability::is_reading($field));

		$sampled = $readings->isEmpty() ? [] : DeviceStateChange::where('device_id', $this->id)
			->whereIn('field', $readings->keys())
			->where('created_at', '>', now()->subMinute())
			->pluck('field')
			->all();

		$changes = $settings
			->reject(fn($value, $field) => $before->has($field) && $before->get($field) === $value)
			->merge($readings->except($sampled));

		if ($changes->isEmpty()) {
			return;
		}

		$now = now();

		DeviceStateChange::insert($changes->map(fn($value, $field) => [
			'device_id'		=> $this->id,
			'field'			=> $field,
			'value'			=> $value,
			'via'			=> $by->via,
			'user_id'		=> $by->user_id,
			'automation_id'	=> $by->automation_id,
			'created_at'	=> $now,
		])->values()->all());
	}

	/**
	 * Save state fields and push them to the board over MQTT
	 *
	 * Passive devices are never commanded, so they are left as they are.
	 *
	 * @param array<string, mixed> $state e.g. ['brightness' => 20]
	 * @param ChangedBy $by
	 * @return void
	 */
	public function push_state(array $state, ChangedBy $by): void
	{
		$this->board->push_states([$this->internal_id => $this->save_command($state, $by)->all()]);
	}

	/**
	 * Save the state changes of several devices and push them to their boards
	 *
	 * Each board gets one message for all of its devices, so they switch together.
	 *
	 * @param Collection<int, Device> $devices with abilities, states and board.channel loaded
	 * @param array<string, array<string, mixed>> $states each device's changes, keyed by its uuid
	 * @param ChangedBy $by
	 * @return void
	 * @throws \Throwable when the broker can't be reached
	 */
	public static function push_states(Collection $devices, array $states, ChangedBy $by): void
	{
		$devices->groupBy('board_id')->each(fn($board_devices) => $board_devices->first()->board->push_states(
			$board_devices->mapWithKeys(fn(Device $device) => [
				$device->internal_id => $device->save_command($states[$device->uuid], $by)->all(),
			])->all()
		));
	}

	/**
	 * Set states on some of the home's devices and push them to their boards
	 *
	 * Devices that aren't in the home or are passive are left out, and so are boards
	 * that haven't announced themselves with /iam, and fields a device doesn't have.
	 *
	 * @param int $home_id
	 * @param array<string, array<string, mixed>> $states each device's changes, keyed by its uuid
	 * @param ChangedBy $by
	 * @return Collection<int, Device> the devices that were set
	 * @throws \Throwable when the broker can't be reached
	 */
	public static function set_home_states(int $home_id, array $states, ChangedBy $by): Collection
	{
		$devices = self::inHome($home_id)
			->whereIn('uuid', array_keys($states))
			->where('is_passive', false)
			->with('abilities', 'states', 'board.channel')
			->get()
			->filter(fn(Device $device) => $device->board->channel);

		$states = $devices->mapWithKeys(function (Device $device) use ($states) {
			$fields = $device->abilities->map(fn(Ability $ability) => Ability::get_ability_field($ability->id));

			return [$device->uuid => array_intersect_key($states[$device->uuid], $fields->flip()->all())];
		})->filter();

		$devices = $devices->filter(fn(Device $device) => $states->has($device->uuid))->values();

		self::push_states($devices, $states->all(), $by);

		return $devices;
	}

	/**
	 * Save the state fields of a command, without pushing them to the board
	 *
	 * Setting a color also ends the running effect: the light shows the color itself.
	 *
	 * @param array<string, mixed> $state e.g. ['brightness' => 20]
	 * @param ChangedBy $by
	 * @return \Illuminate\Support\Collection the saved state, converted to its types
	 */
	public function save_command(array $state, ChangedBy $by)
	{
		if (isset($state['color']) && !isset($state['effect']) && $this->abilities->contains('id', Consts::ABILITY_EFFECT_MODE)) {
			$state['effect'] = Modes::LIGHT_EFFECT_SOLID;
		}

		return $this->save_states($state, $by);
	}
}
