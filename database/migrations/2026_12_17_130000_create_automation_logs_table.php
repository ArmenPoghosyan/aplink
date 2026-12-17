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
		//* An automation's run history: each run that did something, what set it off and what it set
		Schema::create('automation_logs', function (Blueprint $table) {
			$table->id();
			$table->foreignId('automation_id')->constrained()
				->cascadeOnUpdate()->cascadeOnDelete()
				//
			;

			//* change, timer, saved or run_now: see App\Models\AutomationLog
			$table->string('cause', 16);

			//* A change: the device and its states that set the run off
			$table->foreignId('device_id')->nullable()->constrained()
				->cascadeOnUpdate()->nullOnDelete()
				//
			;
			$table->json('changed')->nullable();

			//* A timer: the Every, Sleep or Loop block whose timer went off
			$table->string('block_id', 64)->nullable();

			//* Run now: the person who ran it
			$table->foreignId('user_id')->nullable()->constrained()
				->cascadeOnUpdate()->nullOnDelete()
				//
			;

			//* What the run did: the blocks that acted, and the states it set, by device uuid
			$table->json('acted');
			$table->json('states')->nullable();

			//* A timer that went off over and over, like a Loop's rounds, is one entry
			$table->unsignedInteger('rounds')->default(1);

			//* From the first round to the last
			$table->timestamps();

			$table->index(['automation_id', 'updated_at']);
		});
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		Schema::dropIfExists('automation_logs');
	}
};
