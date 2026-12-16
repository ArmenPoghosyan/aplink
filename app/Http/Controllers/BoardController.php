<?php

namespace App\Http\Controllers;

use App\Models\Board;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\{Inertia, Response};

class BoardController extends Controller
{
	/**
	 * Show the user's boards, each with its details and devices
	 *
	 * The page finds them in the stores /init fills.
	 *
	 * @return Response
	 */
	public function index(): Response
	{
		return Inertia::render('Boards/Index');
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
