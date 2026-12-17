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
		//* A device's history: each change of its state, when it was made and who made it.
		//* Readings (a temperature) are kept as samples, at most one a minute, for the charts.
		Schema::create('device_state_changes', function (Blueprint $table) {
			$table->id();
			$table->foreignId('device_id')->constrained()
				->cascadeOnUpdate()->cascadeOnDelete()
				//
			;

			$table->string('field');
			$table->string('value');

			//* app, google, assistant, automation or device: see App\Helpers\ChangedBy
			$table->string('via', 16);

			//* The person behind a change from the app, Google Home or an assistant
			$table->foreignId('user_id')->nullable()->constrained()
				->cascadeOnUpdate()->nullOnDelete()
				//
			;

			//* The automation behind a change it made
			$table->foreignId('automation_id')->nullable()->constrained()
				->cascadeOnUpdate()->nullOnDelete()
				//
			;

			$table->dateTime('created_at');

			//* The newest changes of a device first, and a field's readings over a day for a chart
			$table->index(['device_id', 'created_at']);
			$table->index(['device_id', 'field', 'created_at']);
		});
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		Schema::dropIfExists('device_state_changes');
	}
};
