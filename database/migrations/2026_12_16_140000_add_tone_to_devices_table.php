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
			//* The colour family the web interface shows the device in, one of config('device.tones').
			//* None: its type's.
			$table->string('tone', 16)->nullable()->after('position');
		});
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		Schema::table('devices', function (Blueprint $table) {
			$table->dropColumn('tone');
		});
	}
};
