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
		//* One row per device field, so states can be written with a single upsert
		Schema::table('device_states', function (Blueprint $table) {
			$table->unique(['device_id', 'field']);
		});
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		//* MySQL may be using the unique index for the foreign key, so drop the key around it
		Schema::table('device_states', function (Blueprint $table) {
			$table->dropForeign(['device_id']);
			$table->dropUnique(['device_id', 'field']);

			$table->foreign('device_id')->references('id')->on('devices')
				->cascadeOnDelete()->cascadeOnUpdate()
				//
			;
		});
	}
};
