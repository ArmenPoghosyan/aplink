<?php

namespace App\Http\Controllers;

use App\Events\DataChanged;
use App\Http\Requests\SaveRoomRequest;
use App\Http\Resources\RoomResource;
use App\Models\{Device, Home, Room};
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\{DB, Gate};

class RoomController extends Controller
{
	/**
	 * Create a room and move the chosen devices and scenes into it
	 *
	 * @param SaveRoomRequest $request
	 * @param Home $home
	 * @return JsonResponse
	 */
	public function store(SaveRoomRequest $request, Home $home): JsonResponse
	{
		$room = DB::transaction(function () use ($request, $home) {
			$room = $home->rooms()->create($request->safe()->only('name'));

			$this->place_devices($home, $room, $request->validated('devices', []));
			$this->place_scenes($home, $room, $request->validated('scenes', []));

			return $room;
		});

		broadcast(new DataChanged($home->broadcast_channel()))->toOthers();

		return success([
			'room'	=> RoomResource::make($room->setRelation('home', $home))->resolve($request),
		]);
	}

	/**
	 * Rename a room and, when given, change which devices and scenes are in it
	 *
	 * @param SaveRoomRequest $request
	 * @param Home $home
	 * @param Room $room
	 * @return JsonResponse
	 */
	public function update(SaveRoomRequest $request, Home $home, Room $room): JsonResponse
	{
		DB::transaction(function () use ($request, $home, $room) {
			$room->update($request->safe()->only('name'));

			if ($request->has('devices')) {
				$this->place_devices($home, $room, $request->validated('devices', []));
			}

			if ($request->has('scenes')) {
				$this->place_scenes($home, $room, $request->validated('scenes', []));
			}
		});

		broadcast(new DataChanged($home->broadcast_channel()))->toOthers();

		return success([
			'room'	=> RoomResource::make($room->setRelation('home', $home))->resolve($request),
		]);
	}

	/**
	 * Delete a room, its devices and scenes stay in the home without a room
	 *
	 * @param Home $home
	 * @param Room $room
	 * @return JsonResponse
	 */
	public function destroy(Home $home, Room $room): JsonResponse
	{
		Gate::authorize('update', $home);

		$room->delete();

		broadcast(new DataChanged($home->broadcast_channel()))->toOthers();

		return success();
	}

	/**
	 * Make the given devices the only ones in the room
	 *
	 * The listed devices move in from wherever they were, the rest leave the room.
	 * Those that move leave their dashboard group, which stays where it is.
	 *
	 * @param Home $home
	 * @param Room $room
	 * @param array<int, string> $uuids
	 * @return void
	 */
	private function place_devices(Home $home, Room $room, array $uuids): void
	{
		Device::inHome($home)->where('room_id', $room->id)->whereNotIn('uuid', $uuids)->update(['room_id' => null, 'tile_group_id' => null]);
		Device::inHome($home)->whereIn('uuid', $uuids)->where($this->elsewhere($room))->update(['room_id' => $room->id, 'tile_group_id' => null]);

		//* Mass updates fire no Device events
		$home->forget_cached_devices();
	}

	/**
	 * Make the given scenes the only ones in the room
	 *
	 * The listed scenes move in from wherever they were, the rest leave the room.
	 * Those that move leave their dashboard group, which stays where it is.
	 *
	 * @param Home $home
	 * @param Room $room
	 * @param array<int, string> $uuids
	 * @return void
	 */
	private function place_scenes(Home $home, Room $room, array $uuids): void
	{
		$home->scenes()->where('room_id', $room->id)->whereNotIn('uuid', $uuids)->update(['room_id' => null, 'tile_group_id' => null]);
		$home->scenes()->whereIn('uuid', $uuids)->where($this->elsewhere($room))->update(['room_id' => $room->id, 'tile_group_id' => null]);
	}

	/**
	 * Narrow a query to what's in another room, or in none
	 *
	 * @param Room $room
	 * @return \Closure
	 */
	private function elsewhere(Room $room): \Closure
	{
		return fn($query) => $query->whereNull('room_id')->orWhere('room_id', '!=', $room->id);
	}
}
