<?php

namespace App\Console\Commands;

use App\Models\{Board, User};
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use PhpMqtt\Client\Facades\MQTT;

/**
 * Listens to the boards over MQTT. Runs until the broker connection drops,
 * so keep it under a process supervisor that restarts it.
 *
 * A board reports on the MQTT connection it already holds: it has no room for
 * a second TLS session (HTTPS) next to that one.
 */
#[Signature('mqtt:listen')]
#[Description('Listen to the boards over MQTT: their alive reports, online status and device reports')]
class MqttListen extends Command
{
	/**
	 * Execute the console command.
	 */
	public function handle(): void
	{
		$mqtt = MQTT::connection();

		//* Every few minutes while connected. It also proves the board online, in case
		//* its online/ went unheard (this command was down, or deployed after it connected)
		$mqtt->subscribe('alive/+', fn(string $topic) => $this->board($topic)?->set_online(true));

		//* Right after the board connects to the broker
		$mqtt->subscribe('online/+', fn(string $topic) => $this->board($topic)?->set_online(true));

		//* From the board when it closes the connection, or from the broker (the board's
		//* last will) about 20 seconds after the connection is lost: power or network gone
		$mqtt->subscribe('offline/+', fn(string $topic) => $this->board($topic)?->set_online(false));

		//* A device's state, at the interval the firmware set for it (a sensor's readings)
		$mqtt->subscribe('report/+', fn(string $topic, string $message) => $this->report($topic, $message));

		$mqtt->loop(true);
	}

	/**
	 * Keep the state a board reported: {"state": {"<internal_id>": {"temperature": 21.5, ...}}}
	 *
	 * Only a passive or reportable device's state is taken: the server changes the
	 * others, and keeps their state itself. A report also proves the board online.
	 *
	 * @param string $topic
	 * @param string $message
	 * @return void
	 */
	private function report(string $topic, string $message): void
	{
		$board = $this->board($topic);
		$states = json_decode($message, true)['state'] ?? null;

		if (!$board || !is_array($states)) {
			return;
		}

		$board->set_online(true);

		//* With their board set, which names the channel of the state broadcasts
		$devices = $board->devices()
			->whereIn('internal_id', array_keys($states))
			->where(fn($query) => $query->where('is_passive', true)->orWhere('is_reportable', true))
			->get()
			->each->setRelation('board', $board);

		foreach ($devices as $device) {
			if (is_array($states[$device->internal_id])) {
				$device->save_states($states[$device->internal_id]);
			}
		}

		//* save_states() writes with one query, which fires no model events
		User::forget_cached_devices($board->user_id);
	}

	/**
	 * Get the board that holds the topic's channel
	 *
	 * The topic is "<event>/<channel>". An unknown channel was replaced by a newer
	 * /iam, so the message is about a connection the board no longer has.
	 *
	 * @param string $topic
	 * @return Board|null
	 */
	private function board(string $topic): ?Board
	{
		$channel = substr($topic, strpos($topic, '/') + 1);

		return Board::whereRelation('channel', 'channel', $channel)->first();
	}
}
