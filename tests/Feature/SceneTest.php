<?php

namespace Tests\Feature;

use App\Helpers\Consts;
use App\Models\{Automation, AutomationTimer, Board, BoardChannel, Device, Home, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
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

    private Device $sensor;

    private Device $lamp;

    private Device $fan;

    protected function setUp(): void
    {
        parent::setUp();

        // As on the server: the automations come back from a cache that stores them as text
        config(['cache.default' => 'database']);

        DB::table('abilities')->insertOrIgnore([
            ['id' => Consts::ABILITY_ON_OFF, 'field' => 'on_off'],
            ['id' => Consts::ABILITY_BRIGHTNESS, 'field' => 'brightness'],
            ['id' => Consts::ABILITY_TEMPERATURE, 'field' => 'temperature'],
        ]);

        $this->ann = $this->user('ann@example.com');
        $this->flat = $this->home($this->ann, 'Flat');
        $board = $this->board($this->ann, $this->flat);

        $this->sensor = $this->device($board, 'Thermometer', 1, is_passive: true);
        $this->sensor->abilities()->attach([Consts::ABILITY_TEMPERATURE]);

        $this->lamp = $this->device($board, 'Lamp', 2);
        $this->lamp->abilities()->attach([Consts::ABILITY_ON_OFF, Consts::ABILITY_BRIGHTNESS]);

        $this->fan = $this->device($board, 'Fan', 3);
        $this->fan->abilities()->attach([Consts::ABILITY_ON_OFF]);
    }

    public function test_an_owner_makes_a_scene_on_an_empty_board(): void
    {
        $uuid = $this->actingAs($this->ann)
            ->postJson(route('homes.automations.store', $this->flat), ['name' => 'Movie night', 'is_scene' => true])
            ->assertOk()
            ->assertJsonPath('automation.is_scene', true)
            ->assertJsonPath('automation.blocks', [])
            ->assertJsonPath('automation.room_uuid', null)
            ->json('automation.uuid');

        // An automation stays one, and a scene a scene
        $this->actingAs($this->ann)
            ->patchJson(route('automations.update', $uuid), ['is_scene' => false])
            ->assertJsonValidationErrors('is_scene');

        $this->actingAs($this->ann)
            ->postJson(route('homes.automations.store', $this->flat), ['name' => 'Warm'])
            ->assertOk()
            ->assertJsonPath('automation.is_scene', false)
            ->assertJsonPath('automation.blocks', []);

        // Only owners make them
        $guest = $this->user('guest@example.com');
        $this->flat->users()->attach($guest->id, ['is_owner' => false]);

        $this->actingAs($guest)
            ->postJson(route('homes.automations.store', $this->flat), ['name' => 'Mine', 'is_scene' => true])
            ->assertForbidden();
    }

    public function test_setting_a_scene_runs_its_board_as_the_devices_are(): void
    {
        // The Set State nothing is wired into sets its states each time, the others while their condition holds
        $scene = $this->scene('Evening', [
            $this->block('thermometer', 'device', ['device' => $this->sensor->uuid]),
            $this->block('warm', 'condition', ['operator' => '>', 'value' => 25]),
            $this->block('lamp_dim', 'set_state', ['devices' => [$this->lamp->uuid], 'state' => ['on_off' => true, 'brightness' => 30]]),
            $this->block('fan_on', 'set_state', ['devices' => [$this->fan->uuid], 'state' => ['on_off' => true]]),
            $this->block('fan_off', 'set_state', ['devices' => [$this->fan->uuid], 'state' => ['on_off' => false]]),
        ], [
            ['thermometer', 'temperature', 'warm'],
            ['warm', 'out', 'fan_on'],
            ['warm', 'else', 'fan_off'],
        ]);

        // Anyone in the home sets it; all of the devices are on one board: one message each time
        $guest = $this->user('guest@example.com');
        $this->flat->users()->attach($guest->id, ['is_owner' => false]);

        MQTT::shouldReceive('publish')->twice();

        $this->sensor->save_states(['temperature' => 26]);

        $this->actingAs($guest)
            ->postJson(route('automations.run', $scene))
            ->assertOk();

        $this->assertEquals(['on_off' => true, 'brightness' => 30], $this->lamp->fresh()->get_states()->all());
        $this->assertTrue($this->fan->fresh()->get_states()['on_off']);

        $this->sensor->save_states(['temperature' => 20]);

        $this->actingAs($guest)
            ->postJson(route('automations.run', $scene))
            ->assertOk();

        $this->assertFalse($this->fan->fresh()->get_states()['on_off']);

        // The history says which scene, and its runs who set it
        $this->assertDatabaseHas('device_state_changes', ['device_id' => $this->fan->id, 'via' => 'automation', 'automation_id' => $scene->id]);

        $this->actingAs($this->ann)
            ->getJson(route('devices.history', $this->fan))
            ->assertJsonPath('changes.0.automation.is_scene', true);

        $this->actingAs($this->ann)
            ->getJson(route('automations.runs', $scene))
            ->assertJsonPath('runs.0.cause', 'run_now')
            ->assertJsonPath('runs.0.user.name', 'guest');
    }

    public function test_a_bedtime_scene_dims_the_lights_it_switched_on_until_they_are_dark(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 22:00:00'));
        $this->lamp->save_states(['on_off' => false, 'brightness' => 0]);

        // On at full brightness, then 50 dimmer every 5 seconds till it's 0: the Loop sees the
        // brightness the Set State set, not the lamp as it was, off at 0
        $scene = $this->scene('Bedtime', [
            $this->block('light', 'device', ['device' => $this->lamp->uuid]),
            $this->block('full', 'set_state', ['devices' => [$this->lamp->uuid], 'state' => ['on_off' => true, 'brightness' => 100]]),
            $this->block('fade', 'loop', ['operator' => '=', 'value' => 0, 'amount' => 5, 'unit' => 'seconds']),
            $this->block('dimmer', 'adjust', ['devices' => [$this->lamp->uuid], 'by' => ['brightness' => -50]]),
        ], [
            ['light', 'brightness', 'fade'],
            ['fade', 'do', 'dimmer'],
        ]);

        MQTT::shouldReceive('publish')->twice();

        $this->actingAs($this->ann)
            ->postJson(route('automations.run', $scene))
            ->assertOk();

        $this->assertSame(['brightness' => 50, 'on_off' => true], $this->lamp->fresh()->get_states()->sortKeys()->all());
        $this->assertSame(1, $scene->timers()->count());

        $this->travel(5)->seconds();
        AutomationTimer::go_off_due();
        $this->assertSame(0, $this->lamp->fresh()->get_states()['brightness']);

        // Dark: done
        $this->travel(5)->seconds();
        AutomationTimer::go_off_due();
        $this->assertSame(0, $scene->timers()->count());
    }

    public function test_a_scene_at_work_is_stopped_and_puts_its_devices_back(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 22:00:00'));
        $this->lamp->save_states(['on_off' => false, 'brightness' => 30]);
        $this->fan->save_states(['on_off' => true]);

        $scene = $this->scene('Bedtime', [
            $this->block('light', 'device', ['device' => $this->lamp->uuid]),
            $this->block('full', 'set_state', ['devices' => [$this->lamp->uuid], 'state' => ['on_off' => true, 'brightness' => 100]]),
            $this->block('fade', 'loop', ['operator' => '=', 'value' => 0, 'amount' => 5, 'unit' => 'seconds']),
            $this->block('dimmer', 'adjust', ['devices' => [$this->lamp->uuid], 'by' => ['brightness' => -50]]),
        ], [
            ['light', 'brightness', 'fade'],
            ['fade', 'do', 'dimmer'],
        ]);

        $guest = $this->user('guest@example.com');
        $this->flat->users()->attach($guest->id, ['is_owner' => false]);

        // Set, then set again while at work: what it puts back is from before it was first set
        MQTT::shouldReceive('publish')->times(3);

        $this->actingAs($guest)
            ->postJson(route('automations.run', $scene))
            ->assertOk()
            ->assertJsonStructure(['timers' => ['fade']]);

        $this->actingAs($guest)->postJson(route('automations.run', $scene))->assertOk();

        // Only the states its blocks change are saved: not the fan's
        $this->assertSame([$this->lamp->uuid => ['on_off' => false, 'brightness' => 30]], $scene->fresh()->saved_states);

        $this->actingAs($guest)
            ->postJson(route('automations.stop', $scene))
            ->assertOk();

        $this->assertSame(['brightness' => 30, 'on_off' => false], $this->lamp->fresh()->get_states()->sortKeys()->all());
        $this->assertSame(0, $scene->timers()->count());
        $this->assertNull($scene->fresh()->saved_states);

        $this->assertDatabaseHas('device_state_changes', ['device_id' => $this->lamp->id, 'via' => 'app', 'user_id' => $guest->id]);

        $this->actingAs($this->ann)
            ->getJson(route('automations.runs', $scene))
            ->assertJsonPath('runs.0.cause', 'stopped')
            ->assertJsonPath('runs.0.user.name', 'guest')
            ->assertJsonPath("runs.0.states.{$this->lamp->uuid}.brightness", 30);

        // No longer at work, and an automation isn't stopped
        $this->actingAs($guest)->postJson(route('automations.stop', $scene))->assertStatus(409);

        $automation = $this->flat->automations()->create(['name' => 'Warm']);

        $this->actingAs($this->ann)->postJson(route('automations.stop', $automation))->assertStatus(409);
    }

    public function test_a_scene_never_runs_for_a_change_or_the_clock(): void
    {
        $scene = $this->scene('Warm', [
            $this->block('thermometer', 'device', ['device' => $this->sensor->uuid]),
            $this->block('warm', 'condition', ['operator' => '>', 'value' => 25]),
            $this->block('fan_on', 'set_state', ['devices' => [$this->fan->uuid], 'state' => ['on_off' => true]]),
            $this->block('night', 'between', [
                'from' => ['when' => 'time', 'time' => '22:00', 'offset' => 0],
                'to' => ['when' => 'time', 'time' => '06:00', 'offset' => 0],
                'days' => [1, 2, 3, 4, 5, 6, 7],
            ]),
        ], [
            ['thermometer', 'temperature', 'warm'],
            ['warm', 'out', 'fan_on'],
        ]);

        MQTT::shouldReceive('publish')->never();

        $this->sensor->save_states(['temperature' => 26]);

        $this->assertEmpty($this->fan->fresh()->get_states());

        // Its Between decides only when it's set: no timer for its window
        $this->assertSame(0, AutomationTimer::where('automation_id', $scene->id)->count());

        // Nothing sets it off by the clock, and it has no Start: setting it is what starts it
        $this->actingAs($this->ann)->patchJson(route('automations.update', $scene), [
            'blocks' => [
                $this->block('tick', 'every', ['amount' => 5, 'unit' => 'minutes']),
                $this->block('morning', 'at', ['when' => 'time', 'time' => '07:00', 'offset' => 0, 'days' => [1]]),
                $this->block('start', 'start', []),
            ],
            'wires' => [],
        ])->assertJsonValidationErrors(['blocks.0.type', 'blocks.1.type', 'blocks.2.type']);
    }

    public function test_a_scene_block_sets_a_scene(): void
    {
        $scene = $this->scene('Movie night', [
            $this->block('dim', 'set_state', ['devices' => [$this->lamp->uuid], 'state' => ['on_off' => true, 'brightness' => 30]]),
        ], []);

        $automation = $this->flat->automations()->create(['name' => 'Evening']);

        $this->actingAs($this->ann)->patchJson(route('automations.update', $automation), $this->board_of([
            $this->block('start', 'start', []),
            $this->block('cinema', 'scene', ['scene' => $scene->uuid]),
            $this->block('fan_on', 'set_state', ['devices' => [$this->fan->uuid], 'state' => ['on_off' => true]]),
        ], [
            ['start', 'out', 'cinema'],
            ['cinema', 'out', 'fan_on'],
        ]))->assertOk();

        // The scene's states, then the automation's own
        MQTT::shouldReceive('publish')->twice();

        $this->actingAs($this->ann)
            ->postJson(route('automations.run', $automation))
            ->assertOk();

        $this->assertEquals(['on_off' => true, 'brightness' => 30], $this->lamp->fresh()->get_states()->all());
        $this->assertTrue($this->fan->fresh()->get_states()['on_off']);

        $this->actingAs($this->ann)
            ->getJson(route('automations.runs', $scene))
            ->assertJsonPath('runs.0.cause', 'scene_block')
            ->assertJsonPath('runs.0.user', null);

        // Only a scene of the home, and a scene not itself
        $bob = $this->user('bob@example.com');
        $theirs = $this->home($bob, 'Elsewhere')->automations()->create(['name' => 'Theirs', 'is_scene' => true]);

        foreach ([[$automation, $theirs], [$scene, $scene], [$scene, $automation]] as [$board, $picked]) {
            $this->actingAs($this->ann)
                ->patchJson(route('automations.update', $board), $this->board_of([
                    $this->block('cinema', 'scene', ['scene' => $picked->uuid]),
                ], []))
                ->assertJsonValidationErrors('blocks.0.data.scene');
        }
    }

    public function test_scenes_that_set_each_other_stop(): void
    {
        $first = $this->flat->automations()->create(['name' => 'First', 'is_scene' => true]);
        $second = $this->flat->automations()->create(['name' => 'Second', 'is_scene' => true]);

        $first->update($this->board_of([
            $this->block('other', 'scene', ['scene' => $second->uuid]),
        ], []));

        $second->update($this->board_of([
            $this->block('back', 'scene', ['scene' => $first->uuid]),
            $this->block('lamp_on', 'set_state', ['devices' => [$this->lamp->uuid], 'state' => ['on_off' => true]]),
        ], []));

        MQTT::shouldReceive('publish')->once();

        $this->actingAs($this->ann)
            ->postJson(route('automations.run', $first))
            ->assertOk();

        $this->assertTrue($this->lamp->fresh()->get_states()['on_off']);
    }

    public function test_google_home_lists_a_scene_and_sets_it(): void
    {
        $scene = $this->scene('Movie night', [
            $this->block('dim', 'set_state', ['devices' => [$this->lamp->uuid], 'state' => ['on_off' => true, 'brightness' => 30]]),
        ], []);
        $scene->update(['room_id' => $this->flat->rooms()->create(['name' => 'Living Room'])->id]);

        // An automation isn't a scene
        $this->flat->automations()->create(['name' => 'Warm']);

        Passport::actingAs($this->ann);

        $sync = $this->postJson('/cloud/google', $this->intent('action.devices.SYNC'))
            ->assertOk()
            ->assertJsonFragment([
                'id' => $scene->uuid,
                'type' => 'action.devices.types.SCENE',
                'traits' => ['action.devices.traits.Scene'],
                'attributes' => ['sceneReversible' => false],
                'roomHint' => 'Living Room',
            ]);

        $this->assertCount(1, collect($sync->json('payload.devices'))->where('type', 'action.devices.types.SCENE'));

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
    }

    public function test_saved_scenes_become_scene_boards_that_keep_their_uuid(): void
    {
        // The scenes as they were saved before they had boards
        (require database_path('migrations/2026_12_17_150000_create_scenes_table.php'))->up();

        $uuid = (string) Str::uuid();
        DB::table('scenes')->insert([
            'uuid' => $uuid,
            'home_id' => $this->flat->id,
            'name' => 'Movie night',
            'states' => json_encode([
                $this->lamp->uuid => ['on_off' => false],
                $this->fan->uuid => ['on_off' => false],
                $this->sensor->uuid => ['temperature' => 1],
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        (require database_path('migrations/2026_12_18_120100_move_scenes_to_automations.php'))->up();

        $scene = Automation::where('uuid', $uuid)->firstOrFail();

        $this->assertTrue($scene->is_scene);
        $this->assertSame('Movie night', $scene->name);
        $this->assertSame(['start', 'set_state', 'set_state'], array_column($scene->blocks, 'type'));
        // The devices that share their states share a block
        $this->assertSame([$this->lamp->uuid, $this->fan->uuid], $scene->blocks[1]['data']['devices']);
        $this->assertSame(['start', 'set_state-0'], [$scene->wires[0]['source'], $scene->wires[0]['target']]);

        // Then scenes lose their Start blocks, and the blocks it fired into are set off by setting the scene
        (require database_path('migrations/2026_12_18_130100_remove_start_blocks_from_scenes.php'))->up();

        $scene->refresh();

        $this->assertSame(['set_state', 'set_state'], array_column($scene->blocks, 'type'));
        $this->assertSame([], $scene->wires);

        MQTT::shouldReceive('publish')->once();

        $this->actingAs($this->ann)
            ->postJson(route('automations.run', $scene))
            ->assertOk();

        $this->assertFalse($this->fan->fresh()->get_states()['on_off']);
    }

    public function test_a_scene_is_shown_in_a_room_its_owners_pick(): void
    {
        $scene = $this->scene('Movie night', [], []);
        $automation = $this->flat->automations()->create(['name' => 'Warm']);
        $living = $this->flat->rooms()->create(['name' => 'Living Room']);

        $this->actingAs($this->ann)
            ->patchJson(route('automations.update', $scene), ['room_uuid' => $living->uuid])
            ->assertOk()
            ->assertJsonPath('automation.room_uuid', $living->uuid);

        $this->assertSame($living->id, $scene->fresh()->room_id);

        $this->actingAs($this->ann)
            ->patchJson(route('automations.update', $scene), ['room_uuid' => null])
            ->assertOk()
            ->assertJsonPath('automation.room_uuid', null);

        // Only a scene, and only to a room of its home
        $this->actingAs($this->ann)
            ->patchJson(route('automations.update', $automation), ['room_uuid' => $living->uuid])
            ->assertJsonValidationErrors('room_uuid');

        $elsewhere = $this->home($this->user('bob@example.com'), 'Elsewhere')->rooms()->create(['name' => 'Hall']);

        $this->actingAs($this->ann)
            ->patchJson(route('automations.update', $scene), ['room_uuid' => $elsewhere->uuid])
            ->assertJsonValidationErrors('room_uuid');

        // A room holds scenes as it holds devices
        $kitchen = $this->actingAs($this->ann)
            ->postJson(route('homes.rooms.store', $this->flat), ['name' => 'Kitchen', 'devices' => [$this->fan->uuid], 'scenes' => [$scene->uuid]])
            ->assertOk()
            ->json('room.uuid');

        $this->assertSame($kitchen, $scene->fresh()->room->uuid);

        $this->actingAs($this->ann)
            ->patchJson(route('homes.rooms.update', [$this->flat, $kitchen]), ['name' => 'Kitchen', 'scenes' => [$automation->uuid]])
            ->assertJsonValidationErrors('scenes.0');

        $this->actingAs($this->ann)
            ->getJson(route('init'))
            ->assertJsonFragment(['uuid' => $scene->uuid, 'room_uuid' => $kitchen]);

        // Its room deleted, it's in none
        $this->actingAs($this->ann)
            ->deleteJson(route('homes.rooms.destroy', [$this->flat, $kitchen]))
            ->assertOk();

        $this->assertNull($scene->fresh()->room_id);

        $this->actingAs($this->ann)
            ->patchJson(route('homes.rooms.update', [$this->flat, $living]), ['name' => 'Living Room', 'scenes' => [$scene->uuid]])
            ->assertOk();

        $this->assertSame($living->id, $scene->fresh()->room_id);

        $this->actingAs($this->ann)
            ->patchJson(route('homes.rooms.update', [$this->flat, $living]), ['name' => 'Living Room', 'scenes' => []])
            ->assertOk();

        $this->assertNull($scene->fresh()->room_id);
    }

    public function test_the_dashboard_layout_places_devices_and_scenes(): void
    {
        $scene = $this->scene('Movie night', [], []);
        $place = fn(string $uuid, int $x, int $y, int $w, int $h) => ['uuid' => $uuid, 'grid' => null, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h];

        // On the grid of what's in no room, the lamp big, the scene small and the fan wide, with a hole above it
        $this->actingAs($this->ann)
            ->patchJson(route('homes.layout', $this->flat), ['tiles' => [
                $place($this->lamp->uuid, 0, 0, 2, 2),
                $place($scene->uuid, 3, 0, 1, 1),
                $place($this->fan->uuid, 0, 3, 4, 1),
            ]])
            ->assertOk();

        $this->assertSame(['grid' => null, 'x' => 0, 'y' => 0, 'w' => 2, 'h' => 2], $this->lamp->fresh()->place);
        $this->assertSame(['grid' => null, 'x' => 3, 'y' => 0, 'w' => 1, 'h' => 1], $scene->fresh()->place);

        $this->actingAs($this->ann)
            ->getJson(route('init'))
            ->assertJsonFragment(['uuid' => $scene->uuid, 'place' => ['grid' => null, 'x' => 3, 'y' => 0, 'w' => 1, 'h' => 1]])
            ->assertJsonFragment(['uuid' => $this->fan->uuid, 'place' => ['grid' => null, 'x' => 0, 'y' => 3, 'w' => 4, 'h' => 1]]);

        // Inside the grid, at most four tall
        $this->actingAs($this->ann)
            ->patchJson(route('homes.layout', $this->flat), ['tiles' => [$place($this->lamp->uuid, 3, 0, 2, 2), $place($this->fan->uuid, 0, 0, 1, 5)]])
            ->assertJsonValidationErrors(['tiles.0.w', 'tiles.1.h']);

        // Only the home's devices and scenes, not its automations
        $automation = $this->flat->automations()->create(['name' => 'Warm']);
        $theirs = $this->home($this->user('bob@example.com'), 'Elsewhere')->automations()->create(['name' => 'Theirs', 'is_scene' => true]);

        $this->actingAs($this->ann)
            ->patchJson(route('homes.layout', $this->flat), ['tiles' => [$place($automation->uuid, 0, 0, 2, 2), $place($theirs->uuid, 2, 0, 2, 2)]])
            ->assertJsonValidationErrors(['tiles.0.uuid', 'tiles.1.uuid']);

        // Those who arrange the home set it, for everyone in it
        $guest = $this->user('guest@example.com');
        $this->flat->users()->attach($guest->id, ['is_owner' => false]);

        $this->actingAs($guest)
            ->patchJson(route('homes.layout', $this->flat), ['tiles' => [$place($scene->uuid, 0, 0, 2, 2)]])
            ->assertForbidden();
    }

    public function test_owners_group_devices_and_scenes_on_the_dashboard(): void
    {
        $scene = $this->scene('Movie night', [], []);
        $living = $this->flat->rooms()->create(['name' => 'Living Room']);
        $lamp_place = ['grid' => $living->uuid, 'x' => 2, 'y' => 1, 'w' => 2, 'h' => 1];
        $this->lamp->forceFill(['position' => 3, 'room_id' => $living->id, 'place' => $lamp_place])->save();
        $scene->update(['position' => 1]);

        // Made of a device and a scene: it takes the first of their positions and the place of
        // the one the other was dropped on, and they move to its room
        $group = $this->actingAs($this->ann)
            ->postJson(route('homes.groups.store', $this->flat), ['name' => 'Evening', 'room_uuid' => $living->uuid, 'items' => [$this->lamp->uuid, $scene->uuid]])
            ->assertOk()
            ->assertJsonPath('group.name', 'Evening')
            ->assertJsonPath('group.room_uuid', $living->uuid)
            ->assertJsonPath('group.position', 1)
            ->assertJsonPath('group.place', $lamp_place)
            ->assertJsonPath('group.is_group', true)
            ->json('group.uuid');

        $this->assertSame($living->id, $this->lamp->fresh()->room_id);
        $this->assertSame($living->id, $scene->fresh()->room_id);

        $this->actingAs($this->ann)
            ->getJson(route('init'))
            ->assertJsonFragment(['uuid' => $group, 'name' => 'Evening'])
            ->assertJsonFragment(['uuid' => $this->lamp->uuid, 'group_uuid' => $group])
            ->assertJsonFragment(['uuid' => $scene->uuid, 'room_uuid' => $living->uuid, 'group_uuid' => $group])
            ->assertJsonFragment(['uuid' => $this->fan->uuid, 'group_uuid' => null]);

        // It's moved among the devices and scenes, and what's in it on its own grid
        $this->actingAs($this->ann)
            ->patchJson(route('homes.layout', $this->flat), ['tiles' => [
                ['uuid' => $group, 'grid' => $living->uuid, 'x' => 0, 'y' => 0, 'w' => 4, 'h' => 2],
                ['uuid' => $this->lamp->uuid, 'grid' => $group, 'x' => 0, 'y' => 0, 'w' => 1, 'h' => 1],
            ]])
            ->assertOk();

        $this->assertSame(['grid' => $living->uuid, 'x' => 0, 'y' => 0, 'w' => 4, 'h' => 2], $this->flat->groups()->first()->place);
        $this->assertSame(['grid' => $group, 'x' => 0, 'y' => 0, 'w' => 1, 'h' => 1], $this->lamp->fresh()->place);

        // What's in it changes: the scene leaves and stays in the room, the fan joins and moves in
        $this->actingAs($this->ann)
            ->patchJson(route('homes.groups.update', [$this->flat, $group]), ['name' => 'Lights', 'items' => [$this->lamp->uuid, $this->fan->uuid]])
            ->assertOk()
            ->assertJsonPath('group.name', 'Lights');

        $this->assertNull($scene->fresh()->tile_group_id);
        $this->assertSame($living->id, $scene->fresh()->room_id);
        $this->assertSame($living->id, $this->fan->fresh()->room_id);
        $this->assertNotNull($this->fan->fresh()->tile_group_id);

        // Moved to no room, what's in it goes along
        $this->actingAs($this->ann)
            ->patchJson(route('homes.groups.update', [$this->flat, $group]), ['room_uuid' => null])
            ->assertOk()
            ->assertJsonPath('group.room_uuid', null);

        $this->assertNull($this->lamp->fresh()->room_id);
        $this->assertNull($this->fan->fresh()->room_id);

        // A device moved to another room leaves it; saved in the same room, it stays
        $this->actingAs($this->ann)
            ->patchJson(route('devices.update', $this->lamp), ['room_uuid' => null])
            ->assertOk()
            ->assertJsonPath('device.group_uuid', $group);

        $this->actingAs($this->ann)
            ->patchJson(route('devices.update', $this->lamp), ['room_uuid' => $living->uuid])
            ->assertOk()
            ->assertJsonPath('device.group_uuid', null);

        // So does one the room dialog moves
        $this->actingAs($this->ann)
            ->patchJson(route('homes.rooms.update', [$this->flat, $living]), ['name' => 'Living Room', 'devices' => [$this->lamp->uuid, $this->fan->uuid]])
            ->assertOk();

        $this->assertNull($this->fan->fresh()->tile_group_id);

        // Only the home's devices and scenes, and only by those who arrange it
        $theirs = $this->home($this->user('bob@example.com'), 'Elsewhere')->automations()->create(['name' => 'Theirs', 'is_scene' => true]);

        $this->actingAs($this->ann)
            ->patchJson(route('homes.groups.update', [$this->flat, $group]), ['items' => [$theirs->uuid]])
            ->assertJsonValidationErrors('items.0');

        $this->actingAs($this->ann)
            ->patchJson(route('homes.groups.update', [$this->flat, $group]), ['items' => []])
            ->assertJsonValidationErrors('items');

        $guest = $this->user('guest@example.com');
        $this->flat->users()->attach($guest->id, ['is_owner' => false]);

        $this->actingAs($guest)
            ->patchJson(route('homes.groups.update', [$this->flat, $group]), ['name' => 'Mine'])
            ->assertForbidden();

        $this->actingAs($guest)
            ->deleteJson(route('homes.groups.destroy', [$this->flat, $group]))
            ->assertForbidden();

        // Deleted, what was in it stays where it was
        $this->actingAs($this->ann)
            ->patchJson(route('homes.groups.update', [$this->flat, $group]), ['items' => [$this->fan->uuid, $scene->uuid]])
            ->assertOk();

        $this->actingAs($this->ann)
            ->deleteJson(route('homes.groups.destroy', [$this->flat, $group]))
            ->assertOk();

        $this->assertSame(0, $this->flat->groups()->count());
        $this->assertNull($this->fan->fresh()->tile_group_id);
        $this->assertNull($scene->fresh()->tile_group_id);
        $this->assertNull($scene->fresh()->room_id);
    }

    // A scene of the flat, with its board
    private function scene(string $name, array $blocks, array $wires): Automation
    {
        $scene = $this->flat->automations()->create(['name' => $name, 'is_scene' => true]);

        $this->actingAs($this->ann)->patchJson(route('automations.update', $scene), $this->board_of($blocks, $wires))->assertOk();

        return $scene->fresh();
    }

    private function block(string $id, string $type, array $data): array
    {
        return ['id' => $id, 'type' => $type, 'position' => ['x' => 0, 'y' => 0], 'data' => $data];
    }

    // Wires as [source, its output, target]
    private function board_of(array $blocks, array $wires): array
    {
        return [
            'blocks' => $blocks,
            'wires' => array_map(fn(array $wire) => [
                'id' => implode('-', $wire),
                'source' => $wire[0],
                'sourceHandle' => $wire[1],
                'target' => $wire[2],
                'targetHandle' => 'in',
            ], $wires),
        ];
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

    private function device(Board $board, string $name, int $internal_id, bool $is_passive = false): Device
    {
        return Device::create([
            'uuid' => (string) Str::uuid(),
            'board_id' => $board->id,
            'internal_id' => $internal_id,
            'name' => $name,
            'is_passive' => $is_passive,
            'is_reportable' => true,
            'type' => 1,
        ]);
    }
}
