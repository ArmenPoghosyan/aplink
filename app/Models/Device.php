<?php

namespace App\Models;

use App\Helpers\{Consts, Modes};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, BelongsToMany, HasMany};
use PhpMqtt\Client\Facades\MQTT;

class Device extends Model
{
	protected $fillable = [
		'uuid',
		'board_id',
		'room_id',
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
	 * so reading them afterwards doesn't need another query.
	 *
	 * @param array<string, mixed> $state e.g. ['brightness' => 20]
	 * @return \Illuminate\Support\Collection the saved state, converted to its types
	 */
	public function save_states(array $state)
	{
		$state = collect($state)->mapWithKeys(fn($value, $field) => [$field => Ability::convert_type($field, $value)]);

		if ($state->isEmpty()) {
			return $state;
		}

		DeviceState::upsert(
			$state->map(fn($value, $field) => ['device_id' => $this->id, 'field' => $field, 'value' => $value])->values()->all(),
			['device_id', 'field'],
			['value'],
		);

		if ($this->relationLoaded('states')) {
			$states = $this->states->keyBy('field');

			foreach ($state as $field => $value) {
				$model = $states->get($field) ?? new DeviceState(['device_id' => $this->id, 'field' => $field]);
				$states->put($field, $model->forceFill(['value' => $value]));
			}

			$this->setRelation('states', $states->values());
		}

		return $state;
	}

	/**
	 * Save state fields and push them to the board over MQTT
	 *
	 * The board receives {"state": {...}} on "<channel>/<internal_id>" and applies it
	 * to this device. Passive devices are never commanded, so they are left as they are.
	 *
	 * @param array<string, mixed> $state e.g. ['brightness' => 20]
	 * @return void
	 */
	public function push_state(array $state): void
	{
		//* Setting a color ends the running effect: the light shows the color itself
		if (isset($state['color']) && !isset($state['effect']) && $this->abilities->contains('id', Consts::ABILITY_EFFECT_MODE)) {
			$state['effect'] = Modes::LIGHT_EFFECT_SOLID;
		}

		$state = $this->save_states($state);

		$channel = $this->board->channel;

		//* No channel until the board has announced itself with /iam
		if (!$channel) {
			return;
		}

		MQTT::publish("{$channel->channel}/{$this->internal_id}", json_encode(['state' => $state->all()]));
	}
}
