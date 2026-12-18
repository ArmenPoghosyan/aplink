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
			//* A scene's: the states its blocks change, as they were before it was set,
			//* to put back when it's stopped while still at work
			$table->json('saved_states')->nullable()->after('snap');
		});
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		Schema::table('automations', function (Blueprint $table) {
			$table->dropColumn('saved_states');
		});
	}
};
