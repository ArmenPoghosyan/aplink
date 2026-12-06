<?php

namespace App\Console\Commands;

use App\Models\Board;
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
#[Description('Listen to the boards over MQTT: their alive reports and online status')]
class MqttListen extends Command
{
	/**
	 * Execute the console command.
	 */
	public function handle(): void
	{
		$mqtt = MQTT::connection();

		//* Every few minutes while connected
		$mqtt->subscribe('alive/+', fn(string $topic) => $this->for_board($topic, Board::mark_active(...)));

		//* Right after the board connects to the broker
		$mqtt->subscribe('online/+', fn(string $topic) => $this->for_board($topic, Board::mark_online(...)));

		//* From the board when it closes the connection, or from the broker (the board's
		//* last will) about 20 seconds after the connection is lost
		$mqtt->subscribe('offline/+', fn(string $topic) => $this->for_board($topic, Board::mark_offline(...)));

		$mqtt->loop(true);
	}

	/**
	 * Call $mark with the fingerprint of the board that holds the topic's channel
	 *
	 * The topic is "<event>/<channel>". An unknown channel was replaced by a newer
	 * /iam, so the message is about a connection the board no longer has.
	 *
	 * @param string $topic
	 * @param callable(string): mixed $mark
	 * @return void
	 */
	private function for_board(string $topic, callable $mark): void
	{
		$channel		= substr($topic, strpos($topic, '/') + 1);
		$fingerprint	= Board::whereRelation('channel', 'channel', $channel)->value('fingerprint');

		if ($fingerprint) {
			$mark($fingerprint);
		}
	}
}
