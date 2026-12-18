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
		//* The phone app's OAuth client, with the id built into the app. Public, as an app on
		//* a phone can keep no secret, and signing in with the device flow, as Expo Go can't
		//* be sent back to the app's own aplink:// links.
		Passport::client()->forceFill([
			'id'			=> config('services.mobile_app.client_id'),
			'name'			=> 'APLink App',
			'secret'		=> null,
			'provider'		=> null,
			'redirect_uris'	=> [],
			'grant_types'	=> ['urn:ietf:params:oauth:grant-type:device_code', 'refresh_token'],
			'revoked'		=> false,
		])->save();
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		Passport::client()->whereKey(config('services.mobile_app.client_id'))->delete();
	}
};
