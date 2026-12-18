<?php

namespace Tests\Feature;

use App\Models\{Board, Device, Home, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Once;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * The phone app: it signs in with the device flow on the website, then uses the API with its token
 */
class AppApiTest extends TestCase
{
    use RefreshDatabase;

    private User $ann;

    private Home $flat;

    private Device $lamp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ann = User::create(['name' => 'ann', 'email' => 'ann@example.com', 'password' => 'password']);
        $this->ann->markEmailAsVerified();

        $this->flat = Home::create(['name' => 'Flat']);
        $this->flat->users()->attach($this->ann->id, ['is_owner' => true]);

        $board = Board::create([
            'user_id' => $this->ann->id,
            'home_id' => $this->flat->id,
            'uuid' => (string) Str::uuid(),
            'fingerprint' => Str::random(64),
            'mac_address' => '00:00:00:00:00:00',
            'name' => 'Board',
            'board' => 'esp32',
            'hw_version' => '1',
            'sw_version' => '1',
        ]);

        $this->lamp = Device::create([
            'uuid' => (string) Str::uuid(),
            'board_id' => $board->id,
            'internal_id' => 1,
            'name' => 'Lamp',
            'is_passive' => false,
            'is_reportable' => true,
            'type' => 1,
        ]);
    }

    public function test_the_app_signs_in_on_the_website_and_uses_its_token(): void
    {
        $client_id = config('services.mobile_app.client_id');

        // The app asks for a code and opens the website with it
        $codes = $this->postJson('/oauth/device/code', ['client_id' => $client_id, 'scope' => 'app'])
            ->assertOk()
            ->json();

        $this->assertNotEmpty($codes['user_code']);
        $this->assertStringContainsString('/oauth/device', $codes['verification_uri_complete']);

        // Signed in on the website, the user checks the code and approves it
        $this->actingAs($this->ann)
            ->get('/oauth/device?user_code=' . $codes['user_code'])
            ->assertRedirect();

        $auth_token = $this->actingAs($this->ann)
            ->get('/oauth/device/authorize?user_code=' . $codes['user_code'])
            ->assertOk()
            ->viewData('page')['props']['authToken'];

        $this->actingAs($this->ann)
            ->post('/oauth/device/authorize', ['auth_token' => $auth_token])
            ->assertRedirect('/oauth/device');

        // The app's next poll gets its token
        $token = $this->postJson('/oauth/token', [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:device_code',
            'client_id' => $client_id,
            'device_code' => $codes['device_code'],
        ])
            ->assertOk()
            ->json();

        $this->assertNotEmpty($token['refresh_token']);

        // Without the website's session, the token alone opens the API
        $this->app['auth']->forgetGuards();

        $this->withToken($token['access_token'])
            ->getJson('/api/init')
            ->assertOk()
            ->assertJsonPath('current_home_uuid', $this->flat->uuid)
            ->assertJsonFragment(['uuid' => $this->lamp->uuid, 'name' => 'Lamp']);

        // Signed out, it no longer does
        $this->withToken($token['access_token'])->deleteJson('/api/token')->assertOk();

        $this->app['auth']->forgetGuards();

        $this->withToken($token['access_token'])->getJson('/api/init')->assertUnauthorized();
    }

    public function test_a_client_made_with_a_random_id_gets_the_apps_id_back(): void
    {
        $client_id = config('services.mobile_app.client_id');

        // As create_mobile_app_client made it on a server whose config was cached from before the pull
        Passport::client()->whereKey($client_id)->update(['id' => (string) Str::orderedUuid()]);

        $this->postJson('/oauth/device/code', ['client_id' => $client_id, 'scope' => 'app'])
            ->assertUnauthorized()
            ->assertJsonPath('error', 'invalid_client');

        (include database_path('migrations/2026_12_20_130000_fix_mobile_app_client_id.php'))->up();

        // Passport keeps the client it looked up for the rest of the request: the next request looks again
        Once::flush();

        $this->postJson('/oauth/device/code', ['client_id' => $client_id, 'scope' => 'app'])->assertOk();
    }

    public function test_the_app_listens_to_its_homes_with_its_token(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'key',
            'broadcasting.connections.reverb.secret' => 'secret',
            'broadcasting.connections.reverb.app_id' => '1',
        ]);
        // The channels were registered on the null broadcaster the tests run with
        Broadcast::forgetDrivers();
        require base_path('routes/channels.php');

        $subscribe = fn(string $channel) => ['socket_id' => '1234.5678', 'channel_name' => $channel];

        Passport::actingAs($this->ann, ['app']);

        $this->getJson('/api/init')->assertJsonPath('broadcasting.key', 'key');

        $this->postJson('/api/broadcasting/auth', $subscribe("private-users.{$this->ann->uuid}"))
            ->assertOk()
            ->assertJsonStructure(['auth']);

        $this->postJson('/api/broadcasting/auth', $subscribe("private-homes.{$this->flat->uuid}"))
            ->assertOk()
            ->assertJsonStructure(['auth']);
    }

    public function test_the_api_needs_the_app_scope(): void
    {
        $this->getJson('/api/init')->assertUnauthorized();

        // An assistant's MCP token is for the MCP server only
        Passport::actingAs($this->ann, ['mcp:use']);

        $this->getJson('/api/init')->assertForbidden();

        Passport::actingAs($this->ann, ['app']);

        $this->getJson('/api/init')->assertOk();

        // The same requests as the web pages, e.g. a group on the dashboard
        $this->postJson(route('api.homes.groups.store', $this->flat), ['name' => 'Lights', 'room_uuid' => null, 'items' => [$this->lamp->uuid]])
            ->assertOk()
            ->assertJsonPath('group.name', 'Lights');

        $this->assertNotNull($this->lamp->fresh()->tile_group_id);
    }
}
