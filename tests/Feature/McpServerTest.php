<?php

namespace Tests\Feature;

use App\Helpers\Consts;
use App\Mcp\Servers\AplinkServer;
use App\Mcp\Tools\{ControlDevices, GetDeviceStates, ListDevices};
use App\Models\{Board, BoardChannel, Device, Home, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use PhpMqtt\Client\Facades\MQTT;
use Tests\TestCase;

class McpServerTest extends TestCase
{
    use RefreshDatabase;

    private User $ann;

    private Device $lamp;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('abilities')->insertOrIgnore([
            ['id' => Consts::ABILITY_ON_OFF, 'field' => 'on_off'],
            ['id' => Consts::ABILITY_BRIGHTNESS, 'field' => 'brightness'],
        ]);

        $this->ann = $this->user('ann@example.com');
        $this->lamp = $this->device($this->board($this->ann, $this->home($this->ann, 'Flat')), 'Desk lamp');
        $this->lamp->abilities()->attach([Consts::ABILITY_ON_OFF, Consts::ABILITY_BRIGHTNESS]);

        // Someone else's
        $bob = $this->user('bob@example.com');
        $this->device($this->board($bob, $this->home($bob, 'Office')), 'Office fan');
    }

    public function test_it_lists_the_devices_of_the_users_homes_with_their_fields(): void
    {
        AplinkServer::actingAs($this->ann)
            ->tool(ListDevices::class)
            ->assertOk()
            ->assertSee(['Desk lamp', '"home":"Flat"', '"brightness":{"label":"Brightness","type":"integer","min":0,"max":100,"unit":"%"}'])
            ->assertDontSee('Office fan');
    }

    public function test_it_gives_the_state_of_the_asked_devices(): void
    {
        $this->lamp->save_states(['on_off' => true, 'brightness' => 40]);

        AplinkServer::actingAs($this->ann)
            ->tool(GetDeviceStates::class, ['devices' => [$this->lamp->uuid]])
            ->assertOk()
            ->assertSee(['"on_off":true', '"brightness":40']);
    }

    public function test_it_controls_a_device_through_its_board(): void
    {
        MQTT::shouldReceive('publish')->once();

        AplinkServer::actingAs($this->ann)
            ->tool(ControlDevices::class, ['changes' => [['device' => $this->lamp->uuid, 'state' => ['on_off' => true, 'brightness' => 70]]]])
            ->assertOk()
            ->assertSee(['"on_off":true', '"brightness":70']);

        $this->assertSame(70, $this->lamp->fresh()->get_states()['brightness']);

        // The device's history tells it was Ann, through an assistant
        $this->assertDatabaseHas('device_state_changes', [
            'device_id' => $this->lamp->id,
            'field' => 'brightness',
            'value' => '70',
            'via' => 'assistant',
            'user_id' => $this->ann->id,
        ]);
    }

    public function test_it_refuses_a_value_the_device_does_not_take(): void
    {
        MQTT::shouldReceive('publish')->never();

        AplinkServer::actingAs($this->ann)
            ->tool(ControlDevices::class, ['changes' => [['device' => $this->lamp->uuid, 'state' => ['brightness' => 150]]]])
            ->assertHasErrors(['Desk lamp: The state.brightness field must not be greater than 100.']);
    }

    public function test_it_refuses_someone_elses_device(): void
    {
        $fan = Device::where('name', 'Office fan')->first();

        AplinkServer::actingAs($this->ann)
            ->tool(ControlDevices::class, ['changes' => [['device' => $fan->uuid, 'state' => ['on_off' => true]]]])
            ->assertHasErrors(["There is no device with the id {$fan->uuid}. list-devices gives the ids."]);
    }

    public function test_an_assistant_finds_the_oauth_server_and_needs_a_token(): void
    {
        $this->getJson('/.well-known/oauth-protected-resource/mcp')
            ->assertOk()
            ->assertJsonPath('scopes_supported', ['mcp:use']);

        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate');
    }

    public function test_an_assistant_sends_the_user_to_log_in_before_the_consent_screen(): void
    {
        // On the live server the website and the boards share a domain
        config(['app.devices_domain' => parse_url(config('app.url'), PHP_URL_HOST)]);

        $redirect_uri = 'https://oauth-redirect.googleusercontent.com/r/custom-mcp';
        $client_id = $this->postJson('/oauth/register', ['client_name' => 'Gemini', 'redirect_uris' => [$redirect_uri]])
            ->assertCreated()
            ->json('client_id');

        $this->get('/oauth/authorize?' . http_build_query([
            'response_type' => 'code',
            'client_id' => $client_id,
            'redirect_uri' => $redirect_uri,
            'scope' => 'mcp:use',
            'resource' => url('/mcp'),
            'code_challenge' => str_repeat('a', 43),
            'code_challenge_method' => 'S256',
            'state' => 'state',
        ]))->assertRedirect(route('login'));
    }

    public function test_only_a_token_granted_for_mcp_reaches_the_tools(): void
    {
        $list_devices = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'list-devices']];

        Passport::actingAs($this->ann, ['mcp:use']);
        $this->postJson('/mcp', $list_devices)
            ->assertOk()
            ->assertSee('Desk lamp');

        // Like Google Home's
        Passport::actingAs($this->ann, []);
        $this->postJson('/mcp', $list_devices)
            ->assertForbidden();
    }

    // User has no factory
    private function user(string $email): User
    {
        return User::create(['name' => Str::before($email, '@'), 'email' => $email, 'password' => 'password']);
    }

    private function home(User $owner, string $name): Home
    {
        $home = Home::create(['name' => $name]);
        $home->users()->attach($owner->id, ['is_owner' => true]);

        return $home;
    }

    // Connected, so its devices can be controlled
    private function board(User $user, Home $home): Board
    {
        $board = Board::create([
            'user_id' => $user->id,
            'home_id' => $home->id,
            'uuid' => (string) Str::uuid(),
            'fingerprint' => Str::random(64),
            'mac_address' => '00:00:00:00:00:00',
            'name' => 'Board',
            'board' => 'esp32',
            'hw_version' => '1',
            'sw_version' => '1',
        ]);
        $board->forceFill(['is_online' => true])->save();
        BoardChannel::create(['board_id' => $board->id, 'type' => BoardChannel::TYPE_MQTT, 'channel' => Str::random(20)]);

        return $board;
    }

    private function device(Board $board, string $name): Device
    {
        return Device::create([
            'uuid' => (string) Str::uuid(),
            'board_id' => $board->id,
            'internal_id' => 1,
            'name' => $name,
            'is_passive' => false,
            'is_reportable' => true,
            'type' => 1,
        ]);
    }
}
