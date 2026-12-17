<?php

namespace App\Http\Controllers;

use App\Events\DataChanged;
use App\Helpers\ChangedBy;
use App\Http\Requests\SaveSceneRequest;
use App\Http\Resources\{DeviceResource, SceneResource};
use App\Models\{Home, Scene};
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\Gate;

class SceneController extends Controller
{
	/**
	 * Save a new scene
	 *
	 * @param SaveSceneRequest $request
	 * @param Home $home
	 * @return JsonResponse
	 */
	public function store(SaveSceneRequest $request, Home $home): JsonResponse
	{
		$scene = $home->scenes()->create($request->validated());

		broadcast(new DataChanged($home->broadcast_channel()))->toOthers();

		return success([
			'scene'	=> SceneResource::make($scene->setRelation('home', $home))->resolve($request),
		]);
	}

	/**
	 * Rename the scene, or change the states it sets
	 *
	 * @param SaveSceneRequest $request
	 * @param Scene $scene
	 * @return JsonResponse
	 */
	public function update(SaveSceneRequest $request, Scene $scene): JsonResponse
	{
		$scene->update($request->validated());

		broadcast(new DataChanged($scene->home->broadcast_channel()))->toOthers();

		return success([
			'scene'	=> SceneResource::make($scene)->resolve($request),
		]);
	}

	/**
	 * Remove a scene
	 *
	 * @param Scene $scene
	 * @return JsonResponse
	 */
	public function destroy(Scene $scene): JsonResponse
	{
		Gate::authorize('update', $scene);

		$scene->delete();

		broadcast(new DataChanged($scene->home->broadcast_channel()))->toOthers();

		return success();
	}

	/**
	 * Set the scene's states on the devices that are online
	 *
	 * @param Request $request
	 * @param Scene $scene
	 * @return JsonResponse
	 */
	public function activate(Request $request, Scene $scene): JsonResponse
	{
		Gate::authorize('activate', $scene);

		try {
			$devices = $scene->activate(ChangedBy::app($request->user()));
		} catch (\Throwable $th) {
			report($th);
			return fail(['message' => "Couldn't reach the devices. Try again."], 503);
		}

		//* save_command already updated the loaded states
		return success([
			'devices'	=> DeviceResource::collection($devices->load('room', 'board.home'))->resolve($request),
		]);
	}
}
