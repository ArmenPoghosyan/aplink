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
		Schema::create('home_users', function (Blueprint $table) {
			$table->foreignId('home_id')->constrained()
				->cascadeOnUpdate()->cascadeOnDelete()
				//
			;

			$table->foreignId('user_id')->constrained()
				->cascadeOnUpdate()->cascadeOnDelete()
				//
			;

			$table->boolean('is_owner')->default(false);
			$table->timestamps();

			$table->unique(['home_id', 'user_id']);
		});
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		Schema::dropIfExists('home_users');
	}
};
