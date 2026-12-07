<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReservationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_create_valid_reservation(): void
    {
        $user = User::factory()->create();
        $room = Room::factory()->active()->create();
        Sanctum::actingAs($user, ['reservations:read', 'reservations:write']);

        $payload = [
            'room_id' => $room->id,
            'start_at' => now()->addDay()->setTime(10, 0)->toDateTimeString(),
            'end_at' => now()->addDay()->setTime(12, 0)->toDateTimeString(),
            'purpose' => 'Team meeting',
        ];

        $response = $this->postJson('/api/reservations', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.room_id', $room->id)
            ->assertJsonPath('data.user_id', $user->id)
            ->assertJsonPath('data.purpose', 'Team meeting');

        $this->assertDatabaseHas('reservations', [
            'room_id' => $room->id,
            'user_id' => $user->id,
            'purpose' => 'Team meeting',
        ]);
    }

    public function test_overlapping_reservation_is_rejected(): void
    {
        $user = User::factory()->create();
        $room = Room::factory()->active()->create();
        Sanctum::actingAs($user, ['reservations:read', 'reservations:write']);

        Reservation::factory()->create([
            'room_id' => $room->id,
            'user_id' => $user->id,
            'start_at' => now()->addDay()->setTime(10, 0),
            'end_at' => now()->addDay()->setTime(12, 0),
            'status' => ReservationStatus::Confirmed,
        ]);

        // overlaps (starts inside existing window)
        $response = $this->postJson('/api/reservations', [
            'room_id' => $room->id,
            'start_at' => now()->addDay()->setTime(11, 0)->toDateTimeString(),
            'end_at' => now()->addDay()->setTime(13, 0)->toDateTimeString(),
            'purpose' => 'Overlap attempt',
        ]);

        $response->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['start_at']]);
    }

    public function test_end_at_before_start_at_is_rejected(): void
    {
        $user = User::factory()->create();
        $room = Room::factory()->active()->create();
        Sanctum::actingAs($user, ['reservations:read', 'reservations:write']);

        $response = $this->postJson('/api/reservations', [
            'room_id' => $room->id,
            'start_at' => now()->addDay()->setTime(12, 0)->toDateTimeString(),
            'end_at' => now()->addDay()->setTime(10, 0)->toDateTimeString(),
            'purpose' => 'Bad times',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['end_at']);
    }

    public function test_reservation_in_inactive_room_is_rejected(): void
    {
        $user = User::factory()->create();
        $room = Room::factory()->inactive()->create();
        Sanctum::actingAs($user, ['reservations:read', 'reservations:write']);

        $response = $this->postJson('/api/reservations', [
            'room_id' => $room->id,
            'start_at' => now()->addDay()->setTime(10, 0)->toDateTimeString(),
            'end_at' => now()->addDay()->setTime(11, 0)->toDateTimeString(),
            'purpose' => 'Should fail',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['room_id']);
    }

    public function test_user_cannot_update_or_delete_another_users_reservation(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $room = Room::factory()->active()->create();

        $reservation = Reservation::factory()->create([
            'room_id' => $room->id,
            'user_id' => $owner->id,
            'start_at' => now()->addDay()->setTime(9, 0),
            'end_at' => now()->addDay()->setTime(10, 0),
            'status' => ReservationStatus::Confirmed,
        ]);

        Sanctum::actingAs($other, ['reservations:read', 'reservations:write']);

        $this->putJson("/api/reservations/{$reservation->id}", ['purpose' => 'Hijack'])
            ->assertStatus(403)
            ->assertJson(['message' => 'Forbidden.']);

        $this->deleteJson("/api/reservations/{$reservation->id}")
            ->assertStatus(403)
            ->assertJson(['message' => 'Forbidden.']);

        $this->assertDatabaseHas('reservations', ['id' => $reservation->id, 'user_id' => $owner->id]);
    }

    public function test_regular_user_cannot_set_reservation_status(): void
    {
        $user = User::factory()->create();
        $room = Room::factory()->active()->create();
        Sanctum::actingAs($user, ['reservations:read', 'reservations:write']);

        $create = $this->postJson('/api/reservations', [
            'room_id' => $room->id,
            'start_at' => now()->addDay()->setTime(14, 0)->toDateTimeString(),
            'end_at' => now()->addDay()->setTime(16, 0)->toDateTimeString(),
            'purpose' => 'Attempt to self-confirm',
            'status' => ReservationStatus::Confirmed->value,
        ]);

        // The status field is ignored for regular users -> database default (pending).
        $create->assertCreated()
            ->assertJsonPath('data.status', ReservationStatus::Pending->value);

        $this->putJson("/api/reservations/{$create->json('data.id')}", [
            'status' => ReservationStatus::Cancelled->value,
        ])->assertOk()
            ->assertJsonPath('data.status', ReservationStatus::Pending->value);
    }

    public function test_admin_can_set_reservation_status(): void
    {
        $admin = User::factory()->admin()->create();
        $room = Room::factory()->active()->create();
        Sanctum::actingAs($admin, ['reservations:read', 'reservations:write', 'rooms:manage']);

        $create = $this->postJson('/api/reservations', [
            'room_id' => $room->id,
            'start_at' => now()->addDay()->setTime(17, 0)->toDateTimeString(),
            'end_at' => now()->addDay()->setTime(18, 0)->toDateTimeString(),
            'purpose' => 'Admin confirms directly',
            'status' => ReservationStatus::Confirmed->value,
        ]);

        $create->assertCreated()
            ->assertJsonPath('data.status', ReservationStatus::Confirmed->value);
    }

    public function test_user_sees_only_own_reservations_admin_sees_all(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $room = Room::factory()->active()->create();

        Reservation::factory()->create([
            'room_id' => $room->id, 'user_id' => $userA->id,
            'start_at' => now()->addDay()->setTime(8, 0), 'end_at' => now()->addDay()->setTime(9, 0),
        ]);
        Reservation::factory()->create([
            'room_id' => $room->id, 'user_id' => $userB->id,
            'start_at' => now()->addDay()->setTime(9, 0), 'end_at' => now()->addDay()->setTime(10, 0),
        ]);

        Sanctum::actingAs($userA, ['reservations:read', 'reservations:write']);
        $own = $this->getJson('/api/reservations');
        $own->assertOk()->assertJsonCount(1, 'data');
        $this->assertEquals($userA->id, $own->json('data.0.user_id'));

        Sanctum::actingAs($admin, ['reservations:read', 'reservations:write', 'rooms:manage']);
        $all = $this->getJson('/api/reservations');
        $all->assertOk()->assertJsonCount(2, 'data');
    }
}
