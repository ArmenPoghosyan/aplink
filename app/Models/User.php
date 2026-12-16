<?php

namespace App\Models;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\{BelongsToMany, HasMany, HasManyThrough};
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Cache;
use Laravel\Passport\HasApiTokens;

// #[Fillable(['name', 'email', 'password'])]
// #[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
	use HasApiTokens, HasUuids, Notifiable;

	protected $fillable	= ['name', 'email', 'password'];
	protected $hidden	= ['password', 'remember_token'];
	protected $casts	= ['email_verified_at' => 'datetime', 'password' => 'hashed',];

	/**
	 * The uuid names the user outside; the id stays the key
	 *
	 * @return array<int, string>
	 */
	public function uniqueIds(): array
	{
		return ['uuid'];
	}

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

	/**
	 * Get the channel that tells the user's web pages about the user's homes, and about
	 * the user's boards that are in no home
	 *
	 * @return PrivateChannel
	 */
	public function broadcast_channel(): PrivateChannel
	{
		return new PrivateChannel("users.{$this->uuid}");
	}

	/**
	 * Check if the user is a member of the home, as an owner or a guest
	 *
	 * @param Home $home
	 * @return bool
	 */
	public function belongs_to_home(Home $home): bool
	{
		return $this->homes()->whereKey($home->id)->exists();
	}

	/**
	 * Check if the user owns the home
	 *
	 * @param Home $home
	 * @return bool
	 */
	public function owns_home(Home $home): bool
	{
		return $this->owned_homes()->whereKey($home->id)->exists();
	}

	/**
	 * Get the home the user is looking at
	 *
	 * Falls back to the first home they joined when the given one isn't theirs.
	 *
	 * @param int|null $home_id e.g. the last visited home from the session
	 * @return Home|null
	 */
	public function current_home(?int $home_id = null): ?Home
	{
		return ($home_id ? $this->homes()->find($home_id) : null)
			?? $this->homes()->orderBy('home_users.created_at')->orderBy('homes.id')->first();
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

	/**
	 * Get the devices with everything around them that rarely changes, from the cache
	 *
	 * Board, its channel and home, room and abilities are cached. States change all
	 * the time, so they are left out and loaded per request.
	 *
	 * @return Collection<int, Device>
	 */
	public function cached_devices(): Collection
	{
		return Cache::rememberForever(self::devices_cache_key($this->id), function () {
			return $this->devices()->with('abilities', 'board.channel', 'board.home', 'room')->get();
		});
	}

	/**
	 * Drop the cached devices of the given users
	 *
	 * @param int|null ...$user_ids
	 * @return void
	 */
	public static function forget_cached_devices(?int ...$user_ids): void
	{
		foreach (array_unique(array_filter($user_ids)) as $user_id) {
			Cache::forget(self::devices_cache_key($user_id));
		}
	}

	/**
	 * Get the cache key of the user's devices
	 *
	 * @param int $user_id
	 * @return string
	 */
	private static function devices_cache_key(int $user_id): string
	{
		return "user:{$user_id}:devices";
	}
}
