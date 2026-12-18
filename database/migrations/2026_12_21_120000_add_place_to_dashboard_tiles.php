<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
	//* The dashboard's tiles: devices, scenes and groups
	private const TABLES = ['devices', 'automations', 'tile_groups'];

	/**
	 * Run the migrations.
	 */
	public function up(): void
	{
		//* Where a tile is on the grid it was put on, its room's or its group's, four cells wide:
		//* {"grid": the room's or group's uuid, null for no room, "x": 0-3, "y": row, "w": 1-4, "h": 1-4}.
		//* Null until it's moved or resized, and moot once it's in another room or group: it's then
		//* shown two by two in the first free place
		foreach (self::TABLES as $table) {
			Schema::table($table, function (Blueprint $table) {
				$table->json('place')->nullable()->after('position');
			});
		}
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		foreach (self::TABLES as $table) {
			Schema::table($table, fn(Blueprint $table) => $table->dropColumn('place'));
		}
	}
};
