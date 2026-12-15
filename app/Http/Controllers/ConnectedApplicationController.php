<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Passport\Token;

class ConnectedApplicationController extends Controller
{
    /**
     * Revoke a third-party application's access to the user's account: every
     * token it holds, as one linked more than once holds several.
     */
    public function destroy(Request $request, string $tokenId): RedirectResponse
    {
        $token = Token::where('id', $tokenId)
            ->where('user_id', $request->user()->getKey())
            ->firstOrFail();

        Token::where('user_id', $request->user()->getKey())
            ->where('client_id', $token->client_id)
            ->where('revoked', false)
            ->get()
            ->each(function (Token $token) {
                $token->revoke();
                $token->refreshToken?->revoke();
            });

        return back();
    }
}
