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
		//* A scene is a board too, set by hand: from the dashboard, through Google Home, or
		//* by a Scene block. Nothing else sets it off.
		Schema::table('automations', function (Blueprint $table) {
			$table->boolean('is_scene')->default(false)->after('home_id');
		});
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		Schema::table('automations', function (Blueprint $table) {
			$table->dropColumn('is_scene');
		});
	}
};
