<?php

namespace App\Http\Controllers;

use App\Helpers\{ChangedBy, Consts};
use App\Models\{Ability, Automation, Device};
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class GoogleCloudController extends Controller
{
	private string $provider = Consts::PROVIDER_GOOGLE;
	private string $request_id;
	private string $intent;

	/**
	 * Handle the incoming request from Google Cloud.
	 *
	 * @param Request $request
	 * @return JsonResponse|string|null
	 */
	public function handle(Request $request)
	{
		$validator = Validator::make($request->all(), [
			'requestId'			=> 'required|string',
			'inputs'			=> 'required|array',
			'inputs.0.intent'	=> 'required|string',
		]);

		if ($validator->fails()) {
			return fail();
		}

		$this->request_id	= $request->input('requestId');
		$this->intent		= $request->input('inputs.0.intent');

		return match ($this->intent) {
			'action.devices.SYNC'		=> $this->sync($request),
			'action.devices.QUERY'		=> $this->query($request),
			'action.devices.EXECUTE'	=> $this->execute($request),
			default						=> fail(),
		};
	}

	/**
	 * Format the response to Google Cloud.
	 *
	 * @param array $data
	 * @return JsonResponse
	 */
	public function response(array $data = []): JsonResponse
	{
		return new JsonResponse([
			'requestId'	=> $this->request_id,
			'payload'	=> $data,
		]);
	}

	/**
	 * Handle the SYNC intent from Google Cloud.
	 *
	 * @param Request $request
	 * @return JsonResponse
	 */
	public function sync(Request $request)
	{
		$user = auth_user();
		$devices = $user->cached_devices()
			->map(function (Device $device) {

				$board	= $device->board;
				$room	= $device->room;

				$config = $device->abilities->pluck('id')->reduce(function ($carry, $ability_id) use ($device) {
					$config = config("device.abilities.{$ability_id}.providers.{$this->provider}");

					//* Ability isn't supported by this provider
					if (empty($config['trait'])) {
						return $carry;
					}

					//* The mode abilities share one Modes trait, each adding its mode to it
					if (isset($config['mode'])) {
						$carry['attributes']['availableModes'][] = $this->google_mode($device, Ability::get_ability_field($ability_id), $config['mode']);
					}

					$carry['traits'][] = $config['trait'];
					$carry['attributes'] = array_merge($carry['attributes'], $config['attributes'] ?? []);

					return $carry;
				}, ['traits' => [], 'attributes' => []]);

				return [
					'id'							=> $device->uuid,
					'type'							=> config("device.types.{$device->type}.{$this->provider}.name"),
					'traits'						=> array_values(array_unique($config['traits'])),
					'attributes'					=> (object) $config['attributes'],
					'willReportState'				=> false,
					'notificationSupportedByAgent'	=> false,
					'roomHint'						=> $room?->name,
					'deviceInfo'					=> [
						'manufacturer'	=> $board->name,
						'hwVersion'		=> $board->hw_version,
						'swVersion'		=> $board->sw_version,
						// 'model'			=> $board->model,
					],
					'name'							=> [
						'name'			=> $device->name,
						'nicknames'		=> [$device->name]
					],
				];
			})
			//
		;

		//* Each scene of the user's homes is one more device, that only turns on
		$scenes = $this->scenes()->load('room')->map(fn(Automation $scene) => [
			'id'							=> $scene->uuid,
			'type'							=> 'action.devices.types.SCENE',
			'traits'						=> ['action.devices.traits.Scene'],
			'attributes'					=> ['sceneReversible' => false],
			'willReportState'				=> false,
			'notificationSupportedByAgent'	=> false,
			'roomHint'						=> $scene->room?->name,
			'name'							=> [
				'name'			=> $scene->name,
				'nicknames'		=> [$scene->name],
			],
		]);

		return $this->response([
			'agentUserId'	=> (string) $user->id,
			"devices"		=> $devices->concat($scenes->values())->values(),
		]);
	}

	/**
	 * Handle the QUERY intent from Google Cloud.
	 *
	 * @param Request $request
	 * @return JsonResponse
	 */
	public function query(Request $request)
	{
		$ids = collect($request->input('inputs.0.payload.devices', []))->pluck('id')->filter();

		$devices = auth_user()->cached_devices()
			->whereIn('uuid', $ids)
			->load('states')
			->mapWithKeys(fn(Device $device) => [
				$device->uuid => $device->board->is_online
					? ['status' => 'SUCCESS'] + $this->device_state($device)
					: ['status' => 'ERROR', 'errorCode' => 'deviceOffline', 'online' => false],
			])
			//
		;

		//* A scene has no state of its own
		$scenes = $this->scenes($ids->diff($devices->keys()))->map(fn() => ['status' => 'SUCCESS', 'online' => true]);

		return $this->response([
			'devices'	=> (object) ($devices->all() + $scenes->all()),
		]);
	}

	/**
	 * Handle the EXECUTE intent from Google Cloud.
	 *
	 * @param Request $request
	 * @return JsonResponse
	 */
	public function execute(Request $request)
	{
		$commands	= collect($request->input('inputs.0.payload.commands', []));
		$ids		= $commands->pluck('devices')->flatten(1)->pluck('id')->filter()->unique();

		$devices = auth_user()->cached_devices()
			->whereIn('uuid', $ids)
			->load('states')
			->keyBy('uuid')
			//
		;

		$scenes = $this->scenes($ids->diff($devices->keys()));

		$results = $commands->flatMap(function ($command) use ($devices, $scenes) {
			return collect($command['devices'] ?? [])->pluck('id')->filter()->map(
				fn($id) => ['ids' => [$id]] + ($scenes->has($id)
					? $this->execute_scene($scenes->get($id), $command['execution'] ?? [])
					: $this->execute_device($devices->get($id), $command['execution'] ?? []))
			);
		});

		return $this->response([
			'commands'	=> $results->values(),
		]);
	}

	/**
	 * Set a scene, when it's asked to
	 *
	 * @param Automation $scene
	 * @param array $executions
	 * @return array
	 */
	private function execute_scene(Automation $scene, array $executions): array
	{
		$activates = collect($executions)->contains(
			fn($execution) => ($execution['command'] ?? null) === 'action.devices.commands.ActivateScene'
				&& !data_get($execution, 'params.deactivate', false)
		);

		//* Scenes aren't reversible: there's nothing to undo them to
		if (!$activates) {
			return ['status' => 'ERROR', 'errorCode' => 'functionNotSupported'];
		}

		//* A board that can't be reached is reported, and doesn't stop the others
		$scene->run_now(auth_user());

		return ['status' => 'SUCCESS'];
	}

	/**
	 * Get the scenes of the user's homes, keyed by uuid
	 *
	 * @param Collection<int, string>|null $uuids only these; all of them when null
	 * @return Collection<string, Automation>
	 */
	private function scenes(?Collection $uuids = null): Collection
	{
		if ($uuids !== null && $uuids->isEmpty()) {
			return collect();
		}

		return Automation::where('is_scene', true)
			->whereIn('home_id', auth_user()->homes()->pluck('homes.id'))
			->when($uuids !== null, fn($query) => $query->whereIn('uuid', $uuids))
			->orderBy('name')
			->get()
			->keyBy('uuid');
	}

	/**
	 * Apply one command's executions to a device
	 *
	 * @param Device|null $device
	 * @param array $executions
	 * @return array
	 */
	private function execute_device(?Device $device, array $executions): array
	{
		if (!$device) {
			return ['status' => 'ERROR', 'errorCode' => 'deviceNotFound'];
		}

		if ($device->is_passive) {
			return ['status' => 'ERROR', 'errorCode' => 'functionNotSupported'];
		}

		//* Translate the provider's commands into the device's own state fields
		$state = [];

		foreach ($executions as $execution) {
			//* One ability takes most commands; SetModes has a part for each mode ability
			$configs = $device->abilities
				->map(fn($ability) => config("device.abilities.{$ability->id}"))
				->filter(fn($config) => ($config['providers'][$this->provider]['command'] ?? null) === ($execution['command'] ?? null));

			if ($configs->isEmpty()) {
				return ['status' => 'ERROR', 'errorCode' => 'functionNotSupported'];
			}

			$taken = false;
			foreach ($configs as $config) {
				$provider	= $config['providers'][$this->provider];
				$value		= data_get($execution, 'params.' . ($provider['param'] ?? $provider['state']));

				//* A color temperature instead of a color: saved as the color it looks like
				if ($value === null && isset($provider['temperature_param'])) {
					$kelvin	= data_get($execution, 'params.' . $provider['temperature_param']);
					$value	= $kelvin === null ? null : $this->kelvin_to_rgb((int) $kelvin);
				}

				if ($value === null) {
					continue;   // nothing in the command for this ability
				}

				//* A mode setting comes by its name
				if (isset($provider['mode'])) {
					$value = $this->setting_id($device, $config['field'], (string) $value);
					if ($value === null) {
						return ['status' => 'ERROR', 'errorCode' => 'functionNotSupported'];
					}
				}

				$state[$config['field']] = $value;
				$taken = true;
			}

			if (!$taken) {
				return ['status' => 'ERROR', 'errorCode' => 'protocolError'];
			}
		}

		//* No channel until the board has announced itself with /iam, and while the board is
		//* offline (power or network lost) nothing would receive the command
		if (!$device->board->channel || !$device->board->is_online) {
			return ['status' => 'ERROR', 'errorCode' => 'deviceOffline'];
		}

		try {
			$device->push_state($state, ChangedBy::google(auth_user()));
		} catch (\Throwable $th) {
			report($th);
			return ['status' => 'ERROR', 'errorCode' => 'transientError'];
		}

		//* push_state already updated the loaded states
		return ['status' => 'SUCCESS', 'states' => $this->device_state($device)];
	}

	/**
	 * Get the device state in the provider's format
	 *
	 * @param Device $device
	 * @return array
	 */
	private function device_state(Device $device): array
	{
		$state	= ['online' => (bool) $device->board->is_online];
		$values	= $device->get_states();

		foreach ($device->abilities as $ability) {
			$config = config("device.abilities.{$ability->id}");

			$field		= $config['field'] ?? null;
			$provider	= $config['providers'][$this->provider] ?? [];
			$key		= $provider['state'] ?? null;

			if (!$key || !$values->has($field)) {
				continue;
			}

			//* A mode setting goes by its name
			$value = isset($provider['mode']) ? $this->setting_name($field, (int) $values->get($field)) : $values->get($field);
			if ($value !== null) {
				data_set($state, $key, $value);
			}
		}

		return $state;
	}

	/**
	 * Describe a mode ability as one mode of Google's Modes trait
	 *
	 * Its settings are the ones the board reported for the device (all of them until it
	 * has), in the order of config/modes.php.
	 *
	 * @param Device $device
	 * @param string $field the mode ability's field, which is also the mode's name
	 * @param array $mode the provider's 'mode' config: synonyms, ordered
	 * @return array
	 */
	private function google_mode(Device $device, string $field, array $mode): array
	{
		$supported = $device->modes[$field] ?? null;

		return [
			'name'			=> $field,
			'name_values'	=> [['name_synonym' => $mode['synonyms'], 'lang' => 'en']],
			'settings'		=> collect(config("modes.{$field}", []))
				->when($supported !== null, fn($labels) => $labels->only($supported))
				->map(fn(string $label) => [
					'setting_name'		=> Str::slug($label, '_'),
					'setting_values'	=> [['setting_synonym' => [Str::lower($label)], 'lang' => 'en']],
				])
				->values()
				->all(),
			'ordered'		=> $mode['ordered'] ?? false,
		];
	}

	/**
	 * Get the name Google knows a mode setting by, e.g. "rainbow_glitter"
	 *
	 * @param string $field
	 * @param int $setting
	 * @return string|null
	 */
	private function setting_name(string $field, int $setting): ?string
	{
		$label = config("modes.{$field}.{$setting}");

		return $label === null ? null : Str::slug($label, '_');
	}

	/**
	 * Get the mode setting Google names, when the device supports it
	 *
	 * @param Device $device
	 * @param string $field
	 * @param string $name e.g. "rainbow_glitter"
	 * @return int|null
	 */
	private function setting_id(Device $device, string $field, string $name): ?int
	{
		$setting	= collect(config("modes.{$field}", []))->search(fn(string $label) => Str::slug($label, '_') === $name);
		$supported	= $device->modes[$field] ?? null;

		if ($setting === false || ($supported !== null && !in_array($setting, $supported))) {
			return null;
		}

		return $setting;
	}

	/**
	 * Get the color a white of the given temperature looks like, as 0xRRGGBB
	 *
	 * Tanner Helland's fit of the blackbody colors, good from 1000 K to 40000 K.
	 *
	 * @param int $kelvin
	 * @return int
	 */
	private function kelvin_to_rgb(int $kelvin): int
	{
		$t		= max(1000, min(40000, $kelvin)) / 100;
		$clamp	= fn(float $value) => (int) round(max(0, min(255, $value)));

		$red	= $t <= 66 ? 255 : 329.698727446 * pow($t - 60, -0.1332047592);
		$green	= $t <= 66
			? 99.4708025861 * log($t) - 161.1195681661
			: 288.1221695283 * pow($t - 60, -0.0755148492);
		$blue	= $t >= 66 ? 255 : ($t <= 19 ? 0 : 138.5177312231 * log($t - 10) - 305.0447927307);

		return ($clamp($red) << 16) | ($clamp($green) << 8) | $clamp($blue);
	}
}
