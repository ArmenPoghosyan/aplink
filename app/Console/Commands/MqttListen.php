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

		//* Every few minutes while connected. It also proves the board online, in case
		//* its online/ went unheard (this command was down, or deployed after it connected)
		$mqtt->subscribe('alive/+', fn(string $topic) => $this->board($topic)?->set_online(true));

		//* Right after the board connects to the broker
		$mqtt->subscribe('online/+', fn(string $topic) => $this->board($topic)?->set_online(true));

		//* From the board when it closes the connection, or from the broker (the board's
		//* last will) about 20 seconds after the connection is lost: power or network gone
		$mqtt->subscribe('offline/+', fn(string $topic) => $this->board($topic)?->set_online(false));

		$mqtt->loop(true);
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
