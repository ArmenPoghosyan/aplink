<?php

namespace Tests\Feature;

use App\Events\{BoardStatusChanged, DataChanged, DeviceStateChanged};
use App\Models\{Board, Device, Home, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Broadcast, Event};
use Illuminate\Support\Str;
use Tests\TestCase;

// The web pages hear about changes over Reverb instead of asking for them
class BroadcastTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_saved_state_goes_to_everyone_in_the_home(): void
    {
        Event::fake([DeviceStateChanged::class]);
        $flat = $this->home($this->user('ann@example.com'));
        $lamp = $this->device($this->board($flat));

        $lamp->save_states(['brightness' => 40]);

        Event::assertDispatched(DeviceStateChanged::class, fn(DeviceStateChanged $event) => $this->channel_of($event) === "private-homes.{$flat->uuid}"
            && $event->broadcastAs() === 'device.state'
            && $event->broadcastWith() == ['uuid' => $lamp->uuid, 'state' => (object) ['brightness' => 40]]);
    }

    public function test_a_board_in_no_home_tells_its_owner(): void
    {
        Event::fake([DeviceStateChanged::class]);
        $ann = $this->user('ann@example.com');
        $lamp = $this->device($this->board(null, $ann));

        $lamp->save_states(['brightness' => 40]);

        Event::assertDispatched(DeviceStateChanged::class, fn(DeviceStateChanged $event) => $this->channel_of($event) === "private-users.{$ann->uuid}");
    }

    public function test_only_a_change_of_the_online_status_is_told(): void
    {
        Event::fake([BoardStatusChanged::class]);
        $board = $this->board($this->home($this->user('ann@example.com')));

        $board->set_online(true);
        $board->set_online(true);

        Event::assertDispatchedTimes(BoardStatusChanged::class, 1);
        Event::assertDispatched(BoardStatusChanged::class, fn(BoardStatusChanged $event) => $event->broadcastWith()['uuid'] === $board->uuid
            && $event->broadcastWith()['is_online'] === true);
    }

    public function test_a_new_room_has_the_homes_pages_load_again(): void
    {
        Event::fake([DataChanged::class]);
        $ann = $this->user('ann@example.com');
        $flat = $this->home($ann);

        $this->actingAs($ann)
            ->postJson(route('homes.rooms.store', $flat->uuid), ['name' => 'Kitchen'])
            ->assertOk();

        Event::assertDispatched(DataChanged::class, fn(DataChanged $event) => $this->channel_of($event) === "private-homes.{$flat->uuid}");
    }

    public function test_only_the_homes_members_may_listen_to_it(): void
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

        $ann = $this->user('ann@example.com');
        $bob = $this->user('bob@example.com');
        $flat = $this->home($ann);

        $this->actingAs($ann)->postJson('/broadcasting/auth', $this->subscribe("private-homes.{$flat->uuid}"))->assertOk();
        $this->actingAs($ann)->postJson('/broadcasting/auth', $this->subscribe("private-users.{$ann->uuid}"))->assertOk();
        $this->actingAs($bob)->postJson('/broadcasting/auth', $this->subscribe("private-homes.{$flat->uuid}"))->assertForbidden();
        $this->actingAs($bob)->postJson('/broadcasting/auth', $this->subscribe("private-users.{$ann->uuid}"))->assertForbidden();

        // An automation's board at work
        $night = $flat->automations()->create(['name' => 'Night']);

        $this->actingAs($ann)->postJson('/broadcasting/auth', $this->subscribe("private-automations.{$night->uuid}"))->assertOk();
        $this->actingAs($bob)->postJson('/broadcasting/auth', $this->subscribe("private-automations.{$night->uuid}"))->assertForbidden();

        $this->actingAs($ann)->getJson(route('init'))->assertJsonPath('broadcasting.key', 'key');
    }

    private function channel_of(object $event): string
    {
        return $event->broadcastOn()[0]->name;
    }

    private function subscribe(string $channel): array
    {
        return ['socket_id' => '1234.5678', 'channel_name' => $channel];
    }

    // User has no factory
    private function user(string $email): User
    {
        $user = User::create(['name' => Str::before($email, '@'), 'email' => $email, 'password' => 'password']);
        $user->markEmailAsVerified();

        return $user;
    }

    private function home(User $owner): Home
    {
        $home = Home::create(['name' => 'Flat']);
        $home->users()->attach($owner->id, ['is_owner' => true]);

        return $home;
    }

    private function board(?Home $home, ?User $owner = null): Board
    {
        return Board::create([
            'user_id' => $owner?->id ?? $home->owners()->value('users.id'),
            'home_id' => $home?->id,
            'uuid' => (string) Str::uuid(),
            'fingerprint' => Str::random(64),
            'mac_address' => '00:00:00:00:00:00',
            'name' => 'Board',
            'board' => 'esp32',
            'hw_version' => '1',
            'sw_version' => '1',
        ]);
    }

    private function device(Board $board): Device
    {
        return Device::create([
            'uuid' => (string) Str::uuid(),
            'board_id' => $board->id,
            'internal_id' => 1,
            'name' => 'Desk lamp',
            'is_passive' => false,
            'is_reportable' => true,
            'type' => 1,
        ]);
    }
}
