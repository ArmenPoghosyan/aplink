<?php

namespace App\Console\Commands;

use App\Models\AutomationTimer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Sets off the automations' timers on time: each Every block fires every so many
 * seconds, minutes or hours, and each Sleep fires on once its wait is over.
 *
 * Runs for good, so keep it under a process supervisor that restarts it, as
 * mqtt:listen. Once a second it asks the database for the timers that are due.
 */
#[Signature('automations:timers')]
#[Description('Fire the automations\' Every blocks and end their Sleeps, on time')]
class AutomationTimers extends Command
{
	/**
	 * Execute the console command.
	 */
	public function handle(): void
	{
		while (true) {
			AutomationTimer::go_off_due();

			//* Till the start of the next second
			usleep(1_000_000 - (int) (microtime(true) * 1_000_000) % 1_000_000);
		}
	}
}
