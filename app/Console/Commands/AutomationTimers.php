<?php

namespace App\Console\Commands;

use App\Models\AutomationTimer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use PhpMqtt\Client\Facades\MQTT;

/**
 * Sets off the automations' timers on time: each Every block fires every so many
 * seconds, minutes or hours, each Sleep fires on once its wait is over, and each
 * Loop runs its next round. Once a second it asks the database for the timers
 * that are due.
 *
 * What they set is pushed to the boards on this command's MQTT connection. It runs
 * inside the MQTT client's loop, which pings the broker while nothing is pushed:
 * the broker drops a connection that's quiet for longer than its keep-alive, and a
 * timer going off after such a while (an automation switched off, then on) would
 * push on a dead one, and the devices wouldn't change.
 *
 * Runs until the broker connection drops, so keep it under a process supervisor
 * that restarts it, as mqtt:listen.
 */
#[Signature('automations:timers')]
#[Description('Fire the automations\' Every blocks, end their Sleeps and run their Loops\' rounds, on time')]
class AutomationTimers extends Command
{
	/**
	 * Execute the console command.
	 */
	public function handle(): void
	{
		$mqtt	= MQTT::connection();
		$last	= 0;

		//* The loop goes round about ten times a second while it's quiet, the timers once a second
		$mqtt->registerLoopEventHandler(function () use (&$last) {
			$second = time();

			if ($second !== $last) {
				$last = $second;
				AutomationTimer::go_off_due();
			}
		});

		$mqtt->loop(true);
	}
}
