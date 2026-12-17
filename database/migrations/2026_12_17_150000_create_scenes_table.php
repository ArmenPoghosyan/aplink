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
		//* A home's saved set of states, set all at once: {"<device uuid>": {"on_off": true, ...}, ...}
		Schema::create('scenes', function (Blueprint $table) {
			$table->id();
			$table->uuid()->unique();
			$table->foreignId('home_id')->constrained()
				->cascadeOnUpdate()->cascadeOnDelete()
				//
			;

			$table->string('name');
			$table->json('states');

			$table->timestamps();
		});
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		Schema::dropIfExists('scenes');
	}
};
