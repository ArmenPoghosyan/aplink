<?php

namespace App\Models;

use App\Events\BoardStatusChanged;
use App\Services\DynamicSecurity;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany, HasOne};
use Illuminate\Support\{Arr, Str};
use PhpMqtt\Client\Contracts\MqttClient;
use PhpMqtt\Client\Facades\MQTT;
use RuntimeException;

class Board extends Model
{
	//* Minutes without a word from the board (/iam or an alive report) before it counts as offline
	const INACTIVE_AFTER_MINUTES	= 60;

	//* Seconds to wait for the board to answer a command
	const COMMAND_TIMEOUT_SECONDS	= 5;

	protected $fillable = [
		'user_id',
		'home_id',
		'uuid',
		'fingerprint',
		'mac_address',
		'name',
		'board',
		'hw_version',
		'sw_version',
		'is_trusted'
	];

	protected $casts = [
		'is_online'		=> 'boolean',
		'last_active'	=> 'datetime',
	];

	protected static function booted(): void
	{
		//* Clear the owner's cached devices, and the previous owner's when the board moves
		static::saved(fn(Board $board) => User::forget_cached_devices($board->user_id, $board->getOriginal('user_id')));
		static::deleted(fn(Board $board) => User::forget_cached_devices($board->user_id));
	}

	/** @return HasMany */
	public function devices()
	{
		return $this->hasMany(Device::class);
	}

	/** @return HasOne */
	public function channel()
	{
		return $this->hasOne(BoardChannel::class);
	}

	/** @return BelongsTo */
	public function user()
	{
		return $this->belongsTo(User::class);
	}

	/** @return BelongsTo */
	public function home()
	{
		return $this->belongsTo(Home::class);
	}

	/**
	 * Get the channel that tells the web pages about the board and its devices
	 *
	 * The home's, for everyone in it, or the owner's while the board is in no home.
	 *
	 * @return PrivateChannel|null none for a board no one has claimed
	 */
	public function broadcast_channel(): ?PrivateChannel
	{
		return $this->home_id ? $this->home->broadcast_channel() : $this->user?->broadcast_channel();
	}

	/**
	 * Get only trusted boards
	 *
	 * @param mixed $query
	 * @return mixed
	 */
	public function scopeTrusted(mixed $query)
	{
		return $query->where('is_trusted', true);
	}

	/**
	 * Generate channel
	 *
	 * @param string $type
	 * @return BoardChannel
	 */
	public function generate_channel(string $type = BoardChannel::TYPE_MQTT): BoardChannel
	{
		$channel = $this->channel;
		$channel_string = BoardChannel::generate_channel_string();

		if ($channel) {
			$channel->update([
				'type'		=> $type,
				'channel'	=> $channel_string
			]);
		} else {
			$channel = $this->channel()->create([
				'type'		=> $type,
				'channel'	=> $channel_string
			]);
		}

		return $channel;
	}

	/**
	 * Give the board a new broker login for its channel
	 *
	 * The broker's dynamic security plugin keeps one client per board, named by
	 * the board's uuid. Each call sets a new password, and the channel as the only
	 * client id the login is accepted with. The shared board role lets a client
	 * subscribe to its client id and publish to alive/, online/, offline/, report/
	 * and status/ under it: its own channel and no other. That role uses %c patterns,
	 * which Mosquitto supports from 2.1.
	 *
	 * @param string $channel
	 * @return string the password
	 * @throws RuntimeException when the broker did not take it
	 */
	public function issue_mqtt_password(string $channel): string
	{
		$password = Str::random(40);

		$responses = collect(DynamicSecurity::run([
			//* Fails once the client exists: the two commands after it update it then
			[
				'command'	=> 'createClient',
				'username'	=> $this->uuid,
				'password'	=> $password,
				'clientid'	=> $channel,
				'roles'		=> [['rolename' => DynamicSecurity::BOARD_ROLE]],
			],
			['command' => 'setClientPassword',	'username' => $this->uuid, 'password' => $password],
			['command' => 'setClientId',		'username' => $this->uuid, 'clientid' => $channel],
		]));

		$updated = $responses->whereIn('command', ['setClientPassword', 'setClientId'])->whereNull('error');
		if ($updated->count() !== 2) {
			throw new RuntimeException("The MQTT broker refused the login of board {$this->uuid}: " . $responses->toJson());
		}

		return $password;
	}

