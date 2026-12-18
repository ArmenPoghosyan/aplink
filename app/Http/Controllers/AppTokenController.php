<?php

namespace App\Http\Controllers;

use Illuminate\Http\{JsonResponse, Request};
use Laravel\Passport\Passport;

/**
 * The phone app's token
 */
class AppTokenController extends Controller
{
	/**
	 * Sign the app out: its token and the refresh token that renews it stop working
	 *
	 * @param Request $request
	 * @return JsonResponse
	 */
	public function destroy(Request $request): JsonResponse
	{
		$token = $request->user()->token();

		$token->revoke();
		Passport::refreshToken()->where('access_token_id', $token->id)->update(['revoked' => true]);

		return success();
	}
}
