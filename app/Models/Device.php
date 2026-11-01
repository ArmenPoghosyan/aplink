<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, BelongsToMany, HasMany};
use PhpMqtt\Client\Facades\MQTT;

class Device extends Model
{
	protected $fillable = [
		'uuid',
		'board_id',
		'internal_id',
		'name',
		'is_passive',
		'is_reportable',
		'type',
	];

	protected $casts = [
		'is_passive'	=> 'boolean',
		'is_reportable'	=> 'boolean',
	];

	protected $hidden = [
		'board_id',
		'internal_id',
		'is_passive',
		'is_reportable'
	];

	/** @return BelongsTo */
	public function board()
	{
		return $this->belongsTo(Board::class);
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
		$state = collect($state)->mapWithKeys(fn($value, $field) => [$field => Ability::convert_type($field, $value)]);

		foreach ($state as $field => $value) {
			$this->states()->updateOrCreate(
				['field'	=> $field],
				['value'	=> $value],
			);
		}

		$channel = $this->board->channel;

		//* No channel until the board has announced itself with /iam
		if (!$channel) {
			return;
		}

		MQTT::publish("{$channel->channel}/{$this->internal_id}", json_encode(['state' => $state->all()]));
	}
}