	/**
	 * Push the state of some of its devices to the board over MQTT, in one message
	 *
	 * The board receives {"state": {"<internal_id>": {...}, ...}} on "<channel>" and
	 * applies every device's state at once, so devices changed together switch together.
	 *
	 * @param array<int|string, array<string, mixed>> $states keyed by the devices' internal_id
	 * @return void
	 */
	public function push_states(array $states): void
	{
		//* No channel until the board has announced itself with /iam
		if (!$this->channel) {
			return;
		}

		//* An object even when the ids would make a list
		MQTT::publish($this->channel->channel, json_encode(['state' => (object) $states]));
	}

	/**
	 * Ask the board whether it is alive
	 *
	 * The board answers on "alive/<channel>", so mqtt:listen also takes the answer as proof it is online.
	 *
	 * @return bool whether it answered in time
	 * @throws \Throwable when the broker can't be reached
	 */
	public function ping(): bool
	{
		return $this->command('ping', 'alive') !== null;
	}

	/**
	 * Ask the board for its status
	 *
	 * @return array{ssid?: string, rssi?: int, temperature?: float, uptime?: int}|null the Wi-Fi network,
	 *         its signal in dBm, the chip's temperature in °C (not on a chip without a sensor) and the
	 *         seconds since the board started; null when it did not answer in time
	 * @throws \Throwable when the broker can't be reached
	 */
	public function status(): ?array
	{
		$answer = $this->command('status', 'status');

		return $answer === null ? null : Arr::only($answer['status'] ?? [], ['ssid', 'rssi', 'temperature', 'uptime']);
	}

	/**
	 * Restart the board
	 *
	 * The board answers on "offline/<channel>" before it restarts, so mqtt:listen also marks
	 * it offline. It comes back online with its next /iam.
	 *
	 * @return bool whether it answered in time
	 * @throws \Throwable when the broker can't be reached
	 */
	public function restart(): bool
	{
		return $this->command('restart', 'offline') !== null;
	}

	/**
	 * Send the board a command on its channel and wait for the answer
	 *
	 * The command carries a random id, which the board sends back: it tells the answer
	 * apart from the board's other messages on that topic, such as its alive reports.
	 *
	 * @param string $command ping, status or restart
	 * @param string $answer_topic the topic the board answers on, before "/<channel>"
	 * @return array<string, mixed>|null the answer; null when none came within COMMAND_TIMEOUT_SECONDS
	 * @throws \Throwable when the broker can't be reached
	 */
	private function command(string $command, string $answer_topic): ?array
	{
		$channel	= $this->channel->channel;
		$id			= Str::random(16);
		$answer		= null;

		$mqtt = MQTT::connection();

		$mqtt->subscribe("{$answer_topic}/{$channel}", function (string $topic, string $message) use ($mqtt, $id, &$answer) {
			$decoded = json_decode($message, true);

			if (is_array($decoded) && ($decoded['id'] ?? null) === $id) {
				$answer = $decoded;
				$mqtt->interrupt();
			}
		});

		$mqtt->registerLoopEventHandler(function (MqttClient $mqtt, float $elapsed) {
			if ($elapsed > self::COMMAND_TIMEOUT_SECONDS) {
				$mqtt->interrupt();
			}
		});

		//* Sent after the subscription on the same connection, so the broker has it before the board answers
		$mqtt->publish($channel, json_encode(['command' => $command, 'id' => $id]));

		$mqtt->loop(true);

		//* The subscription and the loop handler go with the connection
		MQTT::disconnect();

		return $answer;
	}

	/**
	 * Follow the board's presence: /iam, its alive reports and its MQTT connection
	 *
	 * Online also sets last_active to now. Only the changed columns are written,
	 * in one query, quietly and without touching updated_at: alive reports come
	 * every few minutes, and the saved event would drop the owner's cached
	 * devices each time. Only an is_online change drops them, since QUERY and
	 * EXECUTE read it from there.
	 *
	 * @param bool $online
	 * @return void
	 */
	public function set_online(bool $online): void
	{
		$this->is_online = $online;

		if ($online) {
			$this->last_active = now();
		}

		$online_changed = $this->isDirty('is_online');

		static::withoutTimestamps(fn() => $this->saveQuietly());

		if ($online_changed) {
			User::forget_cached_devices($this->user_id);
			broadcast(new BoardStatusChanged($this));
		}
	}
}
