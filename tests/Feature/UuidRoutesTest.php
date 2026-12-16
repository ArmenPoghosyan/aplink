<?php

namespace Tests\Feature;

use App\Models\{Board, Device, Home, User};
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

// Homes, rooms and devices are named by uuid in every request
class UuidRoutesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_room_is_made_and_a_device_moved_into_it_by_uuid(): void
    {
        $ann = $this->user();
        $flat = $this->home($ann, 'Flat');
        $lamp = $this->device($flat);

        $room_uuid = $this->actingAs($ann)
            ->postJson(route('homes.rooms.store', $flat->uuid), ['name' => 'Kitchen'])
            ->assertOk()
            ->assertJsonPath('room.home_uuid', $flat->uuid)
            ->json('room.uuid');

        $this->patchJson(route('devices.update', $lamp->uuid), ['room_uuid' => $room_uuid])
            ->assertOk()
            ->assertJsonPath('device.home_uuid', $flat->uuid)
            ->assertJsonPath('device.room_uuid', $room_uuid);
        $this->assertSame('Kitchen', $lamp->fresh()->room->name);

        $this->patchJson(route('devices.update', $lamp->uuid), ['room_uuid' => null])
            ->assertOk()
            ->assertJsonPath('device.room_uuid', null);
        $this->assertNull($lamp->fresh()->room_id);
    }

    public function test_a_device_cant_move_into_a_room_of_another_home(): void
    {
        $ann = $this->user();
        $lamp = $this->device($this->home($ann, 'Flat'));
        $office = $this->home($ann, 'Office');
        $lobby = $office->rooms()->create(['name' => 'Lobby']);

        $this->actingAs($ann)
            ->patchJson(route('devices.update', $lamp->uuid), ['room_uuid' => $lobby->uuid])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('room_uuid');
    }

    public function test_a_home_isnt_found_by_its_id(): void
    {
        $ann = $this->user();
        $flat = $this->home($ann, 'Flat');

        $this->actingAs($ann)->get("/homes/{$flat->id}")->assertNotFound();
        $this->actingAs($ann)->get("/homes/{$flat->uuid}")->assertOk();
    }

    public function test_the_email_verification_link_names_the_user_by_uuid(): void
    {
        $ann = User::create(['name' => 'Ann', 'email' => 'ann@example.com', 'password' => 'password']);
        $link = (new VerifyEmail)->toMail($ann)->actionUrl;

        $this->assertStringContainsString("/verify-email/{$ann->uuid}/", $link);
        $this->actingAs($ann)->get($link)->assertRedirect();
        $this->assertTrue($ann->fresh()->hasVerifiedEmail());
    }

    // User has no factory
    private function user(): User
    {
        $user = User::create(['name' => 'Ann', 'email' => 'ann@example.com', 'password' => 'password']);
        $user->markEmailAsVerified();

        return $user;
    }

    private function home(User $owner, string $name): Home
    {
        $home = Home::create(['name' => $name]);
        $home->users()->attach($owner->id, ['is_owner' => true]);

        return $home;
    }

    private function device(Home $home): Device
    {
        $board = Board::create([
            'user_id' => $home->owners()->value('users.id'),
            'home_id' => $home->id,
            'uuid' => (string) Str::uuid(),
            'fingerprint' => Str::random(64),
            'mac_address' => '00:00:00:00:00:00',
            'name' => 'Board',
            'board' => 'esp32',
            'hw_version' => '1',
            'sw_version' => '1',
        ]);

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
