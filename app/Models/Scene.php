<?php

namespace App\Models;

use App\Helpers\ChangedBy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * A home's saved set of states, set all at once: from the dashboard, through Google
 * Home, or by an automation's Scene block
 *
 * States: {"<device uuid>": {"on_off": true, "brightness": 40}, ...}
 */
class Scene extends Model
{
	use HasUuids;

	protected $fillable = [
		'name',
		'states',
	];

	protected $casts = [
		'states'	=> 'array',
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

	/** @return BelongsTo */
	public function home()
	{
		return $this->belongsTo(Home::class);
	}

	/**
	 * Set its states on the home's devices
	 *
	 * @param ChangedBy $by
	 * @return Collection<int, Device> the devices that were set
	 * @throws \Throwable when the broker can't be reached
	 */
	public function activate(ChangedBy $by): Collection
	{
		return Device::set_home_states($this->home_id, $this->states, $by);
	}
}
