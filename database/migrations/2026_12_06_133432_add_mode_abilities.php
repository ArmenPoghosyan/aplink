<?php

use App\Helpers\Consts;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
	/**
	 * Run the migrations.
	 */
	public function up(): void
	{
		//* /iam only accepts the abilities listed here
		DB::table('abilities')->insertOrIgnore([
			['id' => Consts::ABILITY_SPEED_MODE, 'field' => 'speed'],
			['id' => Consts::ABILITY_EFFECT_MODE, 'field' => 'effect'],
		]);

		Schema::table('devices', function (Blueprint $table) {
			//* The settings each mode ability supports, as the board reports them: {"effect": [1, 2, ...]}
			$table->json('modes')->nullable();
		});
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		Schema::table('devices', function (Blueprint $table) {
			$table->dropColumn('modes');
		});

		DB::table('abilities')->whereIn('id', [Consts::ABILITY_SPEED_MODE, Consts::ABILITY_EFFECT_MODE])->delete();
	}
};
