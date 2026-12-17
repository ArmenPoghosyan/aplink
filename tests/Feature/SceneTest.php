<?php

namespace Tests\Feature;

use App\Helpers\Consts;
use App\Models\{Board, BoardChannel, Device, Home, Scene, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use PhpMqtt\Client\Facades\MQTT;
use Tests\TestCase;

class SceneTest extends TestCase
{
    use RefreshDatabase;

    private User $ann;

    private Home $flat;

    private Device $lamp;

    private Device $fan;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('abilities')->insertOrIgnore([
            ['id' => Consts::ABILITY_ON_OFF, 'field' => 'on_off'],
            ['id' => Consts::ABILITY_BRIGHTNESS, 'field' => 'brightness'],
        ]);

        $this->ann = $this->user('ann@example.com');
        $this->flat = $this->home($this->ann, 'Flat');
        $board = $this->board($this->ann, $this->flat);

        $this->lamp = $this->device($board, 'Lamp', 1);
        $this->lamp->abilities()->attach([Consts::ABILITY_ON_OFF, Consts::ABILITY_BRIGHTNESS]);

        $this->fan = $this->device($board, 'Fan', 2);
        $this->fan->abilities()->attach([Consts::ABILITY_ON_OFF]);
    }

    public function test_an_owner_saves_a_scene_of_the_homes_devices_and_their_own_states(): void
    {
        $states = [
            $this->lamp->uuid => ['on_off' => true, 'brightness' => 30],
            $this->fan->uuid => ['on_off' => false],
        ];

        $uuid = $this->actingAs($this->ann)
            ->postJson(route('homes.scenes.store', $this->flat), ['name' => 'Movie night', 'states' => $states])
            ->assertOk()
            ->assertJsonPath('scene.name', 'Movie night')
            ->assertJsonPath("scene.states.{$this->lamp->uuid}.brightness", 30)
            ->json('scene.uuid');

        $scene = Scene::where('uuid', $uuid)->first();
        $this->assertSame($states, $scene->states);

        // /init has it for the dashboard
        $this->actingAs($this->ann)
            ->getJson(route('init'))
            ->assertJsonPath('scenes.0.uuid', $uuid)
            ->assertJsonPath('scenes.0.home_uuid', $this->flat->uuid);

        $this->actingAs($this->ann)
            ->patchJson(route('scenes.update', $scene), ['name' => 'Cinema'])
            ->assertOk()
            ->assertJsonPath('scene.name', 'Cinema')
            ->assertJsonPath("scene.states.{$this->fan->uuid}.on_off", false);

        // A field the device lacks, or another home's device, isn't taken
        $this->actingAs($this->ann)
            ->patchJson(route('scenes.update', $scene), ['states' => [$this->fan->uuid => ['brightness' => 10]]])
            ->assertUnprocessable();

        $bob = $this->user('bob@example.com');
        $elsewhere = $this->device($this->board($bob, $this->home($bob, 'Elsewhere')), 'Heater', 1);
        $elsewhere->abilities()->attach([Consts::ABILITY_ON_OFF]);

        $this->actingAs($this->ann)
            ->patchJson(route('scenes.update', $scene), ['states' => [$elsewhere->uuid => ['on_off' => true]]])
            ->assertUnprocessable();

        $this->actingAs($this->ann)
            ->deleteJson(route('scenes.destroy', $scene))
            ->assertOk();

        $this->assertModelMissing($scene);
    }

    public function test_a_guest_sets_a_scene_but_only_owners_change_it(): void
    {
        $scene = $this->movie_night();

        $guest = $this->user('guest@example.com');
        $this->flat->users()->attach($guest->id, ['is_owner' => false]);

        $this->actingAs($guest)
            ->postJson(route('homes.scenes.store', $this->flat), ['name' => 'Mine', 'states' => [$this->fan->uuid => ['on_off' => true]]])
            ->assertForbidden();

        $this->actingAs($guest)
            ->patchJson(route('scenes.update', $scene), ['name' => 'Mine'])
            ->assertForbidden();

        $this->actingAs($guest)
            ->deleteJson(route('scenes.destroy', $scene))
            ->assertForbidden();

        // Both devices are on one board: one message
        MQTT::shouldReceive('publish')->once();

        $this->actingAs($guest)
            ->postJson(route('scenes.activate', $scene))
            ->assertOk()
            ->assertJsonCount(2, 'devices');

        $this->assertEquals(['on_off' => true, 'brightness' => 30], $this->lamp->fresh()->get_states()->all());
        $this->assertFalse($this->fan->fresh()->get_states()['on_off']);

        // The history says who
        $this->assertDatabaseHas('device_state_changes', [
            'device_id' => $this->lamp->id,
            'field' => 'brightness',
            'via' => 'app',
            'user_id' => $guest->id,
        ]);

        // Someone outside the home can't
        $bob = $this->user('bob@example.com');
        $this->home($bob, 'Elsewhere');

        $this->actingAs($bob)
            ->postJson(route('scenes.activate', $scene))
            ->assertForbidden();
    }

    public function test_a_scene_leaves_out_a_board_that_has_not_announced_itself(): void
    {
        $scene = $this->movie_night();
        $this->fan->board->channel()->delete();

        MQTT::shouldReceive('publish')->never();

        $this->actingAs($this->ann)
            ->postJson(route('scenes.activate', $scene))
            ->assertOk()
            ->assertJsonCount(0, 'devices');

        $this->assertEmpty($this->lamp->fresh()->get_states());
    }

    public function test_a_scene_block_sets_the_scene_when_it_is_reached(): void
    {
        $scene = $this->movie_night();
        $automation = $this->flat->automations()->create(['name' => 'Evening']);

        $this->actingAs($this->ann)->patchJson(route('automations.update', $automation), [
            'blocks' => [
                ['id' => 'start', 'type' => 'start', 'position' => ['x' => 0, 'y' => 0], 'data' => []],
                ['id' => 'cinema', 'type' => 'scene', 'position' => ['x' => 0, 'y' => 0], 'data' => ['scene' => $scene->uuid]],
            ],
            'wires' => [
                ['id' => 'start-cinema', 'source' => 'start', 'sourceHandle' => 'out', 'target' => 'cinema', 'targetHandle' => 'in'],
            ],
        ])->assertOk();

        MQTT::shouldReceive('publish')->once();

        $this->actingAs($this->ann)
            ->postJson(route('automations.run', $automation))
            ->assertOk();

        $this->assertEquals(['on_off' => true, 'brightness' => 30], $this->lamp->fresh()->get_states()->all());
        $this->assertDatabaseHas('device_state_changes', ['device_id' => $this->fan->id, 'via' => 'automation', 'automation_id' => $automation->id]);

        // Only a scene of the home
        $bob = $this->user('bob@example.com');
        $other = $this->home($bob, 'Elsewhere')->scenes()->create(['name' => 'Theirs', 'states' => []]);

        $this->actingAs($this->ann)->patchJson(route('automations.update', $automation), [
            'blocks' => [
                ['id' => 'cinema', 'type' => 'scene', 'position' => ['x' => 0, 'y' => 0], 'data' => ['scene' => $other->uuid]],
            ],
            'wires' => [],
        ])->assertJsonValidationErrors('blocks.0.data.scene');
    }

    public function test_google_home_lists_a_scene_and_sets_it(): void
    {
        $scene = $this->movie_night();
        Passport::actingAs($this->ann);

        $this->postJson('/cloud/google', $this->intent('action.devices.SYNC'))
            ->assertOk()
            ->assertJsonFragment([
                'id' => $scene->uuid,
                'type' => 'action.devices.types.SCENE',
                'traits' => ['action.devices.traits.Scene'],
                'attributes' => ['sceneReversible' => false],
            ]);

        $this->postJson('/cloud/google', $this->intent('action.devices.QUERY', ['devices' => [['id' => $scene->uuid]]]))
            ->assertOk()
            ->assertJsonPath("payload.devices.{$scene->uuid}.online", true);

        MQTT::shouldReceive('publish')->once();

        $this->postJson('/cloud/google', $this->intent('action.devices.EXECUTE', ['commands' => [[
            'devices' => [['id' => $scene->uuid]],
            'execution' => [['command' => 'action.devices.commands.ActivateScene', 'params' => ['deactivate' => false]]],
        ]]]))
            ->assertOk()
            ->assertJsonPath('payload.commands.0.ids', [$scene->uuid])
            ->assertJsonPath('payload.commands.0.status', 'SUCCESS');

        $this->assertTrue($this->lamp->fresh()->get_states()['on_off']);
        $this->assertDatabaseHas('device_state_changes', ['device_id' => $this->lamp->id, 'via' => 'google', 'user_id' => $this->ann->id]);
    }

    // Lamp on at 30%, fan off
    private function movie_night(): Scene
    {
        return $this->flat->scenes()->create([
            'name' => 'Movie night',
            'states' => [
                $this->lamp->uuid => ['on_off' => true, 'brightness' => 30],
                $this->fan->uuid => ['on_off' => false],
            ],
        ]);
    }

    private function intent(string $intent, array $payload = []): array
    {
        return [
            'requestId' => (string) Str::uuid(),
            'inputs' => [['intent' => $intent, 'payload' => $payload]],
        ];
    }

    // User has no factory. Verified, as the app's pages need.
    private function user(string $email): User
    {
        $user = User::create(['name' => Str::before($email, '@'), 'email' => $email, 'password' => 'password']);
        $user->markEmailAsVerified();

        return $user;
    }

    private function home(User $owner, string $name): Home
    {
        $home = Home::create(['name' => $name]);
        $home->users()->attach($owner->id, ['is_owner' => true]);

        return $home;
    }

    // Connected, so its devices can be set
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

    private function device(Board $board, string $name, int $internal_id): Device
    {
        return Device::create([
            'uuid' => (string) Str::uuid(),
            'board_id' => $board->id,
            'internal_id' => $internal_id,
            'name' => $name,
            'is_passive' => false,
            'is_reportable' => true,
            'type' => 1,
        ]);
    }
}
