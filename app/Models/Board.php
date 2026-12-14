<?php

namespace App\Models;

use App\Services\DynamicSecurity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany, HasOne};
use Illuminate\Support\Str;
use PhpMqtt\Client\Facades\MQTT;
use RuntimeException;

class Board extends Model
{
	//* Minutes without a word from the board (/iam or an alive report) before it counts as offline
	const INACTIVE_AFTER_MINUTES	= 60;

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
	 * The broker's dynamic security plugin keeps one client per board, and one
	 * role, both named by the board's uuid. Each call sets a new password, the
	 * channel as the only client id the login is accepted with, and the role's
	 * topics for the new channel: subscribe to it, publish to alive/, online/,
	 * offline/ and report/ under it. Its own channel and no other.
	 *
	 * The topics are written out: Mosquitto before 2.1 has no %c pattern in these ACLs.
	 *
	 * @param string $channel
	 * @return string the password
	 * @throws RuntimeException when the broker did not take it
	 */
	public function issue_mqtt_password(string $channel): string
	{
		$password = Str::random(40);

		$commands = [
			//* Fails once the client exists: the two commands after it update it then
			['command' => 'createClient',		'username' => $this->uuid, 'password' => $password, 'clientid' => $channel],
			['command' => 'setClientPassword',	'username' => $this->uuid, 'password' => $password],
			['command' => 'setClientId',		'username' => $this->uuid, 'clientid' => $channel],

			//* The role is made again for the new channel. Deleting it fails on the first call
			['command' => 'deleteRole',			'rolename' => $this->uuid],
			['command' => 'createRole',			'rolename' => $this->uuid],
			['command' => 'addRoleACL',			'rolename' => $this->uuid, 'acltype' => 'subscribeLiteral', 'topic' => $channel, 'allow' => true],
			...array_map(fn(string $event) => [
				'command'	=> 'addRoleACL',
				'rolename'	=> $this->uuid,
				'acltype'	=> 'publishClientSend',
				'topic'		=> "{$event}/{$channel}",
				'allow'		=> true,
			], ['alive', 'online', 'offline', 'report']),
			['command' => 'addClientRole',		'username' => $this->uuid, 'rolename' => $this->uuid],
		];

		//* Every other command must succeed
		$may_fail	= ['createClient', 'deleteRole'];
		$required	= collect($commands)->whereNotIn('command', $may_fail)->count();
		$responses	= collect(DynamicSecurity::run($commands));

		if ($responses->whereNotIn('command', $may_fail)->whereNull('error')->count() !== $required) {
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
		}
	}
}
