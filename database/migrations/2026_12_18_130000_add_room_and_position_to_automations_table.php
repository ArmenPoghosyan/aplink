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
		Schema::table('automations', function (Blueprint $table) {
			//* A scene is shown on the dashboard among the devices: in a room, or in none,
			//* where it was dragged to. Automations have neither.
			$table->foreignId('room_id')->nullable()->after('is_scene')->constrained()->nullOnDelete();
			$table->unsignedInteger('position')->nullable()->after('room_id');
		});
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		Schema::table('automations', function (Blueprint $table) {
			$table->dropConstrainedForeignId('room_id');
			$table->dropColumn('position');
		});
	}
};
