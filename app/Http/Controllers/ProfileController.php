<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Passport\Token;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): Response
    {
        // The applications the user let in from a consent screen, like Google Home, each
        // once however many times it was linked. Passport counts every client without an
        // owner as first party, Google's too, so its grant type is what tells them apart.
        $connectedApplications = Token::query()
            ->where('user_id', $request->user()->getKey())
            ->where('revoked', false)
            ->with('client')
            ->latest()
            ->get()
            ->filter(fn (Token $token) => $token->client
                && ! $token->client->revoked
                && $token->client->hasGrantType('authorization_code'))
            ->unique('client_id')
            ->map(fn (Token $token) => [
                'token_id' => $token->id,
                'client_name' => $token->client->name,
                // Where it takes people back to after they let it in, which tells known apps apart
                'host' => parse_url($token->client->redirect_uris[0] ?? '', PHP_URL_HOST),
                'scopes' => $token->scopes,
                'created_at' => $token->created_at,
            ])
            ->values();

        return Inertia::render('Profile/Edit', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => session('status'),
            'connectedApplications' => $connectedApplications,
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return Redirect::route('profile.edit');
    }
}
