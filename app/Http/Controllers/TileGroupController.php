<?php

namespace App\Http\Controllers;

use App\Events\DataChanged;
use App\Http\Requests\SaveTileGroupRequest;
use App\Http\Resources\TileGroupResource;
use App\Models\{Device, Home, TileGroup};
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\{DB, Gate};

/**
 * The dashboard's groups: named tiles that hold devices and scenes of one room
 */
class TileGroupController extends Controller
{
	/**
	 * Make a group of the given devices and scenes
	 *
	 * It takes the first of their places on the dashboard, and they move into its room: on
	 * its room's grid, it takes the place of the first of them, the one the other was dropped on.
	 *
	 * @param SaveTileGroupRequest $request
	 * @param Home $home
	 * @return JsonResponse
	 */
	public function store(SaveTileGroupRequest $request, Home $home): JsonResponse
	{
		$items = $request->validated('items');

		$group = DB::transaction(function () use ($request, $home, $items) {
			$position = Device::inHome($home)->whereIn('uuid', $items)->min('position');
			$scene_position = $home->scenes()->whereIn('uuid', $items)->min('position');

			$group = $home->groups()->create([
				...$request->changes(),
				'position'	=> collect([$position, $scene_position])->filter(fn($value) => $value !== null)->min(),
				'place'		=> $this->first_place($home, $items[0], $request->validated('room_uuid')),
			]);

			$this->place_items($home, $group, $items);

			return $group;
		});

		broadcast(new DataChanged($home->broadcast_channel()))->toOthers();

		return success([
			'group'	=> TileGroupResource::make($group->setRelation('home', $home)->load('room'))->resolve($request),
		]);
	}

	/**
	 * Rename a group, move it to another room or change what's in it
	 *
	 * @param SaveTileGroupRequest $request
	 * @param Home $home
	 * @param TileGroup $group
	 * @return JsonResponse
	 */
	public function update(SaveTileGroupRequest $request, Home $home, TileGroup $group): JsonResponse
	{
		DB::transaction(function () use ($request, $home, $group) {
			$group->update($request->changes());

			if ($request->has('items')) {
				$this->place_items($home, $group, $request->validated('items'));
			} elseif ($group->wasChanged('room_id')) {
				//* What's in it goes along
				$group->devices()->update(['room_id' => $group->room_id]);
				$group->scenes()->update(['room_id' => $group->room_id]);
				$home->forget_cached_devices();
			}
		});

		broadcast(new DataChanged($home->broadcast_channel()))->toOthers();

		return success([
			'group'	=> TileGroupResource::make($group->setRelation('home', $home)->load('room'))->resolve($request),
		]);
	}

	/**
	 * Delete a group, its devices and scenes stay in its room, among the others
	 *
	 * @param Home $home
	 * @param TileGroup $group
	 * @return JsonResponse
	 */
	public function destroy(Home $home, TileGroup $group): JsonResponse
	{
		Gate::authorize('update', $home);

		$group->delete();

		broadcast(new DataChanged($home->broadcast_channel()))->toOthers();

		return success();
	}

	/**
	 * Get the place of a device or scene, if it's on the grid of the given room, or of what's in no room
	 *
	 * @param Home $home
	 * @param string $uuid
	 * @param ?string $room_uuid
	 * @return ?array
	 */
	private function first_place(Home $home, string $uuid, ?string $room_uuid): ?array
	{
		$place = Device::inHome($home)->where('uuid', $uuid)->value('place') ?? $home->scenes()->where('uuid', $uuid)->value('place');

		return $place && $place['grid'] === $room_uuid ? $place : null;
	}

	/**
	 * Make the given devices and scenes the only ones in the group
	 *
	 * The listed ones move in, and into its room, from wherever they were; the rest leave it
	 * and stay in its room.
	 *
	 * @param Home $home
	 * @param TileGroup $group
	 * @param array<int, string> $uuids
	 * @return void
	 */
	private function place_items(Home $home, TileGroup $group, array $uuids): void
	{
		$joined = ['tile_group_id' => $group->id, 'room_id' => $group->room_id];

		Device::inHome($home)->where('tile_group_id', $group->id)->whereNotIn('uuid', $uuids)->update(['tile_group_id' => null]);
		Device::inHome($home)->whereIn('uuid', $uuids)->update($joined);

		$home->scenes()->where('tile_group_id', $group->id)->whereNotIn('uuid', $uuids)->update(['tile_group_id' => null]);
		$home->scenes()->whereIn('uuid', $uuids)->update($joined);

		//* Mass updates fire no Device events, and a device's room is its roomHint in Google Home
		$home->forget_cached_devices();
	}
}
