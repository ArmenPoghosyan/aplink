<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
	/**
	 * Run the migrations.
	 */
	public function up(): void
	{
		//* A board can drive devices in different rooms, so the room belongs to the device
		Schema::table('devices', function (Blueprint $table) {
			$table->foreignId('room_id')->nullable()->after('board_id')->constrained()
				->cascadeOnUpdate()->nullOnDelete()
				//
			;
		});

		DB::table('devices')->update([
			'room_id' => DB::table('boards')->select('room_id')->whereColumn('boards.id', 'devices.board_id'),
		]);

		Schema::table('boards', function (Blueprint $table) {
			$table->dropConstrainedForeignId('room_id');
		});
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		Schema::table('boards', function (Blueprint $table) {
			$table->foreignId('room_id')->nullable()->after('home_id')->constrained()
				->cascadeOnUpdate()->nullOnDelete()
				//
			;
		});

		DB::table('boards')->update([
			'room_id' => DB::table('devices')->select('room_id')->whereColumn('devices.board_id', 'boards.id')->whereNotNull('room_id')->limit(1),
		]);

		Schema::table('devices', function (Blueprint $table) {
			$table->dropConstrainedForeignId('room_id');
		});
	}
};
