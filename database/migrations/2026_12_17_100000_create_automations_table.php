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
		Schema::create('automations', function (Blueprint $table) {
			$table->id();
			$table->uuid()->unique();
			$table->foreignId('home_id')->constrained()
				->cascadeOnUpdate()->cascadeOnDelete()
				//
			;

			$table->string('name');
			$table->boolean('is_enabled')->default(true);

			//* The board as it was left: its blocks with their settings and places, the wires
			//* between them, where it was scrolled and zoomed to, and whether blocks snap to the grid
			$table->json('blocks');
			$table->json('wires');
			$table->json('viewport')->nullable();
			$table->boolean('snap')->default(true);

			$table->timestamps();
		});
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		Schema::dropIfExists('automations');
	}
};
