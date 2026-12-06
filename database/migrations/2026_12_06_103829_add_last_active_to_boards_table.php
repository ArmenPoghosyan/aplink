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
		Schema::table('boards', function (Blueprint $table) {
			//* Set on every /iam and /alive from the board
			$table->timestamp('last_active')->nullable()->after('is_trusted');
		});
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		Schema::table('boards', function (Blueprint $table) {
			$table->dropColumn('last_active');
		});
	}
};
