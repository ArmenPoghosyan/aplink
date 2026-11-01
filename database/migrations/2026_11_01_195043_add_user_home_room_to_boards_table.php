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
			$table->foreignId('user_id')->nullable()->after('id')->constrained()
				->cascadeOnUpdate()->nullOnDelete()
				//
			;

			$table->foreignId('home_id')->nullable()->after('user_id')->constrained()
				->cascadeOnUpdate()->nullOnDelete()
				//
			;

			$table->foreignId('room_id')->nullable()->after('home_id')->constrained()
				->cascadeOnUpdate()->nullOnDelete()
				//
			;
		});
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		Schema::table('boards', function (Blueprint $table) {
			$table->dropConstrainedForeignId('room_id');
			$table->dropConstrainedForeignId('home_id');
			$table->dropConstrainedForeignId('user_id');
		});
	}
};
