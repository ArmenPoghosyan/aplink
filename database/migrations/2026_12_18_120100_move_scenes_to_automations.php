<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
	//* The board's grid, in pixels
	private const GRID = 24;

	/**
	 * Run the migrations.
	 *
	 * Each saved set of states becomes a scene's board: a Start block wired into a Set
	 * State block for each set of states, with the devices that share it. The scene
	 * keeps its uuid, so the Scene blocks that set it and Google Home still find it.
	 */
	public function up(): void
	{
		foreach (DB::table('scenes')->orderBy('id')->get() as $scene) {
			$by_state	= collect(json_decode($scene->states, true) ?: [])
				->map(fn(array $state, string $uuid) => ['uuid' => $uuid, 'state' => $state])
				->groupBy(fn(array $device) => json_encode($device['state']))
				->values();

			$blocks	= [['id' => 'start', 'type' => 'start', 'position' => ['x' => self::GRID, 'y' => self::GRID], 'data' => []]];
			$wires	= [];

			foreach ($by_state as $index => $devices) {
				$id = "set_state-{$index}";

				$blocks[] = [
					'id'		=> $id,
					'type'		=> 'set_state',
					'position'	=> ['x' => self::GRID * 15, 'y' => self::GRID + $index * self::GRID * 10],
					'data'		=> ['devices' => $devices->pluck('uuid')->all(), 'state' => $devices->first()['state']],
				];
				$wires[] = ['id' => "start.out-{$id}", 'source' => 'start', 'sourceHandle' => 'out', 'target' => $id, 'targetHandle' => 'in'];
			}

			DB::table('automations')->insert([
				'uuid'			=> $scene->uuid,
				'home_id'		=> $scene->home_id,
				'is_scene'		=> true,
				'name'			=> $scene->name,
				'is_enabled'	=> true,
				'blocks'		=> json_encode($blocks),
				'wires'			=> json_encode($wires),
				'snap'			=> true,
				'created_at'	=> $scene->created_at,
				'updated_at'	=> $scene->updated_at,
			]);
		}

		Schema::dropIfExists('scenes');
	}

	/**
	 * Reverse the migrations: the scenes' boards stay, as automations
	 */
	public function down(): void
	{
		Schema::create('scenes', function (Blueprint $table) {
			$table->id();
			$table->uuid()->unique();
			$table->foreignId('home_id')->constrained()
				->cascadeOnUpdate()->cascadeOnDelete()
				//
			;

			$table->string('name');
			$table->json('states');

			$table->timestamps();
		});
	}
};
