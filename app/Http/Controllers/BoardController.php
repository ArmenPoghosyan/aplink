<?php

namespace App\Http\Controllers;

use App\Helpers\DeviceCatalog;
use App\Http\Resources\DeviceResource;
use App\Models\{Board, Device};
use Closure;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\Gate;
use Inertia\{Inertia, Response};

class BoardController extends Controller
{
	/**
	 * Show the user's boards, each with its details and devices
	 *
	 * @param Request $request
	 * @return Response
	 */
	public function index(Request $request): Response
	{
		return Inertia::render('Boards/Index', [
			'boards'		=> fn() => $request->user()->boards()
				->with([
					'channel',
					'home:id,name',
					'devices'	=> fn($query) => $query->orderBy('name'),
					'devices.abilities',
					'devices.states',
					'devices.room:id,name',
				])
				->orderBy('name')
				->get()
				->map(fn(Board $board) => [
					'uuid'			=> $board->uuid,
					'name'			=> $board->name,
					'model'			=> $board->board,
					'hw_version'	=> $board->hw_version,
					'sw_version'	=> $board->sw_version,
					'mac_address'	=> $board->mac_address,
					//* As DeviceResource tells it for the board's devices
					'is_online'		=> $board->channel !== null && $board->is_online,
					'last_active'	=> $board->last_active?->toIso8601String(),
					'home'			=> $board->home?->only('id', 'name'),
					'can_manage'	=> $request->user()->can('manage', $board),
					//* DeviceResource reads the board (and its channel) from each device
					'devices'		=> DeviceResource::collection(
						$board->devices->each(fn(Device $device) => $device->setRelation('board', $board))
					)->resolve($request),
				]),
			'device_types'	=> DeviceCatalog::types(),
			'abilities'		=> DeviceCatalog::abilities(),
		]);
	}

	/**
	 * Check that the board is alive
	 *
	 * @param Board $board
	 * @return JsonResponse
	 */
	public function ping(Board $board): JsonResponse
	{
		return $this->command($board, fn() => $board->ping() ? ['message' => "{$board->name} is alive."] : null);
	}

	/**
	 * Get the board's status: its Wi-Fi network and signal, chip temperature and uptime
	 *
	 * @param Board $board
	 * @return JsonResponse
	 */
	public function status(Board $board): JsonResponse
	{
		return $this->command($board, function () use ($board) {
			$status = $board->status();

			return $status === null ? null : ['status' => $status];
		});
	}

	/**
	 * Restart the board
	 *
	 * @param Board $board
	 * @return JsonResponse
	 */
	public function restart(Board $board): JsonResponse
	{
		return $this->command($board, fn() => $board->restart() ? ['message' => "{$board->name} is restarting."] : null);
	}

	/**
	 * Send the board a command, once the user may and the board can take it
	 *
	 * @param Board $board
	 * @param Closure(): (array|null) $command sends it, and gives the response's data; null when the board didn't answer
	 * @return JsonResponse
	 */
	private function command(Board $board, Closure $command): JsonResponse
	{
		Gate::authorize('manage', $board);

		//* No channel until the board has announced itself with /iam
		if (!$board->channel) {
			return fail(['message' => "{$board->name} hasn't connected yet."], 409);
		}

		try {
			$data = $command();
		} catch (\Throwable $th) {
			report($th);
			return fail(['message' => "Couldn't reach {$board->name}. Try again."], 503);
		}

		if ($data === null) {
			return fail(['message' => "{$board->name} didn't answer."], 504);
		}

		return success($data);
	}
}
