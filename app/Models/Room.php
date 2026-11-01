<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

class Room extends Model
{
	protected $fillable = [
		'home_id',
		'name',
	];

	/** @return BelongsTo */
	public function home()
	{
		return $this->belongsTo(Home::class);
	}

	/** @return HasMany */
	public function boards()
	{
		return $this->hasMany(Board::class);
	}
}
