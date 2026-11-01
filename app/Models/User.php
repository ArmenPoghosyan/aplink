<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Relations\{BelongsToMany, HasMany, HasManyThrough};
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Passport\HasApiTokens;

// #[Fillable(['name', 'email', 'password'])]
// #[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
	use HasApiTokens, Notifiable;

	protected $fillable	= ['name', 'email', 'password'];
	protected $hidden	= ['password', 'remember_token'];
	protected $casts	= ['email_verified_at' => 'datetime', 'password' => 'hashed',];

	/** @return BelongsToMany */
	public function homes()
	{
		return $this->belongsToMany(Home::class, 'home_users')
			->using(HomeUser::class)
			->withPivot('is_owner')
			->withTimestamps();
	}

	/** @return BelongsToMany */
	public function owned_homes()
	{
		return $this->homes()->withPivotValue('is_owner', true);
	}

	/** @return BelongsToMany */
	public function guest_homes()
	{
		return $this->homes()->withPivotValue('is_owner', false);
	}

	/** @return HasMany */
	public function boards()
	{
		return $this->hasMany(Board::class);
	}

	/** @return HasManyThrough */
	public function devices()
	{
		return $this->hasManyThrough(Device::class, Board::class);
	}
}
