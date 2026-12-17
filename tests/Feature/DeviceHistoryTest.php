<?php

namespace Tests\Feature;

use App\Helpers\Consts;
use App\Models\{Board, BoardChannel, Device, DeviceStateChange, Home, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpMqtt\Client\Facades\MQTT;
use Tests\TestCase;

class DeviceHistoryTest extends TestCase
{
    use RefreshDatabase;

    private User $ann;

    private Home $flat;

    private Device $sensor;

    private Device $lamp;

    protected function setUp(): void
    {
        parent::setUp();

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

    public function test_a_change_in_the_app_is_kept_with_who_made_it_and_only_when_it_changes_something(): void
    {
        MQTT::shouldReceive('publish')->twice();

        $this->actingAs($this->ann)
            ->patchJson(route('devices.state', $this->lamp), ['state' => ['on_off' => true, 'brightness' => 40]])
            ->assertOk();

        $this->travel(1)->minutes();

        // The lamp is on already, so only the brightness changed
        $this->actingAs($this->ann)
            ->patchJson(route('devices.state', $this->lamp), ['state' => ['on_off' => true, 'brightness' => 70]])
            ->assertOk();

        $this->actingAs($this->ann)
            ->getJson(route('devices.history', $this->lamp))
            ->assertOk()
            ->assertJsonCount(3, 'changes')
            ->assertJsonPath('changes.0.field', 'brightness')
            ->assertJsonPath('changes.0.value', 70)
            ->assertJsonPath('changes.0.via', 'app')
            ->assertJsonPath('changes.0.user', ['uuid' => $this->ann->uuid, 'name' => 'ann'])
            ->assertJsonPath('changes.0.automation', null)
            ->assertJsonPath('changes.1.value', 40)
            ->assertJsonPath('changes.2.field', 'on_off')
            ->assertJsonPath('changes.2.value', true)
            ->assertJsonPath('cursor', null);
    }

    public function test_an_automation_s_change_names_it_and_the_readings_that_set_it_off_are_left_out_of_the_list(): void
    {
        MQTT::shouldReceive('publish')->once();

        $automation = $this->flat->automations()->create([
            'name' => 'Warm evening',
            'blocks' => [
                ['id' => 'thermometer', 'type' => 'device', 'position' => ['x' => 0, 'y' => 0], 'data' => ['device' => $this->sensor->uuid]],
                ['id' => 'warm', 'type' => 'condition', 'position' => ['x' => 0, 'y' => 0], 'data' => ['operator' => '>', 'value' => 25]],
                ['id' => 'lamp_on', 'type' => 'set_state', 'position' => ['x' => 0, 'y' => 0], 'data' => ['devices' => [$this->lamp->uuid], 'state' => ['on_off' => true]]],
            ],
            'wires' => [
                ['id' => 'a', 'source' => 'thermometer', 'sourceHandle' => 'temperature', 'target' => 'warm', 'targetHandle' => 'in'],
                ['id' => 'b', 'source' => 'warm', 'sourceHandle' => 'out', 'target' => 'lamp_on', 'targetHandle' => 'in'],
            ],
        ]);

        $this->sensor->save_states(['temperature' => 24]);
        $this->travel(1)->minutes();
        $this->sensor->save_states(['temperature' => 26]);

        $this->actingAs($this->ann)
            ->getJson(route('devices.history', $this->lamp))
            ->assertJsonCount(1, 'changes')
            ->assertJsonPath('changes.0.via', 'automation')
            ->assertJsonPath('changes.0.user', null)
            ->assertJsonPath('changes.0.automation', ['uuid' => $automation->uuid, 'name' => 'Warm evening', 'is_scene' => false]);

        // The readings are kept, for the charts, as the device's own
        $this->assertSame(2, $this->sensor->state_changes()->where('via', 'device')->count());

        $this->actingAs($this->ann)
            ->getJson(route('devices.history', $this->sensor))
            ->assertJsonCount(0, 'changes');
    }

    public function test_a_reading_is_kept_at_most_once_a_minute(): void
    {
        $this->sensor->save_states(['temperature' => 21]);

        $this->travel(5)->seconds();
        $this->sensor->save_states(['temperature' => 21.5]);

        $this->travel(55)->seconds();
        $this->sensor->save_states(['temperature' => 21.5]);

        $this->assertSame([21.0, 21.5], $this->sensor->state_changes()->orderBy('id')->pluck('value')->map(fn($value) => (float) $value)->all());
    }

    public function test_a_readings_chart_averages_each_stretch_and_leaves_out_those_without_readings(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 10:00:00'));
        $this->sensor->save_states(['temperature' => 20]);

        $this->travel(1)->minutes();
        $this->sensor->save_states(['temperature' => 22]);

        // Nothing heard for almost half an hour
        $this->travelTo(Carbon::parse('2026-12-17 10:31:00'));
        $this->sensor->save_states(['temperature' => 25]);

        $this->actingAs($this->ann)
            ->getJson(route('devices.readings', ['device' => $this->sensor, 'field' => 'temperature', 'range' => 'day']))
            ->assertOk()
            ->assertJsonPath('step', 600)
            ->assertJsonPath('points', [
                ['at' => '2026-12-17T10:00:00+00:00', 'value' => 21],
                ['at' => '2026-12-17T10:30:00+00:00', 'value' => 25],
            ])
            ->assertJsonPath('low', 20)
            ->assertJsonPath('high', 25);

        // A setting isn't charted
        $this->actingAs($this->ann)
            ->getJson(route('devices.readings', ['device' => $this->lamp, 'field' => 'brightness', 'range' => 'day']))
            ->assertJsonValidationErrors('field');
    }

    public function test_the_history_comes_a_page_at_a_time(): void
    {
        foreach (range(1, 35) as $minute) {
            $this->travel(1)->minutes();
            $this->lamp->save_states(['brightness' => $minute]);
        }

        $cursor = $this->actingAs($this->ann)
            ->getJson(route('devices.history', $this->lamp))
            ->assertJsonCount(30, 'changes')
            ->assertJsonPath('changes.0.value', 35)
            ->json('cursor');

        $this->actingAs($this->ann)
            ->getJson(route('devices.history', ['device' => $this->lamp, 'cursor' => $cursor]))
            ->assertJsonCount(5, 'changes')
            ->assertJsonPath('changes.4.value', 1)
            ->assertJsonPath('cursor', null);
    }

    public function test_only_the_homes_members_see_it(): void
    {
        $this->actingAs($this->user('bob@example.com'))
            ->getJson(route('devices.history', $this->lamp))
            ->assertForbidden();
    }

    public function test_the_homes_activity_lists_its_devices_changes_newest_first_without_readings(): void
    {
        $this->sensor->save_states(['temperature' => 21]);
        $this->lamp->save_states(['on_off' => true]);

        $this->travel(1)->minutes();
        $this->lamp->save_states(['brightness' => 40]);

        // Another home's device isn't in it
        $bob = $this->user('bob@example.com');
        $heater = $this->device($this->board($bob, $this->home($bob, 'Elsewhere')), 'Heater', 1);
        $heater->save_states(['on_off' => true]);

        $this->actingAs($this->ann)
            ->getJson(route('homes.activity', $this->flat))
            ->assertOk()
            ->assertJsonCount(2, 'changes')
            ->assertJsonPath('changes.0.device', ['uuid' => $this->lamp->uuid, 'name' => 'Lamp'])
            ->assertJsonPath('changes.0.field', 'brightness')
            ->assertJsonPath('changes.0.via', 'device')
            ->assertJsonPath('changes.1.field', 'on_off')
            ->assertJsonPath('cursor', null);

        // Someone outside the home doesn't see it
        $this->actingAs($bob)
            ->getJson(route('homes.activity', $this->flat))
            ->assertForbidden();

        $this->actingAs($this->ann)
            ->get(route('activity.index'))
            ->assertOk();
    }

    public function test_the_history_goes_back_as_far_as_it_is_kept(): void
    {
        $this->lamp->save_states(['brightness' => 10]);

        $this->travel(DeviceStateChange::KEPT_DAYS + 1)->days();
        $this->lamp->save_states(['brightness' => 20]);

        $this->artisan('model:prune', ['--model' => [DeviceStateChange::class]])->assertSuccessful();

        $this->assertSame(['20'], $this->lamp->state_changes()->pluck('value')->all());
    }

    private function user(string $email): User
    {
        $user = User::create(['name' => Str::before($email, '@'), 'email' => $email, 'password' => 'password']);
        $user->markEmailAsVerified();

        // Nothing works until the user has a home
        if ($email !== 'ann@example.com') {
            $this->home($user, 'Elsewhere');
        }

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
