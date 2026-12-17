<?php

namespace App\Services;

use App\Models\Home;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

/**
 * The times of day a home's automations go by, in the home's time zone: when an At
 * block fires, and whether it's within a Between block's window
 *
 * A time is on the clock, {when: "time", time: "07:30"}, or the sunrise or sunset where
 * the home is, give or take some minutes: {when: "sunset", offset: -15}. Without the
 * home's location there's no sunrise or sunset, and none on a day the sun doesn't set
 * or rise. The days are ISO weekdays, 1 for Monday to 7 for Sunday; all of them when none
 * are given.
 *
 * At: {when, time, offset, days}
 * Between: {from: {when, time, offset}, to: {when, time, offset}, days}. The window
 * opens on one of the days and closes the next day when it closes earlier than it
 * opens, so 22:00 to 06:00 is overnight.
 */
class TimeOfDay
{
	//* A week ahead covers any days of the week
	private const DAYS_AHEAD = 8;

	public function __construct(private Home $home) {}

	/**
	 * Get when an At block fires next, after the moment
	 *
	 * @param array $at the block's data
	 * @param Carbon $after
	 * @return Carbon|null none when it has no day, or no sunrise or sunset to go by
	 */
	public function next_at(array $at, Carbon $after): ?Carbon
	{
		foreach (range(0, self::DAYS_AHEAD) as $ahead) {
			$date = $this->date_of($after)->addDays($ahead);

			if (!$this->is_day($at, $date)) {
				continue;
			}

			$moment = $this->moment($at, $date);

			if ($moment?->gt($after)) {
				return $moment;
			}
		}

		return null;
	}

	/**
	 * Check whether the moment is within a Between block's window
	 *
	 * @param array $between the block's data
	 * @param Carbon $moment
	 * @return bool
	 */
	public function is_between(array $between, Carbon $moment): bool
	{
		//* The window that opened yesterday may still be open
		foreach ([1, 0] as $back) {
			$window = $this->window($between, $this->date_of($moment)->subDays($back));

			if ($window && $moment->gte($window[0]) && $moment->lt($window[1])) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get when a Between block's window next opens or closes, after the moment
	 *
	 * @param array $between the block's data
	 * @param Carbon $after
	 * @return Carbon|null none when it has no day, or no sunrise or sunset to go by
	 */
	public function next_turn(array $between, Carbon $after): ?Carbon
	{
		$next = null;

		foreach (range(-1, self::DAYS_AHEAD) as $ahead) {
			foreach ($this->window($between, $this->date_of($after)->addDays($ahead)) ?? [] as $moment) {
				if ($moment->gt($after) && (!$next || $moment->lt($next))) {
					$next = $moment;
				}
			}
		}

		return $next;
	}

	/**
	 * Get when a Between block's window opens on the date, and when it closes
	 *
	 * @param array $between
	 * @param CarbonImmutable $date
	 * @return array{0: Carbon, 1: Carbon}|null none when it doesn't open that day
	 */
	private function window(array $between, CarbonImmutable $date): ?array
	{
		if (!$this->is_day($between, $date)) {
			return null;
		}

		$opens	= $this->moment($between['from'] ?? [], $date);
		$closes	= $this->moment($between['to'] ?? [], $date);

		if ($opens && $closes?->lte($opens)) {
			$closes = $this->moment($between['to'] ?? [], $date->addDay());
		}

		return $opens && $closes ? [$opens, $closes] : null;
	}

	/**
	 * Get the moment of a time on the date
	 *
	 * @param array $time {when, time, offset}
	 * @param CarbonImmutable $date the start of the day, in the home's time zone
	 * @return Carbon|null
	 */
	private function moment(array $time, CarbonImmutable $date): ?Carbon
	{
		$when = $time['when'] ?? 'time';

		if ($when === 'time') {
			[$hour, $minute] = array_map('intval', explode(':', $time['time'] ?? '00:00') + [1 => 0]);

			return Carbon::instance($date->setTime($hour, $minute))->utc();
		}

		if ($this->home->latitude === null || $this->home->longitude === null) {
			return null;
		}

		//* Asked at noon, for the sunrise and sunset of that day
		$sun = date_sun_info($date->setTime(12, 0)->getTimestamp(), $this->home->latitude, $this->home->longitude);

		//* true or false on a day the sun doesn't set or rise
		if (!is_int($sun[$when] ?? null)) {
			return null;
		}

		return Carbon::createFromTimestamp($sun[$when] + 60 * (int) ($time['offset'] ?? 0));
	}

	/**
	 * Check whether the block goes by the date's day of the week
	 *
	 * @param array $data
	 * @param CarbonImmutable $date
	 * @return bool
	 */
	private function is_day(array $data, CarbonImmutable $date): bool
	{
		return in_array($date->isoWeekday(), $data['days'] ?? range(1, 7));
	}

	/**
	 * Get the start of the moment's day, in the home's time zone
	 *
	 * @param Carbon $moment
	 * @return CarbonImmutable
	 */
	private function date_of(Carbon $moment): CarbonImmutable
	{
		return CarbonImmutable::instance($moment)->setTimezone($this->home->timezone)->startOfDay();
	}
}
