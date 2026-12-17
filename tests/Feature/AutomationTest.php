<?php

namespace Tests\Feature;

use App\Events\AutomationRan;
use App\Helpers\Consts;
use App\Models\{Automation, AutomationTimer, Board, BoardChannel, Device, Home, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{DB, Event};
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

    public function test_an_and_fires_the_moment_all_wired_into_it_turns_true(): void
    {
        $fan = $this->fan();

        // Warm and the lamp not bright: what's wired from Else counts as the opposite
        $this->flat->automations()->create(['name' => 'Stuffy', ...$this->board_of([
            $this->block('thermometer', 'device', ['device' => $this->sensor->uuid]),
            $this->block('lamp', 'device', ['device' => $this->lamp->uuid]),
            $this->block('warm', 'condition', ['operator' => '>', 'value' => 25]),
            $this->block('bright', 'condition', ['operator' => '>', 'value' => 50]),
            $this->block('both', 'and', []),
            $this->block('fan_on', 'set_state', ['device' => $fan->uuid, 'state' => ['on_off' => true]]),
        ], [
            ['thermometer', 'temperature', 'warm'],
            ['lamp', 'brightness', 'bright'],
            ['warm', 'out', 'both'],
            ['bright', 'else', 'both'],
            ['both', 'out', 'fan_on'],
        ])]);

        MQTT::shouldReceive('publish')->twice();

        $this->sensor->save_states(['temperature' => 26]);
        $this->assertTrue($fan->fresh()->get_states()['on_off']);

        $fan->save_states(['on_off' => false]);
        $this->lamp->save_states(['brightness' => 80]);
        $this->assertFalse($fan->fresh()->get_states()['on_off']);

        $this->lamp->save_states(['brightness' => 20]);
        $this->assertTrue($fan->fresh()->get_states()['on_off']);
    }

    public function test_an_or_fires_the_moment_any_wired_into_it_turns_true(): void
    {
        $fan = $this->fan();

        $this->flat->automations()->create(['name' => 'Warm or bright', ...$this->board_of([
            $this->block('thermometer', 'device', ['device' => $this->sensor->uuid]),
            $this->block('lamp', 'device', ['device' => $this->lamp->uuid]),
            $this->block('warm', 'condition', ['operator' => '>', 'value' => 25]),
            $this->block('bright', 'condition', ['operator' => '>', 'value' => 50]),
            $this->block('either', 'or', []),
            $this->block('fan_on', 'set_state', ['device' => $fan->uuid, 'state' => ['on_off' => true]]),
        ], [
            ['thermometer', 'temperature', 'warm'],
            ['lamp', 'brightness', 'bright'],
            ['warm', 'out', 'either'],
            ['bright', 'out', 'either'],
            ['either', 'out', 'fan_on'],
        ])]);

        MQTT::shouldReceive('publish')->once();

        $this->sensor->save_states(['temperature' => 24]);
        $this->lamp->save_states(['brightness' => 80]);
        $this->assertTrue($fan->fresh()->get_states()['on_off']);

        // Still true
        $this->sensor->save_states(['temperature' => 26]);
    }

    public function test_a_condition_after_another_ones_else_compares_the_state_passed_along(): void
    {
        // Warmer than 22: the lamp on. Else, colder than 16: the lamp off.
        $this->flat->automations()->create(['name' => 'Keep it mild', ...$this->board_of([
            $this->block('thermometer', 'device', ['device' => $this->sensor->uuid]),
            $this->block('hot', 'condition', ['operator' => '>', 'value' => 22]),
            $this->block('cold', 'condition', ['operator' => '<', 'value' => 16]),
            $this->block('lamp_on', 'set_state', ['device' => $this->lamp->uuid, 'state' => ['on_off' => true]]),
            $this->block('lamp_off', 'set_state', ['device' => $this->lamp->uuid, 'state' => ['on_off' => false]]),
        ], [
            ['thermometer', 'temperature', 'hot'],
            ['hot', 'out', 'lamp_on'],
            ['hot', 'else', 'cold'],
            ['cold', 'out', 'lamp_off'],
        ])]);

        MQTT::shouldReceive('publish')->times(3);

        $this->sensor->save_states(['temperature' => 23]);
        $this->assertTrue($this->lamp->fresh()->get_states()['on_off']);

        // Neither: the lamp stays as it is
        $this->sensor->save_states(['temperature' => 20]);
        $this->assertTrue($this->lamp->fresh()->get_states()['on_off']);

        $this->sensor->save_states(['temperature' => 15]);
        $this->assertFalse($this->lamp->fresh()->get_states()['on_off']);

        // Still cold
        $this->sensor->save_states(['temperature' => 14]);

        $this->sensor->save_states(['temperature' => 18]);
        $this->sensor->save_states(['temperature' => 23]);
        $this->assertTrue($this->lamp->fresh()->get_states()['on_off']);
    }

    public function test_a_not_is_on_while_what_is_wired_into_it_is_off(): void
    {
        $fan = $this->fan();

        // The lamp off: the fan on
        $this->flat->automations()->create(['name' => 'Fan when dark', ...$this->board_of([
            $this->block('lamp', 'device', ['device' => $this->lamp->uuid]),
            $this->block('dark', 'not', []),
            $this->block('fan_on', 'set_state', ['device' => $fan->uuid, 'state' => ['on_off' => true]]),
        ], [
            ['lamp', 'on_off', 'dark'],
            ['dark', 'out', 'fan_on'],
        ])]);

        MQTT::shouldReceive('publish')->once();

        $this->lamp->save_states(['on_off' => true]);
        $this->assertSame([], $fan->fresh()->get_states()->all());

        $this->lamp->save_states(['on_off' => false]);
        $this->assertTrue($fan->fresh()->get_states()['on_off']);
    }

    public function test_a_switch_turns_on_its_first_case_that_holds_or_default(): void
    {
        $this->flat->automations()->create(['name' => 'Lamp by warmth', ...$this->board_of([
            $this->block('thermometer', 'device', ['device' => $this->sensor->uuid]),
            $this->block('warmth', 'switch', ['cases' => [
                ['id' => 'cold', 'operator' => '<', 'value' => 16],
                ['id' => 'hot', 'operator' => '>', 'value' => 25],
            ]]),
            $this->block('bright', 'set_state', ['device' => $this->lamp->uuid, 'state' => ['brightness' => 100]]),
            $this->block('dim', 'set_state', ['device' => $this->lamp->uuid, 'state' => ['brightness' => 10]]),
            $this->block('mild', 'set_state', ['device' => $this->lamp->uuid, 'state' => ['brightness' => 50]]),
        ], [
            ['thermometer', 'temperature', 'warmth'],
            ['warmth', 'cold', 'bright'],
            ['warmth', 'hot', 'dim'],
            ['warmth', 'default', 'mild'],
        ])]);

        MQTT::shouldReceive('publish')->times(3);

        $this->sensor->save_states(['temperature' => 10]);
        $this->assertSame(100, $this->lamp->fresh()->get_states()['brightness']);

        $this->sensor->save_states(['temperature' => 20]);
        $this->assertSame(50, $this->lamp->fresh()->get_states()['brightness']);

        $this->sensor->save_states(['temperature' => 30]);
        $this->assertSame(10, $this->lamp->fresh()->get_states()['brightness']);

        // Still hot
        $this->sensor->save_states(['temperature' => 31]);
    }

    public function test_a_switch_of_thresholds_from_the_highest_down_turns_on_a_case_for_each_step(): void
    {
        $this->flat->automations()->create(['name' => 'Lamp by warmth', ...$this->board_of([
            $this->block('thermometer', 'device', ['device' => $this->sensor->uuid]),
            $this->block('warmth', 'switch', ['cases' => [
                ['id' => 'hot', 'operator' => '>', 'value' => 30],
                ['id' => 'warm', 'operator' => '>', 'value' => 20],
                ['id' => 'mild', 'operator' => '>', 'value' => 10],
            ]]),
            $this->block('dim', 'set_state', ['device' => $this->lamp->uuid, 'state' => ['brightness' => 10]]),
            $this->block('half', 'set_state', ['device' => $this->lamp->uuid, 'state' => ['brightness' => 50]]),
            $this->block('bright', 'set_state', ['device' => $this->lamp->uuid, 'state' => ['brightness' => 100]]),
        ], [
            ['thermometer', 'temperature', 'warmth'],
            ['warmth', 'hot', 'dim'],
            ['warmth', 'warm', 'half'],
            ['warmth', 'mild', 'bright'],
        ])]);

        MQTT::shouldReceive('publish')->times(4);

        // 25 is above 10 too, but "> 20" comes first
        foreach ([15 => 100, 25 => 50, 35 => 10, 28 => 50] as $temperature => $brightness) {
            $this->sensor->save_states(['temperature' => $temperature]);
            $this->assertSame($brightness, $this->lamp->fresh()->get_states()['brightness']);
        }
    }

    public function test_a_loop_repeats_its_job_until_its_state_holds(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 10:00:00'));

        // Till it's 20 or warmer, the lamp on every minute; then off
        $automation = $this->flat->automations()->create(['name' => 'Warm up', ...$this->board_of([
            $this->block('thermometer', 'device', ['device' => $this->sensor->uuid]),
            $this->block('warm_up', 'loop', ['operator' => '>=', 'value' => 20, 'amount' => 1, 'unit' => 'minutes']),
            $this->block('lamp_on', 'set_state', ['device' => $this->lamp->uuid, 'state' => ['on_off' => true]]),
            $this->block('lamp_off', 'set_state', ['device' => $this->lamp->uuid, 'state' => ['on_off' => false]]),
        ], [
            ['thermometer', 'temperature', 'warm_up'],
            ['warm_up', 'do', 'lamp_on'],
            ['warm_up', 'done', 'lamp_off'],
        ])]);

        MQTT::shouldReceive('publish')->times(4);

        $this->sensor->save_states(['temperature' => 22]);
        $this->assertSame([], $this->lamp->fresh()->get_states()->all());

        // Colder: the first round now, the next in a minute
        $this->sensor->save_states(['temperature' => 15]);
        $this->assertTrue($this->lamp->fresh()->get_states()['on_off']);

        $this->travel(1)->minutes();
        AutomationTimer::go_off_due();

        $this->travel(1)->minutes();
        AutomationTimer::go_off_due();
        $this->assertSame(1, $automation->timers()->count());

        // Warm enough: done, without waiting for the next round
        $this->sensor->save_states(['temperature' => 21]);
        $this->assertFalse($this->lamp->fresh()->get_states()['on_off']);
        $this->assertSame(0, $automation->timers()->count());
    }

    public function test_a_loop_into_an_adjust_dims_the_lamp_step_by_step_until_it_is_dark(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 10:00:00'));
        $automation = $this->flat->automations()->create(['name' => 'Fade out']);

        // Till the brightness is 0, 10 lower every 5 seconds; then off
        $board = $this->board_of([
            $this->block('light', 'device', ['device' => $this->lamp->uuid]),
            $this->block('fade', 'loop', ['operator' => '=', 'value' => 0, 'amount' => 5, 'unit' => 'seconds']),
            $this->block('dimmer', 'adjust', ['devices' => [$this->lamp->uuid], 'by' => ['brightness' => -10]]),
            $this->block('lamp_off', 'set_state', ['device' => $this->lamp->uuid, 'state' => ['on_off' => false]]),
        ], [
            ['light', 'brightness', 'fade'],
            ['fade', 'do', 'dimmer'],
            ['fade', 'done', 'lamp_off'],
        ]);

        MQTT::shouldReceive('publish')->times(4);

        // Lit when the board is saved: the first round right away, 25 → 15
        $this->lamp->save_states(['brightness' => 25]);

        $this->actingAs($this->ann)
            ->patchJson(route('automations.update', $automation), $board)
            ->assertOk()
            ->assertJsonPath('automation.blocks.2.data.by', ['brightness' => -10]);

        $this->assertSame(15, $this->lamp->fresh()->get_states()['brightness']);

        $this->travel(5)->seconds();
        AutomationTimer::go_off_due();
        $this->assertSame(5, $this->lamp->fresh()->get_states()['brightness']);

        // No lower than 0, and there it's done
        $this->travel(5)->seconds();
        AutomationTimer::go_off_due();
        $this->assertSame(['brightness' => 0, 'on_off' => false], $this->lamp->fresh()->get_states()->sortKeys()->all());
        $this->assertSame(0, $automation->fresh()->timers()->count());

        // Only a number the devices have changes, by some but at most from one end to the other
        foreach ([['on_off' => 1], ['temperature' => -1], ['brightness' => 0], ['brightness' => -101]] as $by) {
            $board['blocks'][2]['data']['by'] = $by;

            $this->actingAs($this->ann)
                ->patchJson(route('automations.update', $automation), $board)
                ->assertJsonValidationErrors('blocks.2.data.by' . (isset($by['brightness']) ? '.brightness' : ''));
        }
    }

    public function test_a_loop_without_until_repeats_on_and_on_while_it_counts(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 10:00:00'));
        $this->lamp->save_states(['brightness' => 50]);

        // While it's warm, the lamp 10 dimmer every 5 seconds
        $automation = $this->flat->automations()->create(['name' => 'Dim while warm', ...$this->board_of([
            $this->block('thermometer', 'device', ['device' => $this->sensor->uuid]),
            $this->block('warm', 'condition', ['operator' => '>', 'value' => 25]),
            $this->block('dimming', 'loop', ['until' => false, 'amount' => 5, 'unit' => 'seconds']),
            $this->block('dimmer', 'adjust', ['devices' => [$this->lamp->uuid], 'by' => ['brightness' => -10]]),
        ], [
            ['thermometer', 'temperature', 'warm'],
            ['warm', 'out', 'dimming'],
            ['dimming', 'do', 'dimmer'],
        ])]);

        MQTT::shouldReceive('publish')->twice();

        $this->sensor->save_states(['temperature' => 26]);
        $this->assertSame(40, $this->lamp->fresh()->get_states()['brightness']);

        $this->travel(5)->seconds();
        AutomationTimer::go_off_due();
        $this->assertSame(30, $this->lamp->fresh()->get_states()['brightness']);

        // No longer warm: it stops
        $this->sensor->save_states(['temperature' => 20]);
        $this->assertSame(0, $automation->timers()->count());
    }

    public function test_a_loop_into_an_adjust_that_toggles_blinks_the_lamp(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 10:00:00'));
        $this->lamp->save_states(['on_off' => true]);
        $automation = $this->flat->automations()->create(['name' => 'Blink']);

        $board = $this->board_of([
            $this->block('blinking', 'loop', ['until' => false, 'amount' => 1, 'unit' => 'seconds']),
            $this->block('flip', 'adjust', ['devices' => [$this->lamp->uuid], 'by' => [], 'toggle' => ['on_off']]),
        ], [
            ['blinking', 'do', 'flip'],
        ]);

        MQTT::shouldReceive('publish')->times(3);

        // Off right away, then on and off again a second apart
        $this->actingAs($this->ann)
            ->patchJson(route('automations.update', $automation), $board)
            ->assertOk()
            ->assertJsonPath('automation.blocks.1.data.toggle', ['on_off']);

        foreach ([false, true, false] as $round => $on) {
            if ($round) {
                $this->travel(1)->seconds();
                AutomationTimer::go_off_due();
            }

            $this->assertSame($on, $this->lamp->fresh()->get_states()['on_off']);
        }

        // Only an on and off the devices have, once
        foreach ([['brightness'], ['temperature'], ['on_off', 'on_off']] as $toggle) {
            $board['blocks'][1]['data']['toggle'] = $toggle;

            $this->actingAs($this->ann)
                ->patchJson(route('automations.update', $automation), $board)
                ->assertJsonValidationErrors('blocks.1.data.toggle.' . (count($toggle) - 1));
        }
    }

    public function test_a_loop_with_nothing_before_it_repeats_from_when_the_board_is_saved(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 10:00:00'));

        MQTT::shouldReceive('publish')->once();

        $automation = $this->flat->automations()->create(['name' => 'Keep it on', ...$this->board_of([
            $this->block('keep', 'loop', ['until' => false, 'amount' => 1, 'unit' => 'minutes']),
            $this->block('lamp_on', 'set_state', ['device' => $this->lamp->uuid, 'state' => ['on_off' => true]]),
        ], [
            ['keep', 'do', 'lamp_on'],
        ])]);

        $this->assertTrue($this->lamp->fresh()->get_states()['on_off']);
        $this->assertEquals(now()->addMinute(), $automation->timers()->value('due_at'));

        // Switched off, it stops
        $automation->update(['is_enabled' => false]);
        $this->assertSame(0, $automation->timers()->count());
    }

    public function test_blocks_can_change_the_same_device_but_each_takes_it_once(): void
    {
        $automation = $this->flat->automations()->create(['name' => 'Fade out']);

        $board = $this->board_of([
            $this->block('dimmer', 'adjust', ['devices' => [$this->lamp->uuid], 'by' => ['brightness' => -10]]),
            $this->block('bright', 'set_state', ['devices' => [$this->lamp->uuid], 'state' => ['brightness' => 100]]),
        ], []);

        $this->actingAs($this->ann)
            ->patchJson(route('automations.update', $automation), $board)
            ->assertOk();

        // Twice in one block, it would be lowered twice
        $board['blocks'][0]['data']['devices'][] = $this->lamp->uuid;

        $this->actingAs($this->ann)
            ->patchJson(route('automations.update', $automation), $board)
            ->assertJsonValidationErrors('blocks.0.data.devices.1')
            ->assertJsonMissingValidationErrors('blocks.1.data.devices.0');
    }

    public function test_a_set_state_sets_the_same_states_on_several_devices(): void
    {
        $fan = $this->fan();
        $automation = $this->flat->automations()->create(['name' => 'All on']);

        // The fan has no brightness: it takes only on
        $board = $this->warm_board();
        $board['blocks'][2]['data'] = ['devices' => [$this->lamp->uuid, $fan->uuid], 'state' => ['on_off' => true, 'brightness' => 60]];

        $this->actingAs($this->ann)
            ->patchJson(route('automations.update', $automation), $board)
            ->assertOk()
            ->assertJsonPath('automation.blocks.2.data.devices', [$this->lamp->uuid, $fan->uuid]);

        MQTT::shouldReceive('publish')->once();

        $this->sensor->save_states(['temperature' => 26]);
        $this->assertSame(['brightness' => 60, 'on_off' => true], $this->lamp->fresh()->get_states()->sortKeys()->all());
        $this->assertSame(['on_off' => true], $fan->fresh()->get_states()->all());

        // A state none of them has
        $board['blocks'][2]['data']['state'] = ['temperature' => 20];

        $this->actingAs($this->ann)
            ->patchJson(route('automations.update', $automation), $board)
            ->assertJsonValidationErrors('blocks.2.data.state');
    }

    public function test_an_every_block_fires_on_the_clock_while_the_automation_is_on(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 10:02:30'));

        $automation = $this->flat->automations()->create(['name' => 'Keep it on', ...$this->board_of([
            $this->block('often', 'every', ['amount' => 5, 'unit' => 'minutes']),
            $this->block('lamp_on', 'set_state', ['device' => $this->lamp->uuid, 'state' => ['on_off' => true]]),
        ], [
            ['often', 'out', 'lamp_on'],
        ])]);

        $this->assertEquals(Carbon::parse('2026-12-17 10:05:00'), $automation->timers()->sole()->due_at);

        MQTT::shouldReceive('publish')->once();

        AutomationTimer::go_off_due();
        $this->assertSame([], $this->lamp->fresh()->get_states()->all());

        $this->travelTo(Carbon::parse('2026-12-17 10:05:00'));
        AutomationTimer::go_off_due();
        $this->assertTrue($this->lamp->fresh()->get_states()['on_off']);
        $this->assertEquals(Carbon::parse('2026-12-17 10:10:00'), $automation->timers()->sole()->due_at);

        $this->actingAs($this->ann)
            ->patchJson(route('automations.update', $automation), ['is_enabled' => false])
            ->assertOk();
        $this->assertSame(0, $automation->timers()->count());

        $board = $this->board_of([$this->block('often', 'every', ['amount' => 5, 'unit' => 'days'])], []);

        $this->actingAs($this->ann)
            ->patchJson(route('automations.update', $automation), $board)
            ->assertJsonValidationErrors('blocks.0.data.unit');
    }

    public function test_a_sleep_fires_on_after_its_wait_and_starts_over_when_fired_again(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 10:00:00'));

        // Warm: the lamp on for 30 seconds
        $board = $this->warm_board();
        $board['blocks'][] = $this->block('wait', 'sleep', ['amount' => 30, 'unit' => 'seconds']);
        $board['blocks'][] = $this->block('lamp_off', 'set_state', ['device' => $this->lamp->uuid, 'state' => ['on_off' => false]]);
        $board['wires'][] = ['id' => 'lamp_on-out-wait', 'source' => 'lamp_on', 'sourceHandle' => 'out', 'target' => 'wait', 'targetHandle' => 'in'];
        $board['wires'][] = ['id' => 'wait-out-lamp_off', 'source' => 'wait', 'sourceHandle' => 'out', 'target' => 'lamp_off', 'targetHandle' => 'in'];
        $automation = $this->flat->automations()->create(['name' => 'Warm a while', ...$board]);

        MQTT::shouldReceive('publish')->times(3);

        $this->sensor->save_states(['temperature' => 26]);
        $this->assertTrue($this->lamp->fresh()->get_states()['on_off']);

        // Warm again 10 seconds later: the wait starts over
        $this->travel(10)->seconds();
        $this->sensor->save_states(['temperature' => 24]);
        $this->sensor->save_states(['temperature' => 26]);

        $this->travel(25)->seconds();
        AutomationTimer::go_off_due();
        $this->assertTrue($this->lamp->fresh()->get_states()['on_off']);

        $this->travel(5)->seconds();
        AutomationTimer::go_off_due();
        $this->assertFalse($this->lamp->fresh()->get_states()['on_off']);
        $this->assertSame(0, $automation->timers()->count());
    }

    public function test_an_and_that_a_block_fires_into_checks_only_then(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 10:00:30'));

        // Every minute, if it's warm, the lamp on
        $this->flat->automations()->create(['name' => 'Check the warmth', ...$this->board_of([
            $this->block('thermometer', 'device', ['device' => $this->sensor->uuid]),
            $this->block('warm', 'condition', ['operator' => '>', 'value' => 25]),
            $this->block('minutely', 'every', ['amount' => 1, 'unit' => 'minutes']),
            $this->block('if_warm', 'and', []),
            $this->block('lamp_on', 'set_state', ['device' => $this->lamp->uuid, 'state' => ['on_off' => true]]),
        ], [
            ['thermometer', 'temperature', 'warm'],
            ['warm', 'out', 'if_warm'],
            ['minutely', 'out', 'if_warm'],
            ['if_warm', 'out', 'lamp_on'],
        ])]);

        MQTT::shouldReceive('publish')->once();

        $this->sensor->save_states(['temperature' => 26]);
        $this->assertSame([], $this->lamp->fresh()->get_states()->all());

        $this->travel(30)->seconds();
        AutomationTimer::go_off_due();
        $this->assertTrue($this->lamp->fresh()->get_states()['on_off']);
    }

    public function test_an_automation_at_work_tells_its_open_board_what_acted_and_what_waits(): void
    {
        Event::fake([AutomationRan::class]);
        $this->travelTo(Carbon::parse('2026-12-17 10:00:00'));

        // Warm: the lamp on, and a minute later off
        $board = $this->warm_board();
        $board['blocks'][] = $this->block('a_minute', 'sleep', ['amount' => 1, 'unit' => 'minutes']);
        $board['blocks'][] = $this->block('lamp_off', 'set_state', ['device' => $this->lamp->uuid, 'state' => ['on_off' => false]]);
        $board['wires'][] = ['id' => 'w3', 'source' => 'lamp_on', 'sourceHandle' => 'out', 'target' => 'a_minute', 'targetHandle' => 'in'];
        $board['wires'][] = ['id' => 'w4', 'source' => 'a_minute', 'sourceHandle' => 'out', 'target' => 'lamp_off', 'targetHandle' => 'in'];
        $automation = $this->flat->automations()->create(['name' => 'Warm evening', ...$board]);

        MQTT::shouldReceive('publish')->once();

        // Not warm: nothing acted, nothing told
        $this->sensor->save_states(['temperature' => 20]);
        Event::assertNotDispatched(AutomationRan::class);

        $this->sensor->save_states(['temperature' => 26]);

        Event::assertDispatched(AutomationRan::class, function (AutomationRan $event) use ($automation) {
            $told = $event->broadcastWith();

            return $event->broadcastOn()[0]->name === "private-automations.{$automation->uuid}"
                && $event->broadcastAs() === 'automation.ran'
                && collect($told['acted'])->sort()->values()->all() === ['a_minute', 'lamp_on', 'thermometer', 'warm']
                && collect($told['passed'])->sort()->values()->all() === ['lamp_on.out', 'thermometer.temperature', 'warm.out']
                && $told['timers'] == (object) ['a_minute' => now()->addMinute()->toIso8601String()];
        });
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

    // On the lamp's board, switched on and off
    private function fan(): Device
    {
        $fan = $this->device($this->lamp->board, 'Fan', 3);
        $fan->abilities()->attach([Consts::ABILITY_ON_OFF]);

        return $fan;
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
