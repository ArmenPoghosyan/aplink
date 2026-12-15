<?php

namespace App\Services;

use Illuminate\Support\Str;
use PhpMqtt\Client\Contracts\MqttClient;
use PhpMqtt\Client\Facades\MQTT;
use RuntimeException;

/**
 * Manages the broker's logins through Mosquitto's dynamic security plugin
 *
 * The commands go to the plugin's control topic, and it publishes its answer
 * to every client subscribed to the response topic: the answer to this request
 * is told apart by its correlationData. The server's MQTT account needs the
 * plugin's admin role for this.
 */
class DynamicSecurity
{
	const CONTROL_TOPIC		= '$CONTROL/dynamic-security/v1';
	const RESPONSE_TOPIC	= '$CONTROL/dynamic-security/v1/response';
	const TIMEOUT_SECONDS	= 5;

	//* Set up once on the broker: subscribe to "%c", publish to "alive/%c", "online/%c", "offline/%c", "report/%c" and "status/%c"
	const BOARD_ROLE		= 'board';

	/**
	 * Run the commands and wait for the plugin's answer
	 *
	 * @param array<int, array<string, mixed>> $commands
	 * @return array<int, array<string, mixed>> one response per command: "command", and "error" when it failed
	 * @throws RuntimeException when the plugin does not answer in time
	 */
	public static function run(array $commands): array
	{
		$correlation	= Str::random(16);
		$responses		= null;

		$mqtt = MQTT::connection();

		$mqtt->subscribe(self::RESPONSE_TOPIC, function (string $topic, string $message) use ($mqtt, $correlation, &$responses) {
			$answer = collect(json_decode($message, true)['responses'] ?? [])->where('correlationData', $correlation);

			if ($answer->isNotEmpty()) {
				$responses = $answer->values()->all();
				$mqtt->interrupt();
			}
		});

		$mqtt->registerLoopEventHandler(function (MqttClient $mqtt, float $elapsed) {
			if ($elapsed > self::TIMEOUT_SECONDS) {
				$mqtt->interrupt();
			}
		});

		//* Sent after the subscription on the same connection, so the broker has it before it answers
		$mqtt->publish(self::CONTROL_TOPIC, json_encode([
			'commands' => array_map(fn(array $command) => $command + ['correlationData' => $correlation], $commands),
		]));

		$mqtt->loop(true);

		//* The subscription and the loop handler go with the connection
		MQTT::disconnect();

		if ($responses === null) {
			throw new RuntimeException('The MQTT broker did not answer the dynamic security commands.');
		}

		return $responses;
	}
}
