<?php

use Illuminate\Database\Migrations\Migration;
use Laravel\Passport\Passport;

return new class extends Migration
{
	/**
	 * Run the migrations.
	 */
	public function up(): void
	{
		//* The phone app signs in with this client id, built into the app (src/config.js).
		//* create_mobile_app_client took it from the config, so on a server whose config was
		//* still cached from before the pull, the client got a random id and the app's sign-in
		//* failed with "invalid_client". This gives that client the app's id.
		$id = '47a8e369-1084-4740-8fbc-ebac32daa358';

		if (Passport::client()->whereKey($id)->exists()) {
			return;
		}

		Passport::client()->where('name', 'APLink App')->whereNull('secret')->update(['id' => $id]);
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		//* Nothing to undo: the client keeps the app's id
	}
};
