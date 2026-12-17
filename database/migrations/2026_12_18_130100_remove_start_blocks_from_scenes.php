<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
	/**
	 * Run the migrations.
	 *
	 * Scenes have no Start blocks any more: setting one sets off its blocks that nothing
	 * is wired into. So once a Start block and its wires are gone, the blocks it fired
	 * into act just as before.
	 */
	public function up(): void
	{
		DB::table('automations')->where('is_scene', true)->orderBy('id')->each(function (object $scene) {
			$blocks	= collect(json_decode($scene->blocks, true) ?: []);
			$starts	= $blocks->where('type', 'start')->pluck('id');

			if ($starts->isEmpty()) {
				return;
			}

			$wires	= collect(json_decode($scene->wires, true) ?: [])
				->reject(fn(array $wire) => $starts->contains($wire['source'] ?? null));

			DB::table('automations')->where('id', $scene->id)->update([
				'blocks'	=> json_encode($blocks->reject(fn(array $block) => ($block['type'] ?? null) === 'start')->values()),
				'wires'		=> json_encode($wires->values()),
			]);
		});
	}

	/**
	 * Reverse the migrations: there's nothing to put back, the scenes set the same without them
	 */
	public function down(): void
	{
		//
	}
};
