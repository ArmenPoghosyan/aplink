<?php

namespace Tests\Feature;

use App\Helpers\Consts;
use App\Models\{Automation, Board, BoardChannel, Device, Home, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpMqtt\Client\Facades\MQTT;
use Tests\TestCase;

class AutomationTest extends TestCase
{
    use RefreshDatabase;

    private User $ann;

    private Home $flat;

    private Device $sensor;

    private Device $lamp;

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
    }

    public function test_an_owner_creates_an_automation_and_saves_its_board_as_it_was_left(): void
    {
        $uuid = $this->actingAs($this->ann)
            ->postJson(route('homes.automations.store', $this->flat), ['name' => 'Warm evening'])
            ->assertOk()
            ->assertJsonPath('automation.name', 'Warm evening')
            ->assertJsonPath('automation.is_enabled', true)
            ->assertJsonPath('automation.blocks', [])
            ->json('automation.uuid');

        $board = [...$this->warm_board(), 'viewport' => ['x' => -120, 'y' => 40, 'zoom' => 0.8], 'snap' => false];

        $this->actingAs($this->ann)
            ->patchJson(route('automations.update', $uuid), $board)
            ->assertOk()
            ->assertJsonPath('automation.wires', $board['wires'])
            ->assertJsonPath('automation.viewport', $board['viewport'])
            ->assertJsonPath('automation.snap', false)
            ->assertJsonPath('automation.blocks.2.data.state', ['on_off' => true, 'brightness' => 60]);

        $this->actingAs($this->ann)
            ->getJson(route('init'))
            ->assertJsonPath('automations.0.uuid', $uuid)
            ->assertJsonPath('automations.0.home_uuid', $this->flat->uuid)
            ->assertJsonCount(3, 'automations.0.blocks');
    }

    public function test_an_owner_switches_an_automation_off_and_on_without_sending_its_board(): void
    {
        $automation = $this->flat->automations()->create(['name' => 'Warm evening', ...$this->warm_board()]);

        $this->actingAs($this->ann)
            ->patchJson(route('automations.update', $automation), ['is_enabled' => false])
            ->assertOk()
            ->assertJsonPath('automation.is_enabled', false)
            ->assertJsonCount(3, 'automation.blocks');

        $this->actingAs($this->ann)
            ->patchJson(route('automations.update', $automation), ['is_enabled' => true])
            ->assertOk()
            ->assertJsonPath('automation.is_enabled', true);
    }

    public function test_a_group_outlines_blocks_and_changes_nothing_they_do(): void
    {
        $automation = $this->flat->automations()->create(['name' => 'Warm evening']);

        $board = $this->warm_board();
        $board['blocks'][] = $this->block('evening', 'group', [
            'title'			=> 'In the evening',
            'description'	=> "When it's warm, the lamp comes on",
            'width'			=> 480,
            'height'		=> 312,
        ]);

        $this->actingAs($this->ann)
            ->patchJson(route('automations.update', $automation), $board)
            ->assertOk()
            ->assertJsonPath('automation.blocks.3.data.title', 'In the evening')
            ->assertJsonPath('automation.blocks.3.data.width', 480);

        $board['blocks'][3]['data']['width'] = 40;

        $this->actingAs($this->ann)
            ->patchJson(route('automations.update', $automation), $board)
            ->assertJsonValidationErrors('blocks.3.data.width');

        MQTT::shouldReceive('publish')->once();

        $this->sensor->save_states(['temperature' => 24]);
        $this->sensor->save_states(['temperature' => 26]);
        $this->assertTrue($this->lamp->fresh()->get_states()['on_off']);
    }

    public function test_a_guest_sees_the_automations_but_cannot_change_them(): void
    {
        $bob = $this->user('bob@example.com');
        $this->flat->users()->attach($bob->id, ['is_owner' => false]);
        $automation = $this->flat->automations()->create(['name' => 'Warm evening']);

        $this->actingAs($bob)->get(route('automations.edit', $automation))->assertOk();
        $this->actingAs($bob)->postJson(route('homes.automations.store', $this->flat), ['name' => 'Mine'])->assertForbidden();
        $this->actingAs($bob)->patchJson(route('automations.update', $automation), ['is_enabled' => false])->assertForbidden();
        $this->actingAs($bob)->deleteJson(route('automations.destroy', $automation))->assertForbidden();

        $this->assertTrue($automation->fresh()->is_enabled);
    }

    public function test_a_block_cannot_use_another_homes_device_or_a_state_the_device_lacks(): void
    {
        $bob = $this->user('bob@example.com');
        $fan = $this->device($this->board($bob, $this->home($bob, 'Office')), 'Fan', 1);
        $automation = $this->flat->automations()->create(['name' => 'Warm evening']);

        $board = $this->warm_board();
        $board['blocks'][2]['data']['device'] = $fan->uuid;

        $this->actingAs($this->ann)
            ->patchJson(route('automations.update', $automation), $board)
            ->assertJsonValidationErrors('blocks.2.data.device');

        $board = $this->warm_board();
        $board['blocks'][2]['data']['state'] = ['temperature' => 20];

        $this->actingAs($this->ann)
            ->patchJson(route('automations.update', $automation), $board)
            ->assertJsonValidationErrors('blocks.2.data.state');
    }

    public function test_it_sets_the_states_the_moment_the_condition_turns_true(): void
    {
        $this->flat->automations()->create(['name' => 'Warm evening', ...$this->warm_board()]);

        MQTT::shouldReceive('publish')->twice();

        $this->sensor->save_states(['temperature' => 24]);
        $this->assertSame([], $this->lamp->fresh()->get_states()->all());

        $this->sensor->save_states(['temperature' => 26]);
        $this->assertSame(['brightness' => 60, 'on_off' => true], $this->lamp->fresh()->get_states()->sortKeys()->all());

        // Still warm: the lamp switched off by hand stays off
        $this->lamp->save_states(['on_off' => false]);
        $this->sensor->save_states(['temperature' => 27]);
        $this->assertFalse($this->lamp->fresh()->get_states()['on_off']);

        // Cooler, then warm again
        $this->sensor->save_states(['temperature' => 23]);
        $this->sensor->save_states(['temperature' => 26]);
        $this->assertTrue($this->lamp->fresh()->get_states()['on_off']);
    }

    public function test_the_else_output_runs_the_moment_the_condition_turns_false(): void
    {
        $board = $this->warm_board();
        $board['blocks'][] = $this->block('lamp_off', 'set_state', ['device' => $this->lamp->uuid, 'state' => ['on_off' => false]]);
        $board['wires'][] = ['id' => 'warm-else-lamp_off', 'source' => 'warm', 'sourceHandle' => 'else', 'target' => 'lamp_off', 'targetHandle' => 'in'];
        $this->flat->automations()->create(['name' => 'Warm evening', ...$board]);

        MQTT::shouldReceive('publish')->twice();

        // Not known before: nothing turned false
        $this->sensor->save_states(['temperature' => 24]);
        $this->assertSame([], $this->lamp->fresh()->get_states()->all());

        $this->sensor->save_states(['temperature' => 26]);
        $this->assertTrue($this->lamp->fresh()->get_states()['on_off']);

        $this->sensor->save_states(['temperature' => 23]);
        $this->assertFalse($this->lamp->fresh()->get_states()['on_off']);

        // Still cool
        $this->sensor->save_states(['temperature' => 22]);
    }

    public function test_a_switched_off_automation_does_nothing(): void
    {
        $this->flat->automations()->create(['name' => 'Warm evening', 'is_enabled' => false, ...$this->warm_board()]);

        MQTT::shouldReceive('publish')->never();

        $this->sensor->save_states(['temperature' => 26]);
    }

    public function test_automations_that_keep_setting_each_other_off_stop(): void
    {
        // Lamp on → switch it off; lamp off → switch it on
        $this->flat->automations()->create(['name' => 'Blinker', ...$this->board_of([
            $this->block('lamp', 'device', ['device' => $this->lamp->uuid]),
            $this->block('is_on', 'condition', ['operator' => '=', 'value' => true]),
            $this->block('is_off', 'condition', ['operator' => '=', 'value' => false]),
            $this->block('switch_off', 'set_state', ['device' => $this->lamp->uuid, 'state' => ['on_off' => false]]),
            $this->block('switch_on', 'set_state', ['device' => $this->lamp->uuid, 'state' => ['on_off' => true]]),
        ], [
            ['lamp', 'on_off', 'is_on'],
            ['lamp', 'on_off', 'is_off'],
            ['is_on', 'out', 'switch_off'],
            ['is_off', 'out', 'switch_on'],
        ])]);

        MQTT::shouldReceive('publish')->times(Automation::MAX_DEPTH);

        $this->lamp->save_states(['on_off' => true]);
    }

    // Thermometer above 25 → lamp on at 60%
    private function warm_board(): array
    {
        return $this->board_of([
            $this->block('thermometer', 'device', ['device' => $this->sensor->uuid]),
            $this->block('warm', 'condition', ['operator' => '>', 'value' => 25]),
            $this->block('lamp_on', 'set_state', ['device' => $this->lamp->uuid, 'state' => ['on_off' => true, 'brightness' => 60]]),
        ], [
            ['thermometer', 'temperature', 'warm'],
            ['warm', 'out', 'lamp_on'],
        ]);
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
