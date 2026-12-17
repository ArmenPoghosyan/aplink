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
		//* When an automation's Every block next fires, and when a Sleep block that's
		//* waiting fires on. automations:timers sets them off once they're due.
		Schema::create('automation_timers', function (Blueprint $table) {
			$table->id();
			$table->foreignId('automation_id')->constrained()
				->cascadeOnUpdate()->cascadeOnDelete()
				//
			;

			//* The Every or Sleep block on the automation's board
			$table->string('block_id', 64);
			$table->dateTime('due_at')->index();

			//* One timer a block: a Sleep fired again while it waits starts over
			$table->unique(['automation_id', 'block_id']);
		});
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		Schema::dropIfExists('automation_timers');
	}
};
