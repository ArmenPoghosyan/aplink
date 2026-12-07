<?php

use App\Helpers\Consts;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
	/**
	 * Run the migrations.
	 */
	public function up(): void
	{
		//* /iam only accepts the abilities listed here
		DB::table('abilities')->insertOrIgnore([
			['id' => Consts::ABILITY_TEMPERATURE, 'field' => 'temperature'],
			['id' => Consts::ABILITY_HUMIDITY, 'field' => 'humidity'],
		]);
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		DB::table('abilities')->whereIn('id', [Consts::ABILITY_TEMPERATURE, Consts::ABILITY_HUMIDITY])->delete();
	}
};
