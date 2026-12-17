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
		//* The time of day the automations' At and Between blocks go by is the home's,
		//* and sunrise and sunset are where the home is
		Schema::table('homes', function (Blueprint $table) {
			$table->string('timezone', 64)->default('UTC')->after('name');
			$table->decimal('latitude', 9, 6)->nullable()->after('timezone');
			$table->decimal('longitude', 9, 6)->nullable()->after('latitude');
		});
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		Schema::table('homes', function (Blueprint $table) {
			$table->dropColumn(['timezone', 'latitude', 'longitude']);
		});
	}
};
