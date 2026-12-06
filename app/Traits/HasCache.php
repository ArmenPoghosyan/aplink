<?php

namespace App\Traits;

/**
 * @mixin \Illuminate\Database\Eloquent\Model
 * @property int $id
 */
trait HasCache
{
	protected static function bootHasCache()
	{
		static::created(function ($model) {
			$model->forget_cache();
		});

		static::updated(function ($model) {
			$model->forget_cache();
		});

		static::deleted(function ($model) {
			$model->forget_cache();
		});
	}

	/**
	 * Cache the model
	 *
	 * @return void
	 */
	public function cache()
	{
		cache()->forever(static::cache_key($this->id), $this);
	}

	/**
	 * Forget the cache for the model
	 *
	 * @return void
	 */
	public function forget_cache()
	{
		cache()->forget(static::cache_key($this->id));
	}


	/**
	 * Get the cache key for the model
	 *
	 * @param mixed $id
	 * @return self|null
	 */
	public static function cached($id): ?self
	{
		return cache()->rememberForever(self::cache_key($id), function () use ($id) {
			return self::find($id);
		});
	}

	/**
	 * Get the cache key for the model
	 * @param mixed $id
	 * @return string
	 */
	private static function cache_key($id)
	{
		return __CLASS__ . '.' . $id;
	}
}
