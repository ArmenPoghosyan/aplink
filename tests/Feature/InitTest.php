<?php

namespace Tests\Feature;

use App\Models\{Board, Device, Home, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class InitTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_gives_only_the_users_homes_rooms_boards_and_devices(): void
    {
        $ann = $this->user('ann@example.com');
        $flat = $this->home($ann, 'Flat');
        $kitchen = $flat->rooms()->create(['name' => 'Kitchen']);
        $this->device($this->board($ann, $flat), 'Ceiling light')->update(['room_id' => $kitchen->id]);
        // Her new board, not in a home yet
        $this->device($this->board($ann, null), 'Desk lamp');

        $bob = $this->user('bob@example.com');
        $office = $this->home($bob, 'Office');
        $office->rooms()->create(['name' => 'Lobby']);
        $this->device($this->board($bob, $office), 'Fan');

        $this->actingAs($ann)
            ->getJson(route('init'))
            ->assertOk()
            ->assertJsonPath('user', ['uuid' => $ann->uuid, 'name' => 'ann', 'email' => 'ann@example.com'])
            ->assertJsonPath('current_home_uuid', $flat->uuid)
            ->assertJsonPath('homes', [['uuid' => $flat->uuid, 'name' => 'Flat', 'timezone' => 'UTC', 'latitude' => null, 'longitude' => null, 'can_manage' => true]])
            ->assertJsonPath('rooms', [['uuid' => $kitchen->uuid, 'home_uuid' => $flat->uuid, 'name' => 'Kitchen']])
            ->assertJsonPath('devices.*.name', ['Ceiling light', 'Desk lamp'])
            ->assertJsonPath('devices.*.home_uuid', [$flat->uuid, null])
            ->assertJsonPath('devices.*.room_uuid', [$kitchen->uuid, null])
            ->assertJsonPath('boards.*.home_uuid', fn(array $homes) => in_array($flat->uuid, $homes, true) && in_array(null, $homes, true))
            ->assertJsonCount(2, 'boards');
    }

    public function test_a_member_sees_the_homes_devices_but_not_its_owners_boards(): void
    {
        $bob = $this->user('bob@example.com');
        $office = $this->home($bob, 'Office');
        $this->device($this->board($bob, $office), 'Fan');

        $ann = $this->user('ann@example.com');
        $office->users()->attach($ann->id, ['is_owner' => false]);

        $this->actingAs($ann)
            ->getJson(route('init'))
            ->assertOk()
            ->assertJsonPath('homes.0.can_manage', false)
            ->assertJsonPath('devices.*.name', ['Fan'])
            ->assertJsonCount(0, 'boards');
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

    private function board(User $user, ?Home $home): Board
    {
        return Board::create([
            'user_id' => $user->id,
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
