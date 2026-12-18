<?php

namespace App\Http\Controllers;

use App\Events\DataChanged;
use App\Http\Requests\SaveAutomationRequest;
use App\Http\Resources\{AutomationLogResource, AutomationResource};
use App\Models\{Automation, Home};
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\Gate;
use Inertia\{Inertia, Response};

class AutomationController extends Controller
{
	//* How many runs of an automation's history one request gets
	private const RUNS_PAGE = 30;

	/**
	 * Show the automations of the home on show
	 *
	 * The page finds them in the stores /init fills.
	 *
	 * @return Response
	 */
	public function index(): Response
	{
		return Inertia::render('Automations/Index');
	}

	/**
	 * Show an automation's board to see or change it
	 *
	 * @param Automation $automation
	 * @return Response
	 */
	public function edit(Automation $automation): Response
	{
		Gate::authorize('view', $automation);

		return Inertia::render('Automations/Edit', [
			'uuid'	=> $automation->uuid,
		]);
	}

	/**
	 * Create an automation or a scene, with an empty board
	 *
	 * @param SaveAutomationRequest $request
	 * @param Home $home
	 * @return JsonResponse
	 */
	public function store(SaveAutomationRequest $request, Home $home): JsonResponse
	{
		$automation = $home->automations()->create($request->safe()->only('name', 'is_scene'));

		broadcast(new DataChanged($home->broadcast_channel()))->toOthers();

		return success([
			'automation'	=> AutomationResource::make($automation->setRelation('home', $home))->resolve($request),
		]);
	}

	/**
	 * Rename, switch on or off, save the board as it was left, or move a scene to another room
	 *
	 * @param SaveAutomationRequest $request
	 * @param Automation $automation
	 * @return JsonResponse
	 */
	public function update(SaveAutomationRequest $request, Automation $automation): JsonResponse
	{
		$automation->update($request->changes());

		broadcast(new DataChanged($automation->home->broadcast_channel()))->toOthers();

		return success([
			'automation'	=> AutomationResource::make($automation)->resolve($request),
		]);
	}

	/**
	 * Remove an automation
	 *
	 * @param Automation $automation
	 * @return JsonResponse
	 */
	public function destroy(Automation $automation): JsonResponse
	{
		Gate::authorize('update', $automation);

		$automation->delete();

		broadcast(new DataChanged($automation->home->broadcast_channel()))->toOthers();

		return success();
	}

	/**
	 * Get the automation's run history, the latest first, a page at a time
	 *
	 * @param Request $request with the cursor of the page before, to get the next one
	 * @param Automation $automation
	 * @return JsonResponse
	 */
	public function runs(Request $request, Automation $automation): JsonResponse
	{
		Gate::authorize('view', $automation);

		$page = $automation->logs()
			->with('device:id,uuid,name', 'user:id,uuid,name')
			->orderByDesc('updated_at')
			->orderByDesc('id')
			->cursorPaginate(self::RUNS_PAGE);

		return success([
			'runs'		=> AutomationLogResource::collection($page->items())->resolve($request),
			'cursor'	=> $page->nextCursor()?->encode(),
		]);
	}

	/**
	 * Run the automation by hand, as the devices are now: its Start blocks fire too
	 *
	 * @param Request $request
	 * @param Automation $automation
	 * @return JsonResponse
	 */
	public function run(Request $request, Automation $automation): JsonResponse
	{
		Gate::authorize('run', $automation);

		//* Off, it doesn't run, and its timers don't go off
		if (!$automation->is_enabled) {
			return fail(['message' => "{$automation->name} is off. Turn it on to run it."], 409);
		}

		$automation->run_now($request->user());

		return success([
			//* A scene's Sleeps and Loops that are at work: its Stop shows while there are some
			'timers'	=> $automation->load('timers')->due_times(),
		]);
	}

	/**
	 * Stop a scene that's still at work, and put back the states it changed
	 *
	 * @param Request $request
	 * @param Automation $automation
	 * @return JsonResponse
	 */
	public function stop(Request $request, Automation $automation): JsonResponse
	{
		Gate::authorize('run', $automation);

		if (!$automation->is_scene || !$automation->is_at_work()) {
			return fail(['message' => "{$automation->name} isn't at work, so there's nothing to stop."], 409);
		}

		$automation->stop($request->user());

		return success();
	}
}
