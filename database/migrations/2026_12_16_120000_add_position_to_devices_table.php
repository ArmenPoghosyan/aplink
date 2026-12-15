<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
	/**
	 * Run the migrations.
	 */
	public function up(): void
	{
		Schema::table('devices', function (Blueprint $table) {
			//* Where the device is shown in its home, set by dragging it there. New devices
			//* have none and come after the placed ones, by name.
			$table->unsignedInteger('position')->nullable()->after('room_id');
		});
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		Schema::table('devices', function (Blueprint $table) {
			$table->dropColumn('position');
		});
	}
};
