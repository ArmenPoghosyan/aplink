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
		//* A named group of devices and scenes on the dashboard, shown as one tile among
		//* them that opens to show what's in it
		Schema::create('tile_groups', function (Blueprint $table) {
			$table->id();
			$table->uuid()->unique();
			$table->foreignId('home_id')->constrained()->cascadeOnUpdate()->cascadeOnDelete();
			//* What's in it is in its room. Its room deleted, they're all in none.
			$table->foreignId('room_id')->nullable()->constrained()->nullOnDelete();
			$table->string('name');
			//* Its place among the home's devices and scenes: null until it's dragged
			$table->unsignedInteger('position')->nullable();
			$table->timestamps();
		});

		//* Its group deleted, a device or scene is back among the others
		Schema::table('devices', function (Blueprint $table) {
			$table->foreignId('tile_group_id')->nullable()->after('room_id')->constrained()->nullOnDelete();
		});

		Schema::table('automations', function (Blueprint $table) {
			$table->foreignId('tile_group_id')->nullable()->after('room_id')->constrained()->nullOnDelete();
		});
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		Schema::table('automations', fn(Blueprint $table) => $table->dropConstrainedForeignId('tile_group_id'));
		Schema::table('devices', fn(Blueprint $table) => $table->dropConstrainedForeignId('tile_group_id'));
		Schema::dropIfExists('tile_groups');
	}
};
