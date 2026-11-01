<?php

namespace App\Http\Controllers;

use App\Helpers\Consts;
use App\Models\Device;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\Validator;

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
		$devices = $user->devices()
			->with('board.room')
			->with('abilities')
			->get()->map(function (Device $device) {

				$board	= $device->board;
				$room	= $board->room ?? null;

				$config = $device->abilities->pluck('id')->reduce(function ($carry, $ability_id) {
					$config = config("device.abilities.{$ability_id}.providers.{$this->provider}");

					//* Ability isn't supported by this provider
					if (empty($config['trait'])) {
						return $carry;
					}

					$carry['traits'][] = $config['trait'];
					$carry['attributes'] = array_merge($carry['attributes'], $config['attributes'] ?? []);

					return $carry;
				}, ['traits' => [], 'attributes' => []]);

				return [
					'id'							=> $device->uuid,
					'type'							=> config("device.types.{$device->type}.{$this->provider}.name"),
					'traits'						=> $config['traits'],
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

		//
		return $this->response([
			'agentUserId'	=> (string) $user->id,
			"devices"		=> $devices,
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

		$devices = auth_user()->devices()
			->whereIn('devices.uuid', $ids)
			->with('abilities', 'states')
			->get()
			->mapWithKeys(fn(Device $device) => [
				$device->uuid => ['status' => 'SUCCESS'] + $this->device_state($device),
			])
			//
		;

		return $this->response([
			'devices'	=> (object) $devices->all(),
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

		$devices = auth_user()->devices()
			->whereIn('devices.uuid', $ids)
			->with('abilities', 'states', 'board.channel')
			->get()->keyBy('uuid')
			//
		;

		$results = $commands->flatMap(function ($command) use ($devices) {
			return collect($command['devices'] ?? [])->pluck('id')->filter()->map(
				fn($id) => ['ids' => [$id]] + $this->execute_device($devices->get($id), $command['execution'] ?? [])
			);
		});

		return $this->response([
			'commands'	=> $results->values(),
		]);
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
			$config = $device->abilities
				->map(fn($ability) => config("device.abilities.{$ability->id}"))
				->first(fn($config) => ($config['providers'][$this->provider]['command'] ?? null) === ($execution['command'] ?? null));

			if (!$config) {
				return ['status' => 'ERROR', 'errorCode' => 'functionNotSupported'];
			}

			$provider	= $config['providers'][$this->provider];
			$value		= data_get($execution, 'params.' . ($provider['param'] ?? $provider['state']));

			if ($value === null) {
				return ['status' => 'ERROR', 'errorCode' => 'protocolError'];
			}

			$state[$config['field']] = $value;
		}

		//* No channel until the board has announced itself with /iam
		if (!$device->board->channel) {
			return ['status' => 'ERROR', 'errorCode' => 'deviceOffline'];
		}

		try {
			$device->push_state($state);
		} catch (\Throwable $th) {
			report($th);
			return ['status' => 'ERROR', 'errorCode' => 'transientError'];
		}

		return ['status' => 'SUCCESS', 'states' => $this->device_state($device->load('states'))];
	}

	/**
	 * Get the device state in the provider's format
	 *
	 * @param Device $device
	 * @return array
	 */
	private function device_state(Device $device): array
	{
		$state	= ['online' => true];
		$values	= $device->get_states();

		foreach ($device->abilities as $ability) {
			$config = config("device.abilities.{$ability->id}");

			$field	= $config['field'] ?? null;
			$key	= $config['providers'][$this->provider]['state'] ?? null;

			if ($key && $values->has($field)) {
				data_set($state, $key, $values->get($field));
			}
		}

		return $state;
	}
}
