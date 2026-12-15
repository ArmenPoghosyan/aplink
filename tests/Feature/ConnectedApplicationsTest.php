<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Passport\Client;
use Laravel\Passport\Token;
use Tests\TestCase;

class ConnectedApplicationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_application_linked_from_a_consent_screen_is_listed_once(): void
    {
        $user = $this->user();

        // Made with passport:client, so it has no owner, like Google's
        $google = Client::factory()->create([
            'name' => 'Google Smart Home',
            'redirect_uris' => ['https://oauth-redirect.googleusercontent.com/r/aplink'],
        ]);
        $personal = Client::factory()->asPersonalAccessTokenClient()->create();

        // Linked twice, and a personal access token besides
        $this->token($user, $google);
        $this->token($user, $google);
        $this->token($user, $personal);

        $this->actingAs($user)
            ->get('/profile')
            ->assertInertia(fn (Assert $page) => $page
                ->has('connectedApplications', 1)
                ->where('connectedApplications.0.client_name', 'Google Smart Home')
                ->where('connectedApplications.0.host', 'oauth-redirect.googleusercontent.com'));
    }

    public function test_revoking_an_application_revokes_all_of_its_tokens(): void
    {
        $user = $this->user();
        $google = Client::factory()->create();
        $first = $this->token($user, $google);
        $second = $this->token($user, $google);

        $this->actingAs($user)
            ->delete(route('connected-applications.destroy', $second->id))
            ->assertRedirect();

        $this->assertTrue($first->fresh()->revoked);
        $this->assertTrue($second->fresh()->revoked);
    }

    // User has no factory
    private function user(): User
    {
        return User::create(['name' => 'Ann', 'email' => 'ann@example.com', 'password' => 'password']);
    }

    private function token(User $user, Client $client): Token
    {
        return Token::create([
            'id' => Str::random(80),
            'user_id' => $user->getKey(),
            'client_id' => $client->getKey(),
            'scopes' => [],
            'revoked' => false,
            'expires_at' => now()->addYear(),
        ]);
    }
}
