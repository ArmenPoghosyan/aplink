<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Support\Str;

//* The web interface, the MCP server and every request name them by uuid, as
//* boards and devices already are. The numeric ids stay for the foreign keys.
return new class extends Migration
{
	private const TABLES = ['users', 'homes', 'rooms'];

	public function up(): void
	{
		foreach (self::TABLES as $table) {
			Schema::table($table, fn(Blueprint $blueprint) => $blueprint->uuid()->nullable()->after('id'));

			DB::table($table)->select('id')->lazyById()->each(
				fn(object $row) => DB::table($table)->where('id', $row->id)->update(['uuid' => (string) Str::orderedUuid()])
			);

			Schema::table($table, function (Blueprint $blueprint) {
				$blueprint->uuid()->nullable(false)->change();
				$blueprint->unique('uuid');
			});
		}
	}

	public function down(): void
	{
		foreach (self::TABLES as $table) {
			Schema::table($table, function (Blueprint $blueprint) {
				$blueprint->dropUnique(['uuid']);
				$blueprint->dropColumn('uuid');
			});
		}
	}
};
