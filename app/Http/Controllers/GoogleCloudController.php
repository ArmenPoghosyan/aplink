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
		return success([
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

				$traits = $device->abilities->pluck('id')->map(function ($ability_id) {
					return config("device.abilities.{$ability_id}.providers.{$this->provider}.trait");
				});

				return [
					'id'							=> $device->uuid,
					'type'							=> config("device.types.{$device->type}.{$this->provider}.name"),
					'traits'						=> $traits,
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
			'agentUserId'	=> $user->id,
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
		return success();
	}

	/**
	 * Handle the EXECUTE intent from Google Cloud.
	 *
	 * @param Request $request
	 * @return JsonResponse
	 */
	public function execute(Request $request)
	{
		return success();
	}
}
