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
 * A board publishes to alive/<channel> on the MQTT connection it already holds:
 * it has no room for a second TLS session (HTTPS) next to that one.
 */
#[Signature('mqtt:listen')]
#[Description('Listen to the boards over MQTT: alive/<channel> refreshes the board\'s last_active')]
class MqttListen extends Command
{
	/**
	 * Execute the console command.
	 */
	public function handle(): void
	{
		$mqtt = MQTT::connection();

		$mqtt->subscribe('alive/+', function (string $topic) {
			$channel		= substr($topic, strlen('alive/'));
			$fingerprint	= Board::whereRelation('channel', 'channel', $channel)->value('fingerprint');

			//* An unknown channel was replaced by a newer /iam: the board will report on the new one
			if ($fingerprint) {
				Board::mark_active($fingerprint);
			}
		});

		$mqtt->loop(true);
	}
}
