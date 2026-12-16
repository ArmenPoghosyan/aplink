<?php

namespace App\Http\Controllers;

use App\Events\DataChanged;
use App\Http\Requests\SaveAutomationRequest;
use App\Http\Resources\AutomationResource;
use App\Models\{Automation, Home};
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\{Inertia, Response};

class AutomationController extends Controller
{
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
	 * Create an automation with an empty board
	 *
	 * @param SaveAutomationRequest $request
	 * @param Home $home
	 * @return JsonResponse
	 */
	public function store(SaveAutomationRequest $request, Home $home): JsonResponse
	{
		$automation = $home->automations()->create($request->safe()->only('name'));

		broadcast(new DataChanged($home->broadcast_channel()))->toOthers();

		return success([
			'automation'	=> AutomationResource::make($automation->setRelation('home', $home))->resolve($request),
		]);
	}

	/**
	 * Rename, switch on or off, or save the board as it was left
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
}
